<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\CommandePresenterV1;
use App\Utils\CommandePresenterV2;
use PHPUnit\Framework\TestCase;

final class CommandePresenterTest extends TestCase
{
    public function testVersionedRepresentationsKeepTheV1Contract(): void
    {
        $commande = ['id_commande' => '7', 'client' => 'Client', 'statut' => 'brouillon',
            'date_creation' => '2026-12-01 12:00:00'];
        self::assertSame(['id' => 7, 'client' => 'Client', 'montant' => 15000,
            'statut' => 'brouillon', 'date_cmd' => '2026-12-01'],
            (new CommandePresenterV1())->commande($commande, 15000));
        self::assertSame(['id' => 7, 'client' => 'Client', 'montant' => ['valeur' => 15000, 'devise' => 'MGA'],
            'statut' => 'brouillon', 'date_commande' => '2026-12-01'],
            (new CommandePresenterV2())->commande($commande, 15000));
    }

    public function testErrorsExposeValidationFieldsOnlyForValidation(): void
    {
        $presenter = new CommandePresenterV2();
        self::assertSame(['erreur' => ['code' => 'VALIDATION_ERREUR', 'message' => 'Choisissez un client actif.',
            'champs' => ['id_client' => 'Choisissez un client actif.']]],
            $presenter->erreur(400, 'Choisissez un client actif.'));
        self::assertSame(['erreur' => ['code' => 'INTROUVABLE', 'message' => 'Commande introuvable.']],
            $presenter->erreur(404, 'Commande introuvable.'));
    }
}
