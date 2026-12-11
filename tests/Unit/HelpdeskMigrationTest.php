<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Command\MigrateCommand;
use App\Model\DemandeReinitialisation;
use App\Model\Jeton;
use App\Model\TentativeConnexion;
use App\Model\Utilisateur;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\TransactionSqlite;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class HelpdeskMigrationTest extends TestCase
{
    private function database(): SimplePdo
    {
        return DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => ':memory:'],
        ]));
    }

    /** @return list<array<string,mixed>> */
    private function rows(SimplePdo $db, string $sql): array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function migrate(SimplePdo $db): void
    {
        $command = new MigrateCommand([]);
        $ensure = new \ReflectionMethod(MigrateCommand::class, 'ensureMigrationsTable');
        $ensure->setAccessible(true);
        $ensure->invoke($command, $db, 'sqlite');
        $apply = new \ReflectionMethod(MigrateCommand::class, 'applyMigration');
        $apply->setAccessible(true);

        foreach (MigrateCommand::listMigrationFiles(dirname(__DIR__, 2) . '/migrations', 'sqlite') as $file) {
            $sql = file_get_contents($file);
            self::assertIsString($sql);
            $apply->invoke($command, $db, basename($file), $sql);
        }
    }

    public function testFreshDatabaseSupportsLoginAttemptsAndPasswordReset(): void
    {
        $db = $this->database();
        $this->migrate($db);

        self::assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM utilisateur'));
        self::assertSame(5, (int) $db->fetchField('SELECT COUNT(*) FROM categorie'));
        self::assertSame(3, (int) $db->fetchField('SELECT COUNT(*) FROM statut'));
        self::assertSame(4, (int) $db->fetchField('SELECT COUNT(*) FROM priorite'));
        self::assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM ticket'));
        self::assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM historique_ticket'));

        $attempts = new TentativeConnexion($db);
        $attempts->nettoyer();
        self::assertFalse($attempts->estBloquee('test@example.com'));
        for ($i = 0; $i < 5; $i++) {
            $attempts->enregistrer('test@example.com');
        }
        self::assertTrue($attempts->estBloquee('test@example.com'));
        $attempts->reinitialiser('test@example.com');
        self::assertFalse($attempts->estBloquee('test@example.com'));

        $users = new Utilisateur($db);
        $password = bin2hex(random_bytes(16));
        $users->create('Test', 'Utilisateur', 'test@example.com', $password);
        $id = (int) $db->fetchField('SELECT id_utilisateur FROM utilisateur');
        $tokens = new Jeton($db);
        $verification = $tokens->creer($id, 'verification');
        self::assertTrue($tokens->utiliser($verification, 'verification'));
        $reset = $tokens->creer($id, 'reset');
        $newPassword = bin2hex(random_bytes(16));
        self::assertTrue($tokens->utiliser($reset, 'reset', $newPassword));
        self::assertTrue(password_verify($newPassword, (string) $db->fetchField('SELECT mot_de_passe FROM utilisateur')));
        self::assertNull($tokens->trouver($reset, 'reset'));
    }

    public function testSqlSnapshotMatchesMigrationsAndAcceptsDemoSeeds(): void
    {
        $actual = $this->database();
        $migrated = $this->database();
        $this->migrate($migrated);
        $directory = dirname(__DIR__, 2) . '/database/';
        foreach (['schema.sql', 'seed.sql', 'seed.sql'] as $file) {
            $actual->exec((string) file_get_contents($directory . $file));
        }
        $query = "SELECT type, name, tbl_name, sql FROM sqlite_schema
            WHERE name NOT LIKE 'sqlite_%' ORDER BY type, name";
        $expectedSchema = $this->rows($migrated, $query);
        $actualSchema = $this->rows($actual, $query);
        self::assertCount(count($expectedSchema), $actualSchema);
        foreach ($expectedSchema as $index => $object) {
            $actualObject = $actualSchema[$index];
            self::assertSame($object['name'], $actualObject['name']);
            $object['sql'] = preg_replace('/\s+/', '', (string) $object['sql']);
            $actualObject['sql'] = preg_replace('/\s+/', '', (string) $actualObject['sql']);
            self::assertSame($object, $actualObject);
        }
        foreach ([
            'SELECT * FROM role ORDER BY id_role',
            'SELECT * FROM categorie ORDER BY id_categorie',
            'SELECT * FROM statut ORDER BY id_statut',
            'SELECT * FROM priorite ORDER BY id_priorite',
            'SELECT id, title, content FROM posts ORDER BY id',
            'SELECT id, name FROM _migrations ORDER BY id',
        ] as $sql) {
            self::assertSame($this->rows($migrated, $sql), $this->rows($actual, $sql), $sql);
        }
        self::assertSame(0, (int) $actual->fetchField('SELECT COUNT(*) FROM utilisateur'));
        self::assertSame(0, (int) $actual->fetchField('SELECT COUNT(*) FROM commande'));

        for ($passage = 0; $passage < 2; $passage++) {
            foreach (['seed_test.sql', 'seed_commerce_demo.sql'] as $file) {
                $actual->exec((string) file_get_contents($directory . $file));
            }
        }
        foreach ([
            'utilisateur' => 3, 'ticket' => 26, 'historique_ticket' => 26, 'client' => 14,
            'categorie_commerciale' => 5, 'produit' => 14, 'commande' => 0, 'changement_email' => 0,
        ] as $table => $count) {
            self::assertSame($count, (int) $actual->fetchField("SELECT COUNT(*) FROM $table"), $table);
        }
        self::assertSame(6, (int) $actual->fetchField("SELECT COUNT(*) FROM produit WHERE type='service' AND stock IS NULL"));
        self::assertSame(8, (int) $actual->fetchField("SELECT COUNT(*) FROM produit WHERE type='produit' AND stock >= 0"));
        self::assertSame([['integrity_check' => 'ok']], $this->rows($actual, 'PRAGMA integrity_check'));
        self::assertSame([], $this->rows($actual, 'PRAGMA foreign_key_check'));
    }

    public function testPasswordResetLimitUsesIndependentSlidingWindows(): void
    {
        $db = $this->database();
        $this->migrate($db);
        $demandes = new DemandeReinitialisation($db, new TransactionSqlite($db));
        $email = 'inconnu@example.test';
        self::assertTrue($demandes->autoriser($email, 1000));
        self::assertTrue($demandes->autoriser($email, 1001));
        self::assertTrue($demandes->autoriser($email, 1002));
        self::assertFalse($demandes->autoriser($email, 1899));
        self::assertTrue($demandes->autoriser('autre@example.test', 1899));
        self::assertTrue($demandes->autoriser($email, 1900));
        self::assertFalse($demandes->autoriser($email, 1900));
        self::assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM tentative_connexion'));
    }

    public function testExistingSchemaAndDataSurviveAndMissingTableIsRecreated(): void
    {
        $db = $this->database();
        $schema = file_get_contents(dirname(__DIR__, 2) . '/migrations/20261205000000_create_helpdesk.sql');
        self::assertIsString($schema);
        $db->exec($schema);
        $password = bin2hex(random_bytes(16));
        (new Utilisateur($db))->create('Existing', 'User', 'existing@example.com', $password);
        $statement = $db->query('SELECT * FROM utilisateur');
        self::assertInstanceOf(\PDOStatement::class, $statement);
        $before = $statement->fetchAll();
        $db->exec("INSERT INTO ticket (titre, description, id_utilisateur, id_categorie, id_statut, id_priorite)
            SELECT 'Ancien ticket', 'Conserver', id_utilisateur, 1, 1, 1 FROM utilisateur");
        $db->exec("INSERT INTO historique_ticket (action, description, id_ticket) VALUES ('Création', 'Ancien événement', 1)");
        $tickets = $db->fetchAll('SELECT * FROM ticket');
        $history = $db->fetchAll('SELECT * FROM historique_ticket');
        $db->exec('DROP TABLE tentative_connexion');

        $this->migrate($db);

        $statement = $db->query('SELECT * FROM utilisateur');
        self::assertInstanceOf(\PDOStatement::class, $statement);
        self::assertSame($before, $statement->fetchAll());
        foreach ($tickets as &$ticket) {
            $ticket['id_client'] = null;
            $ticket['id_commande'] = null;
        }
        unset($ticket);
        self::assertEquals($tickets, $db->fetchAll('SELECT * FROM ticket'));
        self::assertEquals($history, $db->fetchAll('SELECT * FROM historique_ticket'));
        self::assertCount(0, $db->fetchAll('PRAGMA foreign_key_check'));
        self::assertSame(3, (int) $db->fetchField('SELECT COUNT(*) FROM role'));
        self::assertSame(1, (int) $db->fetchField("SELECT COUNT(*) FROM role WHERE libelle = 'GESTIONNAIRE'"));
        self::assertSame(5, (int) $db->fetchField('SELECT COUNT(*) FROM categorie'));
        (new TentativeConnexion($db))->nettoyer();
        self::assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM tentative_connexion'));
    }
}
