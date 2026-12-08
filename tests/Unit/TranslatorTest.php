<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Translator;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class TranslatorTest extends TestCase
{
    public function testFrenchDefaultAndEnglishCatalogueKeepUnknownContent(): void
    {
        $translator = new Translator();
        self::assertSame('fr', $translator->language());
        self::assertSame('Tableau de bord', $translator->text('Tableau de bord'));
        $translator->setLanguage('en');
        self::assertSame('Dashboard', $translator->text('Tableau de bord'));
        self::assertSame('My user content <script>', $translator->text('My user content <script>'));
        $translator->setLanguage('xx');
        self::assertSame('fr', $translator->language());
    }

    public function testTicketFormTranslatesUiButPreservesUserContentAndEscapesIt(): void
    {
        $translator = new Translator();
        $translator->setLanguage('en');
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/app/views'), ['strict_variables' => true]);
        $twig->addExtension($translator);
        $twig->addGlobal('translator', $translator);
        $html = $twig->render('tickets/form.twig', [
            'base_url' => '/', 'csp_nonce' => 'nonce', 'editing' => true, 'error' => 'Catégorie invalide.',
            'cancel_url' => '/tickets', 'values' => ['titre' => 'Tableau de bord', 'description' => '<script>alert(1)</script>', 'id_categorie' => 1, 'id_priorite' => 1],
            'clients' => [], 'commandes' => [],
            'categories' => [['id_categorie' => 1, 'libelle' => 'Matériel']], 'priorities' => [['id_priorite' => 1, 'libelle' => 'Basse']],
            'csrf_token' => 'csrf', 'submission_token' => 'token', 'version' => 'version',
        ]);
        self::assertStringContainsString('<html lang="en">', $html);
        self::assertStringContainsString('Edit ticket', $html);
        self::assertStringContainsString('Invalid category.', $html);
        self::assertStringContainsString('Hardware', $html);
        self::assertStringContainsString('value="Tableau de bord"', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>alert', $html);
    }

    public function testAssociationHistoryTranslatesExistingFieldNames(): void
    {
        $translator = new Translator();
        $historique = 'Informations modifiées : titre, id_client, id_commande.';
        self::assertSame($historique, $translator->text($historique));
        $translator->setLanguage('en');
        self::assertSame('Updated information: title, customer, order.', $translator->text($historique));
        self::assertSame('Updated information: customer.', $translator->text('Informations modifiées : id_client.'));
        self::assertSame('Updated information: order.', $translator->text('Informations modifiées : id_commande.'));
        $texteLibre = 'Informations modifiées : id_client, une remarque libre.';
        self::assertSame($texteLibre, $translator->text($texteLibre));
    }
}
