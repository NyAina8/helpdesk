<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\CommandePresenterV2;
use DomainException;

final class CommandeControllerV2 extends CommandeApiController
{
    public function lister(): void
    {
        try {
            $query = $this->app->request()->query->getData();
            $filtres = $this->commandes->normaliserFiltres(array_intersect_key($query, array_flip(['page', 'statut'])));
            if ((int) $filtres['page'] > intdiv(PHP_INT_MAX, 100)) {
                throw new DomainException('Filtres invalides.', 400);
            }
            $limite = $query['limite'] ?? '10';
            if (!is_string($limite) || filter_var($limite, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 100]]) === false) {
                throw new DomainException('Limite invalide (1 à 100).', 400);
            }
            $resultat = $this->commandes->liste($this->acteur(), $filtres, null, (int) $limite, false);
            $this->reponse->succes([
                'data' => array_map(fn (array $c): array => $this->representation($c, (int) $c['montant']), $resultat['lignes']),
                'meta' => ['page' => $resultat['page'], 'limite' => (int) $limite, 'total' => $resultat['total']],
            ]);
        } catch (DomainException $e) {
            $this->erreurMetier($e);
        }
    }

    protected function versionApi(): string
    {
        return 'v2';
    }

    /** @param array<string,mixed> $commande
     * @return array<string,mixed>
     */
    protected function representation(array $commande, int $montant): array
    {
        return (new CommandePresenterV2())->commande($commande, $montant);
    }
}
