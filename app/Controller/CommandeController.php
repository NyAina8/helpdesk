<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Role;
use App\Utils\Commandes;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\Feedback;
use App\Utils\TicketPeriod;
use DomainException;
use flight\Engine;
use flight\Session;
use Twig\Environment;

final class CommandeController
{
    public function __construct(private Engine $app, private Session $session, private Commandes $commandes, private Role $roles, private Config $config, private Csrf $csrf, private Feedback $feedback, private Environment $twig) {}

    public function index(): void
    {
        $this->executer(function (array $f): void {
            $resultat = $this->commandes->liste($this->acteur(), $f);
            $f['page'] = $resultat['page'];
            $this->render('liste', ['resultat' => $resultat, 'filtres' => $f, 'contexte' => http_build_query($f)]);
        });
    }

    public function detail(string $id): void
    {
        $this->executer(function (array $f) use ($id): void {
            $acteur = $this->acteur();
            $fiche = $this->commandes->fiche($acteur, $this->identifiant($id));
            $lignes = $this->commandes->lignes($acteur, $this->identifiant($id));
            $permissions = [];
            foreach (['modifier', 'confirmer', 'terminer', 'annuler', 'archiver', 'restaurer'] as $action) {
                $permissions[$action] = Role::permetCommande($this->roles->nom($acteur), $action, (int) $fiche['id_createur'] === $acteur, (string) $fiche['statut']);
            }
            $this->render('detail', ['fiche' => $fiche, 'lignes' => $lignes, 'montant' => Commandes::total($lignes), 'permissions' => $permissions,
                'historique' => $this->commandes->historique($acteur, $this->identifiant($id)), 'tickets' => $this->commandes->tickets($acteur, $this->identifiant($id)),
                'produits' => $this->commandes->produits(), 'contexte' => http_build_query($f)]);
        });
    }

    public function formulaire(?string $id = null): void
    {
        $this->executer(function (array $f) use ($id): void {
            $acteur = $this->acteur();
            $fiche = $id === null ? ['id_client' => '', 'version' => 0] : $this->commandes->fiche($acteur, $this->identifiant($id));
            if (!Role::permetCommande($this->roles->nom($acteur), $id === null ? 'creer' : 'modifier', (int) ($fiche['id_createur'] ?? 0) === $acteur, (string) ($fiche['statut'] ?? '')) ) {
                throw new DomainException('Accès interdit.', 403);
            }
            if ($id !== null && ($fiche['statut'] !== 'brouillon' || $fiche['date_suppression'] !== null)) {
                throw new DomainException('Seuls les brouillons actifs sont modifiables.', 409);
            }
            $erreur = '';
            $cle = 'commande:' . ($id ?? 'nouveau');
            $jeton = $this->app->request()->method === 'POST' ? $this->verifier($cle) : $this->jeton($cle);
            if ($this->app->request()->method === 'POST') {
                $fiche['id_client'] = $this->post('id_client');
                $fiche['version'] = $this->entier($this->post('version'));
                try {
                    $client = $this->entier($this->post('id_client'));
                    if ($id === null) {
                        $sauve = $this->commandes->creer($acteur, $client, $jeton);
                    } else {
                        $this->commandes->modifier($acteur, $this->identifiant($id), (int) $fiche['version'], $client);
                        $sauve = $this->identifiant($id);
                    }
                    $this->feedback->success('Commande enregistrée.');
                    if ($this->app->request()->ajax ?? false) {
                        $this->app->response()->header('Cache-Control', 'no-store');
                        $this->app->json(['redirect' => $this->url($f, '/' . $sauve)]);
                    } else {
                        $this->app->redirect($this->url($f, '/' . $sauve), 303);
                    }
                    return;
                } catch (DomainException $e) {
                    if (!in_array($e->getCode(), [409, 422], true)) {
                        throw $e;
                    }
                    $erreur = $e->getMessage();
                    $this->app->response()->status($e->getCode());
                }
            }
            $this->render('formulaire', ['fiche' => $fiche, 'jeton' => $jeton, 'erreur' => $erreur, 'edition' => $id !== null, 'contexte' => http_build_query($f)]);
        });
    }

