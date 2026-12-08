<?php

declare(strict_types=1);

// CLI : exige un nouveau fichier, jamais une base existante.
require dirname(__DIR__) . '/vendor/autoload.php';

use App\Utils\Commandes;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\TransactionSqlite;
use App\Model\Role;

if (PHP_SAPI !== 'cli' || count($argv) !== 3 || $argv[1] !== '--nouvelle-base') {
    exit("Usage: php tools/demo_commandes.php --nouvelle-base /chemin/demo.sqlite\n");
}
$chemin = DatabaseFactory::sqlitePath($argv[2]);
$fichier = @fopen($chemin, 'x');
if ($fichier === false) {
    exit("Refus : le fichier existe déjà ou son dossier est inaccessible.\n");
}
fclose($fichier);
$db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => $chemin]]));
foreach (App\Command\MigrateCommand::listMigrationFiles(dirname(__DIR__) . '/migrations', 'sqlite') as $migration) {
    $db->exec((string) file_get_contents($migration));
}
$db->exec('CREATE TABLE _migrations(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL UNIQUE,applied_at TEXT NOT NULL)');
foreach (App\Command\MigrateCommand::listMigrationFiles(dirname(__DIR__) . '/migrations', 'sqlite') as $migration) {
    $db->prepare('INSERT INTO _migrations(name,applied_at) VALUES (?,?)')->execute([basename($migration), gmdate('c')]);
}
foreach (['seed_test.sql', 'seed_commerce_demo.sql'] as $seed) {
    $db->exec((string) file_get_contents(dirname(__DIR__) . '/database/' . $seed));
}
$password = bin2hex(random_bytes(18));
$db->prepare('UPDATE utilisateur SET mot_de_passe=?')->execute([password_hash($password, PASSWORD_DEFAULT)]);
$service = new Commandes($db, new Role($db), new TransactionSqlite($db));
$physique = (int) $db->fetchField("SELECT id_produit FROM produit WHERE reference='P-SSD-256'");
$prestation = (int) $db->fetchField("SELECT id_produit FROM produit WHERE reference='S-DIAG'");
foreach (['brouillon', 'confirmee', 'terminee', 'annulee'] as $statut) {
    $id = $service->creer(1, 1, bin2hex(random_bytes(32)));
    $service->ligne(1, $id, 1, null, $physique, 1);
    $service->ligne(1, $id, 2, null, $prestation, 2);
    if ($statut !== 'brouillon') {
        $service->transition(1, $id, 3, 'confirmer');
    }
    if ($statut === 'terminee' || $statut === 'annulee') {
        $service->transition(3, $id, 4, $statut === 'terminee' ? 'terminer' : 'annuler');
    }
    if ($statut === 'brouillon') {
        $editor = new App\Utils\TicketEditor($db);
        $editor->save(1, null, 'Diagnostic lié à une commande', 'Demande fictive de diagnostic informatique.', 1, 2, bin2hex(random_bytes(32)), '', ['id_client' => 1, 'id_commande' => $id]);
    }
}
echo "Base de démonstration créée : $chemin\nComptes : jean@example.com, admin@example.com, gestionnaire@example.test\nMot de passe temporaire commun : $password\n";
