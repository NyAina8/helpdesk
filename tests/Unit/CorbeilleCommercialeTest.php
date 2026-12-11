<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\CorbeilleCommercialeController;
use App\Model\Commerce;
use App\Model\EntiteCommerciale as Entite;
use App\Model\Role;
use App\Utils\Config;
use App\Utils\CorbeilleCommerciale;
use App\Utils\Csrf;
use App\Utils\DatabaseFactory;
use App\Utils\Feedback;
use App\Utils\TransactionSqlite;
use DomainException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PDOException;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class CorbeilleCommercialeTest extends TestCase
{
    private SimplePdo $db;
    private CorbeilleCommerciale $corbeille;
    private Commerce $commerce;

    protected function setUp(): void
    {
        $this->db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => ':memory:']]));
        $racine = dirname(__DIR__, 2);
        foreach (\App\Command\MigrateCommand::listMigrationFiles($racine . '/migrations', 'sqlite') as $fichier) {
            $this->db->exec((string) file_get_contents($fichier));
        }
        $this->db->exec((string) file_get_contents($racine . '/database/seed_test.sql'));
        $this->db->exec((string) file_get_contents($racine . '/database/seed_commerce_demo.sql'));
        $roles = new Role($this->db);
        $transaction = new TransactionSqlite($this->db);
        $this->corbeille = new CorbeilleCommerciale($this->db, $roles, $transaction);
        $this->commerce = new Commerce($this->db, $roles, $transaction);
        $this->db->exec("INSERT INTO categorie_commerciale(id_categorie_commerciale,nom,date_suppression) VALUES (900,'À purger',CURRENT_TIMESTAMP)");
    }

    public function testPurgePreservesAuditReservesIdentityAndRejectsReplay(): void
    {
        $this->corbeille->purger(2, Entite::Categorie, 900, 1);
        self::assertNull($this->commerce->trouver(Entite::Categorie, 900));
        self::assertSame('purge', $this->commerce->journal(Entite::Categorie, 900)[0]['action']);
        $journal = new \App\Model\JournalActionsSensibles($this->db);
        self::assertSame(900, $journal->liste('purge', null, '', 1)['lignes'][0]['id_entite']);
        $id = $this->commerce->enregistrer(Entite::Categorie, 2, null, ['nom' => 'Nouvelle catégorie'], str_repeat('a', 64), 0);
        self::assertGreaterThan(900, $id);
        $this->refuse(404, fn () => $this->corbeille->purger(2, Entite::Categorie, 900, 1));
    }

    public function testPermissionsActiveRecordsAndStaleVersionsAreRejected(): void
    {
        foreach ([1, 3] as $acteur) {
            $this->refuse(403, fn () => $this->corbeille->liste($acteur, 1));
            $this->refuse(403, fn () => $this->corbeille->purger($acteur, Entite::Categorie, 900, 1));
        }
        $this->refuse(409, fn () => $this->corbeille->purger(2, Entite::Categorie, 900, 2));
        $this->db->exec('UPDATE categorie_commerciale SET date_suppression=NULL WHERE id_categorie_commerciale=900');
        $this->refuse(409, fn () => $this->corbeille->purger(2, Entite::Categorie, 900, 1));
    }

    public function testReferencesIncludingArchivedChildrenBlockPurgeAtomically(): void
    {
        $this->db->exec("INSERT INTO produit(reference,nom,id_categorie_commerciale,type,prix_ariary,stock,date_suppression) VALUES ('TEST-P','Produit lié',900,'produit',123,5,CURRENT_TIMESTAMP)");
        $this->refuse(409, fn () => $this->corbeille->purger(2, Entite::Categorie, 900, 1));
        self::assertNotNull($this->commerce->trouver(Entite::Categorie, 900));
        self::assertCount(0, $this->commerce->journal(Entite::Categorie, 900));
        $this->db->exec("UPDATE client SET date_suppression=CURRENT_TIMESTAMP WHERE id_client=1");
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur,statut,date_suppression) VALUES ('HIST',1,2,'terminee',CURRENT_TIMESTAMP)");
        $this->refuse(409, fn () => $this->corbeille->purger(2, Entite::Client, 1, 1));
        $produit = (int) $this->db->fetchField("SELECT id_produit FROM produit WHERE reference='TEST-P'");
        $this->db->exec("INSERT INTO ligne_commande(id_commande,id_produit,quantite,prix_unitaire_ariary) VALUES ((SELECT id_commande FROM commande WHERE reference='HIST'),$produit,2,100)");
        $this->refuse(409, fn () => $this->corbeille->purger(2, Entite::Produit, $produit, 1));
        self::assertSame(200, (int) $this->db->fetchField('SELECT quantite*prix_unitaire_ariary FROM ligne_commande'));
        self::assertSame([], $this->db->fetchAll('PRAGMA foreign_key_check'));
    }

    public function testJournalFailureRollsBackPurge(): void
    {
        $this->db->exec("CREATE TRIGGER refus_audit BEFORE INSERT ON journal_commercial BEGIN SELECT RAISE(ABORT,'audit indisponible'); END");
        try {
            $this->corbeille->purger(2, Entite::Categorie, 900, 1);
            self::fail('La purge devait échouer.');
        } catch (PDOException $erreur) {
            self::assertStringContainsString('audit indisponible', $erreur->getMessage());
        }
        self::assertNotNull($this->commerce->trouver(Entite::Categorie, 900));
    }

    public function testRestorationDoesNotCascadeOrChangeOrderStockAndPrices(): void
    {
        $this->db->exec("UPDATE client SET date_suppression=CURRENT_TIMESTAMP WHERE id_client=1");
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur,statut,date_suppression) VALUES ('REST',1,2,'terminee',CURRENT_TIMESTAMP)");
        $id = (int) $this->db->lastInsertId();
        $this->db->exec("INSERT INTO produit(reference,nom,id_categorie_commerciale,type,prix_ariary,stock,date_suppression) VALUES ('REST-P','Produit lié',900,'produit',123,5,CURRENT_TIMESTAMP)");
        $produit = (int) $this->db->lastInsertId();
        $this->db->exec("INSERT INTO ligne_commande(id_commande,id_produit,quantite,prix_unitaire_ariary) VALUES ($id,$produit,2,100)");
        $commandes = new \App\Utils\Commandes($this->db, new Role($this->db), new TransactionSqlite($this->db));
        $commandes->transition(2, $id, 1, 'restaurer');
        self::assertSame('terminee', $commandes->fiche(2, $id)['statut']);
        self::assertNull($commandes->fiche(2, $id)['date_suppression']);
        self::assertNotNull($this->commerce->trouver(Entite::Client, 1)['date_suppression'] ?? null);
        $this->refuse(422, fn () => $this->commerce->changerArchive(Entite::Produit, 2, $produit, 1, false));
        $this->commerce->changerArchive(Entite::Categorie, 2, 900, 1, false);
        self::assertNotNull($this->commerce->trouver(Entite::Produit, $produit)['date_suppression'] ?? null);
        $this->commerce->changerArchive(Entite::Produit, 2, $produit, 1, false);
        self::assertSame(5, $this->commerce->trouver(Entite::Produit, $produit)['stock'] ?? null);
        self::assertSame(200, (int) $this->db->fetchField('SELECT quantite*prix_unitaire_ariary FROM ligne_commande'));
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM mouvement_stock'));
        self::assertSame([], $this->db->fetchAll('PRAGMA foreign_key_check'));
    }

    public function testPurgedCreationReceiptCannotRecreateTheRecord(): void
    {
        $jeton = str_repeat('b', 64);
        $id = $this->commerce->enregistrer(Entite::Categorie, 2, null, ['nom' => 'Éphémère'], $jeton, 0);
        $this->commerce->changerArchive(Entite::Categorie, 2, $id, 1, true);
        $this->corbeille->purger(2, Entite::Categorie, $id, 2);
        $this->refuse(409, fn () => $this->commerce->enregistrer(Entite::Categorie, 2, null, ['nom' => 'Éphémère'], $jeton, 0));
    }

    public function testControllerRequiresCsrfConfirmationAndAdminAndEscapesLabels(): void
    {
        $app = new Engine();
        $request = new Request(['base' => '/', 'url' => '/', 'type' => 'application/x-www-form-urlencoded', 'method' => 'GET', 'data' => new Collection(), 'query' => new Collection()]);
        $app->map('request', fn () => $request);
        $statut = 200;
        $app->map('halt', function (int $code) use (&$statut): void { $statut = $code; });
        $app->map('redirect', function (string $url, int $code) use (&$statut): void { $statut = $code; });
        $donnees = ['utilisateur' => ['id' => 2]];
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(static function (string $cle) use (&$donnees) { return $donnees[$cle] ?? null; });
        $session->method('set')->willReturnCallback(static function (string $cle, $valeur) use (&$donnees, $session): Session { $donnees[$cle] = $valeur; return $session; });
        $session->method('delete')->willReturnCallback(static function (string $cle) use (&$donnees, $session): Session { unset($donnees[$cle]); return $session; });
        $csrf = $this->createMock(Csrf::class);
        $csrf->method('token')->willReturn('valide');
        $csrf->method('verifier')->willReturnCallback(static fn (string $jeton): bool => $jeton === 'valide');
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/app/views'), ['strict_variables' => true]);
        $traducteur = new \App\Utils\Translator();
        $twig->addExtension($traducteur);
        $twig->addGlobal('translator', $traducteur);
        $twig->addGlobal('base_url', '/');
        $twig->addGlobal('csp_nonce', 'test');
        $feedback = new Feedback($session);
        $twig->addGlobal('feedback', $feedback);
        $controller = new CorbeilleCommercialeController($app, $session, new Role($this->db), $this->corbeille, $csrf, $twig, new Config([]), $feedback);
        $this->db->exec("UPDATE categorie_commerciale SET nom='<script>test</script>' WHERE id_categorie_commerciale=900");
        $controller->index();
        self::assertStringContainsString('&lt;script&gt;', $app->response()->getBody());
        $controller->purge('categories-commerciales', '900');
        self::assertNotNull($this->commerce->trouver(Entite::Categorie, 900));
        $request->method = 'POST';
        $controller->purge('categories-commerciales', '900');
        self::assertSame(403, $statut);
        $request->data['csrf_token'] = 'valide';
        $controller->purge('categories-commerciales', '900');
        self::assertSame(400, $statut);
        $request->data['confirmation'] = $donnees['purge_commerciale_categories-commerciales_900']['jeton'];
        $request->data['numero'] = '900';
        $controller->purge('categories-commerciales', '900');
        self::assertSame(303, $statut);
        $controller->purge('commandes', '1');
        self::assertSame(404, $statut);
        $donnees['utilisateur'] = ['id' => 3];
        $controller->index();
        self::assertSame(403, $statut);
    }

    public function testRoutesRequireAuthenticationAdminAndCsrf(): void
    {
        $app = new Engine();
        $router = $app->router();
        $session = $this->createMock(Session::class);
        require dirname(__DIR__, 2) . '/app/config/routes.php';
        $routes = array_filter($router->getRoutes(), static fn (\flight\net\Route $route): bool => is_array($route->callback) && $route->callback[0] === CorbeilleCommercialeController::class);
        self::assertCount(3, $routes);
        foreach ($routes as $route) {
            self::assertContains(\App\Middleware\AuthMiddleware::class, $route->middleware);
            self::assertContains(\App\Middleware\AdminMiddleware::class, $route->middleware);
            self::assertContains(\App\Middleware\CsrfMiddleware::class, $route->middleware);
        }
    }

    private function refuse(int $code, callable $operation): void
    {
        try {
            $operation();
            self::fail('Action interdite attendue.');
        } catch (DomainException $erreur) {
            self::assertSame($code, $erreur->getCode());
        }
    }
}
