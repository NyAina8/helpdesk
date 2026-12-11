<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Commerce;
use App\Model\EntiteCommerciale;
use App\Model\Role;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\Feedback;
use DomainException;
use flight\Engine;
use flight\Session;
use Twig\Environment;

final class CommerceController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Commerce $commerce,
        private Role $roles,
        private Config $config,
        private Csrf $csrf,
        private Feedback $feedback,
        private Environment $twig,
        private \App\Utils\AssociationsCommerciales $associations
    ) {}

    public function journal(): void
    {
        try {
            $page = max(1, $this->entier($this->get('page')));
            $lignes = $this->commerce->journalGeneral($this->acteur(), $page);
            $this->app->response()->header('Cache-Control', 'no-store');
            $this->app->response()->write($this->twig->render('commerce/journal.twig', [
                'lignes' => array_slice($lignes, 0, 20), 'suivant' => count($lignes) > 20,
                'page' => $page, 'csrf_token' => $this->csrf->token(),
            ]));
        } catch (DomainException $e) {
            $this->erreur($e);
        }
    }

    public function index(string $module): void
    {
        try {
            $entite = $this->entite($module);
            $role = $this->autoriser($entite, 'consulter');
            $filtres = $this->filtres($entite);
            $resultat = $this->commerce->liste($entite, $role, $filtres);
            $filtres['page'] = $resultat['page'];
            $categorieArchivee = Role::permetCommerce($role, EntiteCommerciale::Categorie->value, 'archives')
                ? $filtres['categorie'] : null;
            $this->render('liste', $entite, $role, $filtres, [
                'resultat' => $resultat,
                'categories' => $entite === EntiteCommerciale::Produit ? $this->commerce->categories($categorieArchivee) : [],
            ]);
        } catch (DomainException $erreur) {
            $this->erreur($erreur);
        }
    }

    public function detail(string $module, string $id): void
    {
        try {
            $entite = $this->entite($module);
            $role = $this->autoriser($entite, 'consulter');
            $idFiche = $this->identifiant($id);
            $fiche = $this->fiche($entite, $idFiche, $role);
            $this->render('detail', $entite, $role, $this->filtres($entite), [
                'fiche' => $fiche,
                'tickets' => $entite === EntiteCommerciale::Client ? $this->associations->ticketsClient($this->acteur(), $idFiche) : [],
                'historique' => Role::permetCommerce($role, $entite->value, 'archives') ? $this->commerce->journal($entite, $idFiche) : [],
                'commandes' => $entite === EntiteCommerciale::Client ? $this->commerce->nombreCommandes($idFiche, $this->acteur()) : null,
            ]);
        } catch (DomainException $erreur) {
            $this->erreur($erreur);
        }
    }

    public function nouveau(string $module): void
    {
        $this->formulaire($module, null);
    }

    public function modifier(string $module, string $id): void
    {
        $this->formulaire($module, $id);
    }

    private function formulaire(string $module, ?string $id): void
    {
        try {
            $entite = $this->entite($module);
            $role = $this->autoriser($entite, $id === null ? 'creer' : 'modifier');
            $idFiche = $id === null ? null : $this->identifiant($id);
            $filtres = $this->filtres($entite);
            $cle = $entite->value . ':formulaire:' . ($idFiche ?? 0);
            $fiche = $idFiche === null ? $entite->valeursInitiales() : $this->fiche($entite, $idFiche, $role);
            if (($fiche['date_suppression'] ?? null) !== null) {
                throw new DomainException('Cette fiche est archivée.', 409);
            }
            if ($idFiche === null && $entite === EntiteCommerciale::Produit && $filtres['categorie'] > 0) {
                $fiche['id_categorie_commerciale'] = $filtres['categorie'];
            }
            $version = (int) ($fiche['version'] ?? 0);
            $message = '';
            if ($this->app->request()->method === 'POST') {
                $jeton = $this->verifierFormulaire($cle);
                $saisie = [];
                foreach ($entite->champs() as $champ) {
                    $saisie[$champ] = $this->post($champ);
                }
                $fiche = $saisie;
                $version = $this->entier($this->post('version'));
                try {
                    $enregistre = $this->commerce->enregistrer($entite, $this->acteur(), $idFiche, $saisie, $jeton, $version);
                    $this->feedback->success($idFiche === null ? 'Fiche créée.' : 'Fiche enregistrée.');
                    if ($this->app->request()->ajax ?? false) {
                        $this->app->response()->header('Cache-Control', 'no-store');
                        $this->app->json(['redirect' => $this->url($entite, '/' . $enregistre, $filtres)]);
                    } else {
                        $this->app->redirect($this->url($entite, '/' . $enregistre, $filtres), 303);
                    }
                    return;
                } catch (DomainException $erreur) {
                    if (!in_array($erreur->getCode(), [409, 422], true)) {
                        throw $erreur;
                    }
                    $this->app->response()->status($erreur->getCode());
                    $message = $erreur->getMessage();
                }
            } else {
                $jeton = $this->jeton($cle);
            }
            $this->render('formulaire', $entite, $role, $filtres, [
                'fiche' => $fiche,
                'edition' => $idFiche !== null,
                'jeton' => $jeton,
                'version' => $version,
                'erreur' => $message,
                'action_url' => $this->url($entite, $idFiche === null ? '/nouveau' : "/$idFiche/modifier", $filtres),
                'annuler_url' => $this->url($entite, $idFiche === null ? '' : "/$idFiche", $filtres),
                'categories' => $entite === EntiteCommerciale::Produit ? $this->commerce->categories() : [],
            ]);
        } catch (DomainException $erreur) {
            $this->erreur($erreur);
        }
    }

    public function archive(string $module, string $id, string $action): void
    {
        try {
            $entite = $this->entite($module);
            if (!in_array($action, ['archiver', 'restaurer'], true)) {
                throw new DomainException('Fiche introuvable.', 404);
            }
            $role = $this->autoriser($entite, $action);
            $idFiche = $this->identifiant($id);
            $fiche = $this->fiche($entite, $idFiche, $role);
            $archiver = $action === 'archiver';
            if ($archiver === ($fiche['date_suppression'] !== null)) {
                throw new DomainException('Cette action ne correspond plus à l’état de la fiche.', 409);
            }
            $filtres = $this->filtres($entite);
            $cle = $entite->value . ':' . $action . ':' . $idFiche;
            if ($this->app->request()->method === 'POST') {
                $jeton = $this->verifierFormulaire($cle);
                if ($this->post('confirmer') !== '1') {
                    throw new DomainException('Confirmez cette action.', 422);
                }
                try {
                    $this->commerce->changerArchive($entite, $this->acteur(), $idFiche, $this->entier($this->post('version')), $archiver);
                    $this->feedback->success($archiver ? 'Fiche archivée.' : 'Fiche restaurée.');
                    $this->app->redirect($this->url($entite, '', $filtres), 303);
                    return;
                } catch (DomainException $erreur) {
                    if (!in_array($erreur->getCode(), [409, 422], true)) {
                        throw $erreur;
                    }
                    $this->app->response()->status($erreur->getCode());
                    $message = $erreur->getMessage();
                }
            } else {
                $jeton = $this->jeton($cle);
            }
            $this->render('confirmation', $entite, $role, $filtres, [
                'fiche' => $fiche,
                'archiver' => $archiver,
                'jeton' => $jeton,
                'erreur' => $message ?? '',
                'action_url' => $this->url($entite, "/$idFiche/$action", $filtres),
                'annuler_url' => $this->url($entite, "/$idFiche", $filtres),
            ]);
        } catch (DomainException $erreur) {
            $this->erreur($erreur);
        }
    }

    private function entite(string $module): EntiteCommerciale
    {
        foreach (EntiteCommerciale::cases() as $entite) {
            if ($module === $entite->route()) {
                return $entite;
            }
        }
        throw new DomainException('Fiche introuvable.', 404);
    }

    private function acteur(): int
    {
        return (int) ($this->session->get('utilisateur')['id'] ?? 0);
    }

    private function autoriser(EntiteCommerciale $entite, string $action): string
    {
        $role = $this->roles->nom($this->acteur());
        if ($role === null || !Role::permetCommerce($role, $entite->value, $action)) {
            throw new DomainException('Accès interdit.', 403);
        }
        return $role;
    }

    private function identifiant(string $id): int
    {
        $valeur = $this->entier($id);
        if ($valeur === 0) {
            throw new DomainException('Fiche introuvable.', 404);
        }
        return $valeur;
    }

    /** @return array<string, mixed> */
    private function fiche(EntiteCommerciale $entite, int $id, string $role): array
    {
        $fiche = $this->commerce->trouver($entite, $id);
        if ($fiche === null || !$this->commerce->visible($role, $entite, $fiche)) {
            throw new DomainException('Fiche introuvable.', 404);
        }
        return $fiche;
    }

    private function entier(string $valeur): int
    {
        return (int) filter_var($valeur, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    private function get(string $nom): string
    {
        $valeur = $this->app->request()->query[$nom];
        return is_string($valeur) && mb_check_encoding($valeur, 'UTF-8') ? $valeur : '';
    }

    private function post(string $nom): string
    {
        $valeur = $this->app->request()->data[$nom];
        return is_string($valeur) ? $valeur : '';
    }

    /** @return array{q:string,type:string,categorie:int,disponibilite:string,tri:string,ordre:string,page:int,archives:bool} */
    private function filtres(EntiteCommerciale $entite): array
    {
        $type = $this->get('type');
        $tri = $this->get('tri');
        $disponibilite = $this->get('disponibilite');
        $categorie = $entite === EntiteCommerciale::Produit ? $this->entier($this->get('categorie')) : 0;
        if ($categorie && $this->commerce->trouver(EntiteCommerciale::Categorie, $categorie) === null) {
            $categorie = 0;
        }
        return [
            'q' => mb_substr(trim($this->get('q')), 0, 200),
            'type' => in_array($type, $entite->types(), true) ? $type : '',
            'categorie' => $categorie,
            'disponibilite' => in_array($disponibilite, ['disponible', 'indisponible', 'stock_bas'], true) ? $disponibilite : '',
            'tri' => in_array($tri, $entite->tris(), true) ? $tri : 'nom',
            'ordre' => $this->get('ordre') === 'desc' ? 'desc' : 'asc',
            'page' => max(1, $this->entier($this->get('page'))),
            'archives' => $this->get('archives') === '1',
        ];
    }

    /** @return array<string, array{cle:string,expiration:int}> */
    private function formulaires(): array
    {
        $courants = $this->session->get('formulaires_commerciaux');
        if (!is_array($courants)) {
            return [];
        }
        $jetons = [];
        foreach ($courants as $jeton => $etat) {
            if (is_string($jeton) && is_array($etat) && is_string($etat['cle'] ?? null)
                && is_int($etat['expiration'] ?? null) && $etat['expiration'] > time()) {
                $jetons[$jeton] = ['cle' => $etat['cle'], 'expiration' => $etat['expiration']];
            }
        }
        return $jetons;
    }

    private function jeton(string $cle): string
    {
        $jetons = $this->formulaires();
        $jeton = bin2hex(random_bytes(32));
        $jetons[$jeton] = ['cle' => $cle, 'expiration' => time() + 1800];
        $this->session->set('formulaires_commerciaux', array_slice($jetons, -30, null, true));
        return $jeton;
    }

    private function verifierFormulaire(string $cle): string
    {
        if (!$this->csrf->verifier($this->post('csrf_token'))) {
            throw new DomainException('Requête non autorisée.', 403);
        }
        $jeton = $this->post('jeton');
        if (($this->formulaires()[$jeton]['cle'] ?? null) !== $cle) {
            throw new DomainException('Formulaire expiré. Rechargez la page.', 409);
        }
        return $jeton;
    }

    /** @param array<string, int|string|bool> $filtres */
    private function url(EntiteCommerciale $entite, string $suffixe, array $filtres): string
    {
        $query = http_build_query(array_filter($filtres));
        return $this->config->baseUrl() . $entite->route() . $suffixe . ($query === '' ? '' : '?' . $query);
    }

    /**
     * @param array<string, int|string|bool> $filtres
     * @param array<string, mixed> $donnees
     */
    private function render(string $vue, EntiteCommerciale $entite, string $role, array $filtres, array $donnees): void
    {
        $permissions = [];
        foreach (['creer', 'modifier', 'archiver', 'restaurer', 'archives'] as $action) {
            $permissions[$action] = Role::permetCommerce($role, $entite->value, $action);
        }
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->write($this->twig->render("commerce/$vue.twig", $donnees + [
            'entite' => $entite->value,
            'titre_module' => $entite->titre(),
            'cle_id' => $entite->identifiant(),
            'types' => $entite->types(),
            'tris' => $entite->tris(),
            'filtres' => $filtres,
            'liste_url' => $this->url($entite, '', $filtres),
            'racine' => $this->url($entite, '', []),
            'contexte' => http_build_query(array_filter($filtres)),
            'permissions' => $permissions,
            'csrf_token' => $this->csrf->token(),
        ]));
    }

    private function erreur(DomainException $erreur): void
    {
        if ($erreur->getCode() === 404) {
            $this->app->notFound();
            return;
        }
        if ($erreur->getCode() === 503) {
            $this->app->response()->header('Retry-After', '2');
        }
        $this->app->halt($erreur->getCode(), $erreur->getMessage());
    }
}
