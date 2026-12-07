<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Command\MigrateCommand;
use App\Model\Jeton;
use App\Model\TentativeConnexion;
use App\Model\Utilisateur;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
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

    public function testExistingSchemaAndDataSurviveAndMissingTableIsRecreated(): void
    {
        $db = $this->database();
        $schema = file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        $seed = file_get_contents(dirname(__DIR__, 2) . '/database/seed.sql');
        self::assertIsString($schema);
        self::assertIsString($seed);
        $db->exec($schema);
        $db->exec($seed);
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
