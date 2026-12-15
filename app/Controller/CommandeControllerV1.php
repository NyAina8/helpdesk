<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Commandes;
use App\Utils\Reponse;
use DomainException;
use flight\Session;

final class CommandeControllerV1
{
    public function __construct(private Session $session, private Commandes $commandes, private Reponse $reponse) {}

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
        $identifiant = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($identifiant === false) {
            $this->reponse->erreur(404, 'Commande introuvable.');
            return;
        }
        try {
            $acteur = $this->acteur();
            $commande = $this->commandes->fiche($acteur, $identifiant);
            $montant = Commandes::total($this->commandes->lignes($acteur, $identifiant));
        } catch (DomainException $e) {
            $this->reponse->erreur($e->getCode(), $e->getCode() === 404 ? 'Commande introuvable.' : null);
            return;
        }
        $this->reponse->succes($this->representation($commande, $montant));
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
