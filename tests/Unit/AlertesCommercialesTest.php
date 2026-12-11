<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Commerce;
use App\Model\EntiteCommerciale;
use App\Model\Role;
use App\Utils\Commandes;
use App\Utils\Config;
use App\Utils\DashboardCommercial;
use App\Utils\DatabaseFactory;
use App\Utils\TransactionSqlite;
use DateTimeImmutable;
use DomainException;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

final class AlertesCommercialesTest extends TestCase
{
    private SimplePdo $db;
    private Commerce $commerce;
    private Commandes $commandes;
    private DashboardCommercial $dashboard;

    protected function setUp(): void
    {
        $this->db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => ':memory:']]));
        $racine = dirname(__DIR__, 2);
        foreach (\App\Command\MigrateCommand::listMigrationFiles($racine . '/migrations', 'sqlite') as $fichier) {
            $this->db->exec((string) file_get_contents($fichier));
        }
        $this->db->exec((string) file_get_contents($racine . '/database/seed_test.sql'));
        $this->db->exec("INSERT INTO utilisateur(nom,prenom,email,mot_de_passe,email_verifie,id_role)
            SELECT 'Test','Gestionnaire','manager@example.test',mot_de_passe,1,(SELECT id_role FROM role WHERE libelle='GESTIONNAIRE') FROM utilisateur WHERE id_utilisateur=1");
        $roles = new Role($this->db);
        $transaction = new TransactionSqlite($this->db);
        $this->commerce = new Commerce($this->db, $roles, $transaction);
        $this->commandes = new Commandes($this->db, $roles, $transaction);
        $this->dashboard = new DashboardCommercial($this->db, $roles);
        $this->db->exec("INSERT INTO client(id_client,nom,telephone) VALUES (1,'Client test','123456')");
        $this->db->exec("INSERT INTO categorie_commerciale(id_categorie_commerciale,nom,date_suppression) VALUES (1,'Active',NULL),(2,'Archivée',CURRENT_TIMESTAMP)");
        $this->db->exec("INSERT INTO produit(id_produit,reference,nom,id_categorie_commerciale,type,prix_ariary,stock,actif,date_suppression) VALUES
            (1,'BAS-0','Rupture',1,'produit',100,0,1,NULL),
            (2,'BAS-5','Seuil inclus',1,'produit',100,5,1,NULL),
            (3,'HAUT-6','Au-dessus du seuil',1,'produit',100,6,1,NULL),
            (4,'INACTIF','Inactif',1,'produit',100,1,0,NULL),
            (5,'ARCHIVE','Archivé',1,'produit',100,1,1,CURRENT_TIMESTAMP),
            (6,'CAT-ARCH','Catégorie archivée',2,'produit',100,1,1,NULL),
            (7,'SERVICE','Service',1,'service',100,NULL,1,NULL)");
    }

    /** @return array{q:string,type:string,categorie:int,disponibilite:string,tri:string,ordre:string,page:int,archives:bool} */
    private function filtresStock(): array
    {
        return ['q' => '', 'type' => '', 'categorie' => 0, 'disponibilite' => 'stock_bas', 'tri' => 'stock', 'ordre' => 'asc', 'page' => 1, 'archives' => false];
    }

    /** @return array{debut:string,fin:string} */
    private function periode(): array
    {
        return ['debut' => '2030-01-01', 'fin' => '2030-01-01'];
    }

    public function testLowStockSqlMatchesListWithInclusiveThresholdAndExclusions(): void
    {
        foreach ([2 => 'ADMIN', 3 => 'GESTIONNAIRE'] as $acteur => $role) {
            $indicateurs = $this->dashboard->indicateurs($acteur, $this->periode());
            $liste = $this->commerce->liste(EntiteCommerciale::Produit, $role, $this->filtresStock());
            self::assertSame(2, $indicateurs['stock_bas']);
            self::assertSame($indicateurs['stock_bas'], $liste['total']);
            self::assertSame([1, 2], array_column($liste['lignes'], 'id_produit'));
        }
        $archives = $this->commerce->liste(EntiteCommerciale::Produit, 'ADMIN', array_replace($this->filtresStock(), ['archives' => true]));
        self::assertSame(0, $archives['total']);
        $this->db->exec('UPDATE produit SET stock=6 WHERE id_produit IN (1,2)');
        self::assertSame(0, $this->dashboard->indicateurs(2, $this->periode())['stock_bas']);
    }

    public function testEmployeeHasNoGlobalStockAlertAndCannotOpenStockAlertFilter(): void
    {
        self::assertNull($this->dashboard->indicateurs(1, $this->periode())['stock_bas']);
        $this->expectException(DomainException::class);
        $this->expectExceptionCode(403);
        $this->commerce->liste(EntiteCommerciale::Produit, 'EMPLOYE', $this->filtresStock());
    }

    public function testStockFilterKeepsPaginationAndTotals(): void
    {
        for ($i = 10; $i < 22; $i++) {
            $this->db->prepare("INSERT INTO produit(reference,nom,id_categorie_commerciale,type,prix_ariary,stock) VALUES (?, ?,1,'produit',100,1)")->execute(['P-' . $i, 'Produit ' . $i]);
        }
        $liste = $this->commerce->liste(EntiteCommerciale::Produit, 'GESTIONNAIRE', array_replace($this->filtresStock(), ['page' => 2]));
        self::assertSame(14, $liste['total']);
        self::assertCount(4, $liste['lignes']);
        self::assertSame(14, $this->dashboard->indicateurs(3, $this->periode())['stock_bas']);
    }

    public function testOverdueOrdersUseStrictSevenDayBoundaryUtcScopeAndArchives(): void
    {
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur,statut,date_creation,date_suppression) VALUES
            ('RETARD-MOI',1,1,'confirmee','2026-12-04 08:59:59',NULL),
            ('RETARD-AUTRE',1,3,'confirmee','2026-11-01 00:00:00',NULL),
            ('SEUIL-EXACT',1,1,'confirmee','2026-12-04 09:00:00',NULL),
            ('RECENTE',1,1,'confirmee','2026-12-04 09:00:01',NULL),
            ('BROUILLON',1,1,'brouillon','2026-01-01 00:00:00',NULL),
            ('TERMINEE',1,1,'terminee','2026-01-01 00:00:00',NULL),
            ('ANNULEE',1,1,'annulee','2026-01-01 00:00:00',NULL),
            ('ARCHIVEE',1,1,'confirmee','2026-01-01 00:00:00',CURRENT_TIMESTAMP)");
        $maintenant = new DateTimeImmutable('2026-12-11 12:00:00+03:00');
        foreach ([1 => 1, 2 => 2, 3 => 2] as $acteur => $attendu) {
            $indicateurs = $this->dashboard->indicateurs($acteur, $this->periode(), $maintenant);
            $liste = $this->commandes->liste($acteur, ['retard' => '1'], $maintenant);
            self::assertSame($attendu, $indicateurs['retards']);
            self::assertSame($attendu, $liste['total']);
            self::assertSame(0, $indicateurs['total'], 'Les alertes ne dépendent pas de la période statistique.');
        }
        self::assertSame(['RETARD-MOI'], array_column($this->commandes->liste(1, ['retard' => '1'], $maintenant)['lignes'], 'reference'));
        self::assertSame(0, $this->commandes->liste(2, ['retard' => '1', 'archives' => '1'], $maintenant)['total']);
        $this->db->exec("UPDATE commande SET statut='terminee' WHERE reference IN ('RETARD-MOI','RETARD-AUTRE')");
        self::assertSame(0, $this->dashboard->indicateurs(2, $this->periode(), $maintenant)['retards']);
    }

    public function testLinkedListControllersApplyAndRetainAlertFilters(): void
    {
        $app = new \flight\Engine();
        $request = new \flight\net\Request(['base' => '/', 'url' => '', 'type' => 'text/html', 'method' => 'GET',
            'query' => new \flight\util\Collection(['disponibilite' => 'stock_bas'])]);
        $app->map('request', static fn () => $request);
        $status = 200;
        $app->map('halt', static function (int $code) use (&$status): void { $status = $code; });
        $session = $this->createMock(\flight\Session::class);
        $session->method('get')->willReturn(['id' => 3]);
        $csrf = $this->createMock(\App\Utils\Csrf::class);
        $csrf->method('token')->willReturn('test');
        $twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader(dirname(__DIR__, 2) . '/app/views'), ['strict_variables' => true]);
        $translator = new \App\Utils\Translator();
        $twig->addExtension($translator);
        $twig->addGlobal('translator', $translator);
        $twig->addGlobal('base_url', '/helpdesk/');
        $roles = new Role($this->db);
        $config = new Config(['app' => ['base_url' => '/helpdesk/']]);
        $feedback = new \App\Utils\Feedback($session);
        $commerce = new \App\Controller\CommerceController($app, $session, $this->commerce, $roles, $config, $csrf, $feedback, $twig, new \App\Utils\AssociationsCommerciales($this->db));
        $commerce->index('produits');
        $html = $app->response()->getBody();
        self::assertStringContainsString('value="stock_bas" selected', $html);
        self::assertStringContainsString('Seuil inclus', $html);
        self::assertStringNotContainsString('Au-dessus du seuil', $html);
        self::assertStringContainsString('disponibilite=stock_bas', $html);
        $app->response()->clearBody();
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur,statut,date_creation) VALUES
            ('ANCIENNE',1,1,'confirmee','2000-01-01 00:00:00'),('BROUILLON',1,1,'brouillon','2000-01-01 00:00:00')");
        $request->query->setData(['retard' => '1']);
        $commandes = new \App\Controller\CommandeController($app, $session, $this->commandes, $roles, $config, $csrf, $feedback, $twig);
        $commandes->index();
        $html = $app->response()->getBody();
        self::assertStringContainsString('name="retard" value="1" checked', $html);
        self::assertStringContainsString('ANCIENNE', $html);
        self::assertStringNotContainsString('>BROUILLON<', $html);
        self::assertStringContainsString('retard=1', $html);
        $request->query->setData(['retard' => 'invalide']);
        $commandes->index();
        self::assertSame(400, $status);
    }

    public function testUnknownUserCannotCalculateAlerts(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionCode(403);
        $this->dashboard->indicateurs(0, $this->periode());
    }
}
