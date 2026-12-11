<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Command\MigrateCommand;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use PHPUnit\Framework\TestCase;
use PDO;

final class CommandesMigrationTest extends TestCase
{
    public function testMigrationPreservesExistingJournalAndAllCommercialRows(): void
    {
        $db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => ':memory:']]));
        $racine = dirname(__DIR__, 2);
        $migration = $racine . '/migrations/20261209000000_commandes.sql';
        $fichiers = MigrateCommand::listMigrationFiles($racine . '/migrations', 'sqlite');
        self::assertContains($migration, $fichiers);
        foreach ($fichiers as $fichier) {
            if ($fichier === $migration) {
                break;
            }
            $db->exec((string) file_get_contents($fichier));
        }
        $db->exec((string) file_get_contents($racine . '/database/seed_test.sql'));
        $db->exec((string) file_get_contents($racine . '/database/seed_commerce_demo.sql'));
        $db->exec("INSERT INTO journal_commercial(id_auteur,entite,id_entite,action,detail) VALUES (1,'client',1,'creation','historique')");
        $tables = ['client', 'produit', 'categorie_commerciale', 'journal_commercial', 'utilisateur', 'ticket'];
        $avant = [];
        foreach ($tables as $table) {
            $stmt = $db->prepare("SELECT * FROM $table ORDER BY 1");
            $stmt->execute();
            $avant[$table] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        $db->exec((string) file_get_contents($migration));
        foreach ($avant as $table => $lignes) {
            if ($lignes === []) {
                continue;
            }
            $colonnes = implode(',', array_keys($lignes[0]));
            $stmt = $db->prepare("SELECT $colonnes FROM $table ORDER BY 1");
            $stmt->execute();
            self::assertSame($lignes, $stmt->fetchAll(PDO::FETCH_ASSOC), $table);
        }
        self::assertSame(1, (int) $db->fetchField('SELECT COUNT(*) FROM journal_commercial_partie1'));
        $integrite = $db->prepare('PRAGMA integrity_check');
        $integrite->execute();
        self::assertSame('ok', $integrite->fetchColumn());
        $integrite->closeCursor();
        self::assertSame([], $db->fetchAll('PRAGMA foreign_key_check'));
        $db->exec("INSERT INTO journal_commercial(id_auteur,entite,id_entite,action) VALUES (1,'commande',1,'confirmation')");
        self::assertSame(2, (int) $db->fetchField('SELECT COUNT(*) FROM journal_commercial'));

        $journal = $db->fetchAll('SELECT * FROM journal_commercial ORDER BY id_action');
        $db->exec((string) file_get_contents($racine . '/migrations/20261211010000_journal_actions_sensibles.sql'));
        self::assertEquals($journal, $db->fetchAll('SELECT * FROM journal_commercial ORDER BY id_action'));
        self::assertSame(1, (int) $db->fetchField('SELECT COUNT(*) FROM journal_commercial_partie1'));
        $db->exec((string) file_get_contents($racine . '/migrations/20261211020000_corbeille_commerciale.sql'));
        self::assertEquals($journal, $db->fetchAll('SELECT * FROM journal_commercial ORDER BY id_action'));
        self::assertSame([], $db->fetchAll('PRAGMA foreign_key_check'));
    }
}