    public function ligne(string $id): void
    {
        $this->executer(function (array $f) use ($id): void {
            $this->verifierCsrf();
            $quantite = filter_var($this->post('quantite'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
            if ($quantite === false) {
                throw new DomainException('La quantité doit être un entier entre 1 et 1 000 000.', 422);
            }
            $ligne = $this->post('id_ligne_commande');
            if ($ligne !== '' && $this->entier($ligne) === 0) {
                throw new DomainException('Ligne introuvable.', 404);
            }
            if ($quantite === 0 && $this->post('confirmer') !== '1') {
                throw new DomainException('Confirmez cette action.', 422);
            }
            $this->commandes->ligne($this->acteur(), $this->identifiant($id), $this->entier($this->post('version')), $ligne === '' ? null : $this->entier($ligne), $this->entier($this->post('id_produit')), $quantite);
            $this->feedback->success('Lignes de commande enregistrées.');
            $this->app->redirect($this->url($f, '/' . $id), 303);
        });
    }

    public function transition(string $id, string $action): void
    {
        $this->executer(function (array $f) use ($id, $action): void {
            $fiche = $this->commandes->fiche($this->acteur(), $this->identifiant($id));
            if (!Role::permetCommande($this->roles->nom($this->acteur()), $action, (int) $fiche['id_createur'] === $this->acteur(), (string) $fiche['statut'])) {
                throw new DomainException('Accès interdit.', 403);
            }
            if ($this->app->request()->method === 'POST') {
                $this->verifierCsrf();
                if ($this->post('confirmer') !== '1') {
                    throw new DomainException('Confirmez cette action.', 422);
                }
                $this->commandes->transition($this->acteur(), $this->identifiant($id), $this->entier($this->post('version')), $action);
                $this->feedback->success('État de la commande enregistré.');
                $this->app->redirect($this->url($f), 303);
                return;
            }
            $this->render('confirmation', ['fiche' => $fiche, 'action' => $action, 'contexte' => http_build_query($f)]);
        });
    }

    private function acteur(): int
    {
        return (int) ($this->session->get('utilisateur')['id'] ?? 0);
    }

    private function post(string $nom): string
    {
        $v = $this->app->request()->data[$nom];
        return is_string($v) ? $v : '';
    }

    private function identifiant(string $id): int
    {
        $valeur = $this->entier($id);
        if ($valeur === 0) {
            throw new DomainException('Commande introuvable.', 404);
        }
        return $valeur;
    }

    private function entier(string $v): int
    {
        return (int) filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    /** @return array<string,int|string|null> */
    private function filtres(): array
    {
        $q = $this->app->request()->query;
        $f = [];
        foreach (['q', 'statut', 'client', 'tri', 'ordre', 'page', 'archives', 'debut', 'fin', 'retard'] as $cle) {
            $v = $q[$cle];
            if ($v !== null && !is_string($v)) {
                throw new DomainException('Filtres invalides.', 400);
            }
            $f[$cle] = $v ?? '';
        }
        if (strlen($f['q']) > 200 || !mb_check_encoding($f['q'], 'UTF-8')
            || ($f['statut'] !== '' && !in_array($f['statut'], Commandes::STATUTS, true))
            || ($f['tri'] !== '' && !in_array($f['tri'], Commandes::TRIS, true))
            || !in_array($f['retard'], ['', '0', '1'], true)
            || !in_array($f['ordre'], ['', 'asc', 'desc'], true) || !in_array($f['archives'], ['', '0', '1'], true)) {
            throw new DomainException('Filtres invalides.', 400);
        }
        foreach (['client' => null, 'page' => 1] as $cle => $defaut) {
            if ($f[$cle] === '') {
                $f[$cle] = $defaut;
                continue;
            }
            $f[$cle] = $this->entier((string) $f[$cle]);
            if ($f[$cle] === 0) {
                throw new DomainException('Filtres invalides.', 400);
            }
        }
        if ($f['debut'] !== '' || $f['fin'] !== '') {
            try {
                $f = array_replace($f, TicketPeriod::parse($f['debut'], $f['fin']));
            } catch (\InvalidArgumentException $e) {
                throw new DomainException($e->getMessage(), 400);
            }
        }
        return $f;
    }

    private function verifierCsrf(): void
    {
        if (!$this->csrf->verifier($this->post('csrf_token'))) {
            throw new DomainException('Requête non autorisée.', 403);
        }
    }

    private function jeton(string $cle): string
    {
        $jeton = bin2hex(random_bytes(32));
        $jetons = $this->session->get('commandes_formulaires');
        $jetons = is_array($jetons) ? array_filter($jetons, static fn ($v): bool => is_array($v) && ($v['expiration'] ?? 0) > time()) : [];
        $jetons[$jeton] = ['cle' => $cle, 'expiration' => time() + 1800];
        $this->session->set('commandes_formulaires', array_slice($jetons, -30, null, true));
        return $jeton;
    }

    private function verifier(string $cle): string
    {
        $this->verifierCsrf();
        $jeton = $this->post('jeton');
        $jetons = $this->session->get('commandes_formulaires');
        if (!is_array($jetons) || ($jetons[$jeton]['cle'] ?? '') !== $cle || ($jetons[$jeton]['expiration'] ?? 0) < time()) {
            throw new DomainException('Formulaire expiré. Rechargez la page.', 409);
        }
        return $jeton;
    }

    /** @param array<string,int|string|null> $filtres */
    private function url(array $filtres, string $suffixe = ''): string
    {
        $q = http_build_query($filtres);
        return $this->config->baseUrl() . 'commandes' . $suffixe . ($q === '' ? '' : '?' . $q);
    }

    /** @param array<string,mixed> $donnees */
    private function render(string $vue, array $donnees): void
    {
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->write($this->twig->render('commandes/' . $vue . '.twig', $donnees + [
            'clients' => $this->commandes->clients(), 'statuts' => Commandes::STATUTS, 'tris' => Commandes::TRIS,
            'csrf_token' => $this->csrf->token(), 'gestion' => $this->roles->nom($this->acteur()) !== 'EMPLOYE',
        ]));
    }

    /** @param callable(array<string,int|string|null>):void $operation */
    private function executer(callable $operation): void
    {
        try {
            $filtres = $this->filtres();
            if ($this->app->request()->method === 'POST') {
                $this->commandes->filtres($this->acteur(), $filtres);
            }
            $operation($filtres);
        } catch (DomainException $e) {
            $this->app->halt($e->getCode(), $e->getMessage());
        }
    }
}
