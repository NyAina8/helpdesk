<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Commandes;
use App\Utils\Config;
use App\Utils\Reponse;
use DomainException;
use flight\Engine;
use flight\net\Request;
use flight\Session;

final class CommandeControllerV1
{
    public function __construct(private Session $session, private Commandes $commandes, private Reponse $reponse, private Engine $app, private Config $config) {}

    public function lister(): void
    {
        try {
            $commandes = $this->commandes->listeSansPagination($this->acteur());
        } catch (DomainException $e) {
            $this->reponse->erreur($e->getCode());
            return;
        }
        $this->reponse->succes(array_map(fn (array $commande): array => $this->representation($commande, (int) $commande['montant']), $commandes));
    }

    public function lire(string $id): void
    {
        try {
            $this->afficherCommande($this->identifiant($id));
        } catch (DomainException $e) {
            $this->erreurMetier($e);
        }
    }

    public function creer(): void
    {
        try {
            $acteur = $this->acteur();
            $donnees = $this->donnees(false);
            $cle = Request::getHeader('Idempotency-Key');
            if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $cle)) {
                throw new DomainException('En-tête Idempotency-Key invalide ou absent.', 400);
            }
            $jeton = hash('sha256', "commandes-api-v1:$acteur:$cle");
            $id = $this->commandes->creer($acteur, $donnees['id_client'], $jeton, $donnees['lignes'] ?? []);
            $this->afficherCommande($id, 201);
        } catch (DomainException $e) {
            $this->erreurMetier($e);
        }
    }

    public function modifier(string $id): void
    {
        try {
            $identifiant = $this->identifiant($id);
            $donnees = $this->donnees(true);
            $this->commandes->modifier($this->acteur(), $identifiant, (int) $donnees['version'],
                $donnees['id_client'], $donnees['lignes']);
            $this->afficherCommande($identifiant);
        } catch (DomainException $e) {
            $this->erreurMetier($e);
        }
    }

    public function supprimer(string $id): void
    {
        try {
            $this->commandes->archiver($this->acteur(), $this->identifiant($id));
            $this->reponse->sansContenu();
        } catch (DomainException $e) {
            $this->erreurMetier($e);
        }
    }

    /**
     * @return array{id_client:?int,version:?int,lignes:list<array{id_produit:int,quantite:?int}>|null}
     */
    private function donnees(bool $edition): array
    {
        $requete = $this->app->request();
        if (strtolower(trim(explode(';', $requete->type, 2)[0])) !== 'application/json') {
            throw new DomainException('Type de contenu JSON requis.', 400);
        }
        try {
            $objet = json_decode($requete->getBody(), false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new DomainException('Corps JSON invalide.', 400);
        }
        if (!$objet instanceof \stdClass) {
            throw new DomainException('Corps JSON invalide.', 400);
        }
        $autorises = $edition ? ['id_client', 'version', 'lignes'] : ['id_client', 'lignes'];
        if (array_diff(array_keys(get_object_vars($objet)), $autorises) !== []) {
            throw new DomainException('Champs de commande invalides.', 400);
        }
        $client = is_int($objet->id_client ?? null) ? $objet->id_client : null;
        $version = $edition ? $this->entierPositif($objet->version ?? null) : null;
        $lignes = null;
        if (property_exists($objet, 'lignes')) {
            if (!is_array($objet->lignes)) {
                throw new DomainException('Lignes de commande invalides.', 400);
            }
            $lignes = [];
            foreach ($objet->lignes as $ligne) {
                if (!$ligne instanceof \stdClass
                    || array_diff(array_keys(get_object_vars($ligne)), ['id_produit', 'quantite']) !== []) {
                    throw new DomainException('Lignes de commande invalides.', 400);
                }
                $lignes[] = [
                    'id_produit' => $this->entierPositif($ligne->id_produit ?? null),
                    'quantite' => is_int($ligne->quantite ?? null) ? $ligne->quantite : null,
                ];
            }
        }
        return ['id_client' => $client, 'version' => $version, 'lignes' => $lignes];
    }

    private function entierPositif(mixed $valeur): int
    {
        if (!is_int($valeur) || $valeur < 1) {
            throw new DomainException('Champs de commande invalides.', 400);
        }
        return $valeur;
    }

    private function identifiant(string $id): int
    {
        $identifiant = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($identifiant === false) {
            throw new DomainException('Commande introuvable.', 404);
        }
        return $identifiant;
    }

    private function afficherCommande(int $id, int $statut = 200): void
    {
        $acteur = $this->acteur();
        $commande = $this->commandes->fiche($acteur, $id);
        $montant = Commandes::total($this->commandes->lignes($acteur, $id));
        $response = $this->app->response()->header('X-Commande-Version', (string) $commande['version']);
        if ($statut === 201) {
            $response->header('Location', $this->config->baseUrl() . 'api/v1/commandes/' . $id);
        }
        $this->reponse->succes($this->representation($commande, $montant), $statut);
    }

    private function erreurMetier(DomainException $e): void
    {
        $statut = $e->getCode();
        $this->reponse->erreur($statut === 422 ? 400 : $statut, match ($statut) {
            400, 422 => $e->getMessage(),
            404 => 'Commande introuvable.',
            409 => $e->getMessage(),
            default => null,
        });
    }

    private function acteur(): int
    {
        return (int) ($this->session->get('utilisateur')['id'] ?? 0);
    }

    /**
     * @param array<string,mixed> $commande
     * @return array{id:int,client:string,montant:int,statut:string,date_cmd:string}
     */
    private function representation(array $commande, int $montant): array
    {
        return [
            'id' => (int) $commande['id_commande'],
            'client' => (string) $commande['client'],
            'montant' => $montant,
            'statut' => (string) $commande['statut'],
            'date_cmd' => substr((string) $commande['date_creation'], 0, 10),
        ];
    }
}
