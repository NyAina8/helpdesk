<?php

declare(strict_types=1);

namespace App\Utils;

final class CommandePresenterV1
{
    /** @param array<string,mixed> $commande
     * @return array<string,mixed>
     */
    public function commande(array $commande, int $montant): array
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
