<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\CommandePresenterV1;

final class CommandeControllerV1 extends CommandeApiController
{
    protected function versionApi(): string
    {
        return 'v1';
    }

    /** @param array<string,mixed> $commande
     * @return array<string,mixed>
     */
    protected function representation(array $commande, int $montant): array
    {
        return (new CommandePresenterV1())->commande($commande, $montant);
    }
}
