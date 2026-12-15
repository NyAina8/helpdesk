<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Commandes;
use DomainException;
use flight\Engine;
use flight\Session;

final class CommandeControllerV1
{
    public function __construct(private Engine $app, private Session $session, private Commandes $commandes) {}

    public function lister(): void
    {
        try {
            $commandes = $this->commandes->listeSansPagination($this->acteur());
        } catch (DomainException $e) {
            $this->app->halt($e->getCode(), $e->getMessage());
            return;
        }
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->json(array_map(fn (array $commande): array => $this->representation($commande, (int) $commande['montant']), $commandes), 200);
    }

    public function lire(string $id): void
    {
        $identifiant = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($identifiant === false) {
            $this->app->notFound();
            return;
        }
        try {
            $acteur = $this->acteur();
            $commande = $this->commandes->fiche($acteur, $identifiant);
            $montant = Commandes::total($this->commandes->lignes($acteur, $identifiant));
        } catch (DomainException $e) {
            $this->app->halt($e->getCode(), $e->getMessage());
            return;
        }
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->json($this->representation($commande, $montant), 200);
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
