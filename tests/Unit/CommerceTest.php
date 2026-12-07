<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Commerce;
use App\Model\EntiteCommerciale as Entite;
use App\Model\Role;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\GestionRoles;
use App\Utils\TransactionSqlite;
use DomainException;
use flight\database\SimplePdo;
use PDOException;
use PHPUnit\Framework\TestCase;

final class CommerceTest extends TestCase
{
    private SimplePdo $db;
    private Commerce $commerce;
    private Role $roles;
    private TransactionSqlite $transaction;

    protected function setUp(): void
    {
        $this->db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => ':memory:']]));
        $racine = dirname(__DIR__, 2);
        foreach (\App\Command\MigrateCommand::listMigrationFiles($racine . '/migrations', 'sqlite') as $fichier) {
            $this->db->exec((string) file_get_contents($fichier));
        }
        $this->db->exec((string) file_get_contents($racine . '/database/seed_test.sql'));
        $this->db->exec((string) file_get_contents($racine . '/database/seed_commerce_demo.sql'));
        $this->roles = new Role($this->db);
        $this->transaction = new TransactionSqlite($this->db);
        $this->commerce = new Commerce($this->db, $this->roles, $this->transaction);
    }

    public function testDemonstrationIsIdempotentAndTicketCategoriesAreSeparate(): void
    {
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/database/seed_commerce_demo.sql'));
        self::assertSame(3, (int) $this->db->fetchField('SELECT COUNT(*) FROM utilisateur'));
        self::assertSame(14, (int) $this->db->fetchField('SELECT COUNT(*) FROM client'));
        self::assertSame(14, (int) $this->db->fetchField('SELECT COUNT(*) FROM produit'));
        self::assertSame(5, (int) $this->db->fetchField('SELECT COUNT(*) FROM categorie'));
        self::assertSame(26, (int) $this->db->fetchField('SELECT COUNT(*) FROM ticket WHERE id_client IS NULL AND id_commande IS NULL'));
        self::assertSame([], $this->db->fetchAll('PRAGMA foreign_key_check'));
    }

    public function testClientCreationIsIdempotentAndStaleEditIsRejected(): void
    {
        $token = $this->token();
        $id = $this->commerce->enregistrer(Entite::Client, 1, null, $this->client(), $token, 0);
        self::assertSame($id, $this->commerce->enregistrer(Entite::Client, 1, null, $this->client(), $token, 0));
        $this->commerce->enregistrer(Entite::Client, 1, $id, ['nom' => 'Client modifié'] + $this->client(), $this->token(), 1);
        $this->commerce->enregistrer(Entite::Client, 1, $id, ['nom' => 'Client modifié'] + $this->client(), $this->token(), 1);
        self::assertCount(2, $this->commerce->journal(Entite::Client, $id));
        $this->refuse(409, fn () => $this->commerce->enregistrer(Entite::Client, 1, $id, ['nom' => 'Ancienne saisie'] + $this->client(), $this->token(), 1));
        self::assertSame('Client modifié', $this->commerce->trouver(Entite::Client, $id)['nom'] ?? null);
    }

    public function testCommercialPermissionsAndProtectionOfOrderHistory(): void
    {
        $this->refuse(403, fn () => $this->commerce->enregistrer(Entite::Categorie, 1, null, ['nom' => 'Interdit'], $this->token(), 0));
        $id = $this->commerce->enregistrer(Entite::Client, 1, null, $this->client(), $this->token(), 0);
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur) VALUES ('C-1',$id,1)");
        $this->refuse(403, fn () => $this->commerce->changerArchive(Entite::Client, 1, $id, 1, true));
        $this->commerce->changerArchive(Entite::Client, 3, $id, 1, true);
        self::assertFalse($this->commerce->visible('EMPLOYE', Entite::Client, $this->commerce->trouver(Entite::Client, $id) ?? []));
        self::assertSame(1, $this->commerce->nombreCommandes($id));
        $this->commerce->changerArchive(Entite::Client, 3, $id, 2, false);
        self::assertSame(['restauration', 'archivage', 'creation'], array_column($this->commerce->journal(Entite::Client, $id), 'action'));
    }

    public function testCategoryRestrictionsAndExactProductAmounts(): void
    {
        $id = $this->commerce->enregistrer(Entite::Categorie, 3, null, ['nom' => 'SAV mobile'], $this->token(), 0);
        $base = ['reference' => 'SAV-17', 'nom' => 'Intervention', 'type' => 'service', 'id_categorie_commerciale' => (string) $id, 'prix_ariary' => '37000', 'actif' => '1'];
        $this->refuse(422, fn () => $this->commerce->enregistrer(Entite::Produit, 3, null, ['prix_ariary' => '1.5'] + $base, $this->token(), 0));
        $this->refuse(422, fn () => $this->commerce->enregistrer(Entite::Produit, 3, null, ['type' => 'produit'] + $base, $this->token(), 0));
        $service = $this->commerce->enregistrer(Entite::Produit, 3, null, ['stock' => '23'] + $base, $this->token(), 0);
        $fiche = $this->commerce->trouver(Entite::Produit, $service) ?? [];
        self::assertSame(37000, $fiche['prix_ariary']);
        self::assertNull($fiche['stock']);
        $this->refuse(422, fn () => $this->commerce->enregistrer(Entite::Produit, 2, null, ['reference' => 'sav-17'] + $base, $this->token(), 0));
        $this->refuse(409, fn () => $this->commerce->changerArchive(Entite::Categorie, 3, $id, 1, true));
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur) VALUES ('C-1',1,1)");
        $this->db->exec("INSERT INTO ligne_commande(id_commande,id_produit,quantite,prix_unitaire_ariary) VALUES (1,$service,2,37000)");
        $this->commerce->enregistrer(Entite::Produit, 3, $service, ['prix_ariary' => '40000'] + $base, $this->token(), 1);
        $this->commerce->changerArchive(Entite::Produit, 3, $service, 2, true);
        $this->commerce->changerArchive(Entite::Categorie, 3, $id, 1, true);
        $this->refuse(422, fn () => $this->commerce->changerArchive(Entite::Produit, 3, $service, 3, false));
        self::assertSame(74000, (int) $this->db->fetchField('SELECT quantite * prix_unitaire_ariary FROM ligne_commande'));
        $this->commerce->changerArchive(Entite::Categorie, 2, $id, 2, false);
        $this->commerce->changerArchive(Entite::Produit, 2, $service, 3, false);
        self::assertSame([], $this->db->fetchAll('PRAGMA foreign_key_check'));
    }

    public function testPaginationAndLiteralSearchUseTheWholeResult(): void
    {
        $filtres = ['q' => '', 'type' => '', 'categorie' => 0, 'disponibilite' => '', 'tri' => 'reference', 'ordre' => 'asc', 'page' => 1, 'archives' => false];
        $premiere = $this->commerce->liste(Entite::Produit, 'EMPLOYE', $filtres);
        $derniere = $this->commerce->liste(Entite::Produit, 'GESTIONNAIRE', ['page' => 10] + $filtres);
        self::assertCount(10, $premiere['lignes']);
        self::assertCount(4, $derniere['lignes']);
        self::assertSame(2, $derniere['page']);
        self::assertSame(14, $derniere['total']);
        $references = array_column([...$premiere['lignes'], ...$derniere['lignes']], 'reference');
        $triees = $references;
        sort($triees, SORT_STRING);
        self::assertSame($triees, $references);
        $id = $this->commerce->enregistrer(Entite::Client, 2, null, ['nom' => "Société d'audit 100%_"] + $this->client(), $this->token(), 0);
        $cherche = $this->commerce->liste(Entite::Client, 'ADMIN', ['q' => "d'audit 100%_", 'tri' => 'nom'] + $filtres);
        self::assertSame([$id], array_column($cherche['lignes'], 'id_client'));
    }

    public function testJournalFailureRollsBackTheEntityAndItsReceipt(): void
    {
        $this->db->exec("CREATE TRIGGER audit_test BEFORE INSERT ON journal_commercial BEGIN SELECT RAISE(ROLLBACK, 'simulated journal failure'); END");
        try {
            $this->commerce->enregistrer(Entite::Client, 2, null, $this->client(), $this->token(), 0);
            self::fail('La transaction aurait dû échouer.');
        } catch (PDOException $e) {
            self::assertStringContainsString('simulated journal failure', $e->getMessage());
        }
        self::assertSame(14, (int) $this->db->fetchField('SELECT COUNT(*) FROM client'));
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM soumission_commerciale'));
        $this->db->exec('DROP TRIGGER audit_test');
        self::assertGreaterThan(14, $this->commerce->enregistrer(Entite::Client, 2, null, $this->client(), $this->token(), 0));
    }

    public function testOnlyAdminCanChangeRolesAndLastAdminIsPreserved(): void
    {
        $gestion = new GestionRoles($this->db, $this->roles, $this->transaction);
        $this->refuse(403, fn () => $gestion->modifier(3, 1, 'EMPLOYE', 'ADMIN'));
        $this->refuse(409, fn () => $gestion->modifier(2, 2, 'ADMIN', 'GESTIONNAIRE'));
        $this->refuse(422, fn () => $gestion->modifier(2, 1, 'EMPLOYE', 'VISITEUR'));
        self::assertTrue($gestion->modifier(2, 1, 'EMPLOYE', 'GESTIONNAIRE'));
        self::assertTrue($this->roles->peutTraiterTickets(1));
        self::assertFalse($this->roles->estAdmin(1));
        self::assertFalse($gestion->modifier(2, 1, 'GESTIONNAIRE', 'GESTIONNAIRE'));
        $this->refuse(409, fn () => $gestion->modifier(2, 1, 'EMPLOYE', 'ADMIN'));
        self::assertSame(1, (int) $this->db->fetchField("SELECT COUNT(*) FROM journal_commercial WHERE action = 'role'"));
    }

    public function testUnverifiedAccountCannotBePromotedToAdmin(): void
    {
        $gestion = new GestionRoles($this->db, $this->roles, $this->transaction);
        $this->db->exec('UPDATE utilisateur SET email_verifie = 0 WHERE id_utilisateur = 1');

        $this->refuse(422, fn () => $gestion->modifier(2, 1, 'EMPLOYE', 'ADMIN'));
        self::assertSame('EMPLOYE', $this->roles->nom(1));
        self::assertSame(0, (int) $this->db->fetchField("SELECT COUNT(*) FROM journal_commercial WHERE action = 'role'"));

        $this->db->exec('UPDATE utilisateur SET email_verifie = 1 WHERE id_utilisateur = 1');
        self::assertTrue($gestion->modifier(2, 1, 'EMPLOYE', 'ADMIN'));
    }

    public function testUnverifiedAdminDoesNotCountAsAnAvailableReplacement(): void
    {
        $gestion = new GestionRoles($this->db, $this->roles, $this->transaction);
        $this->db->exec('UPDATE utilisateur SET email_verifie = 0,
            id_role = (SELECT id_role FROM utilisateur WHERE id_utilisateur = 2) WHERE id_utilisateur = 1');

        $this->refuse(409, fn () => $gestion->modifier(2, 2, 'ADMIN', 'GESTIONNAIRE'));
        self::assertSame('ADMIN', $this->roles->nom(2));
        self::assertSame(0, (int) $this->db->fetchField("SELECT COUNT(*) FROM journal_commercial WHERE action = 'role'"));

        self::assertTrue($gestion->modifier(2, 1, 'ADMIN', 'EMPLOYE'));
        $this->db->exec('UPDATE utilisateur SET email_verifie = 1 WHERE id_utilisateur = 1');
        self::assertTrue($gestion->modifier(2, 1, 'EMPLOYE', 'ADMIN'));
        self::assertTrue($gestion->modifier(2, 2, 'ADMIN', 'GESTIONNAIRE'));
    }

    /** @return array<string, string> */
    private function client(): array
    {
        return ['type' => 'particulier', 'nom' => 'Test client', 'telephone' => '+261 00 000 00 00'];
    }

    private function token(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function refuse(int $code, callable $operation): void
    {
        try {
            $operation();
            self::fail("Une réponse $code était attendue.");
        } catch (DomainException $e) {
            self::assertSame($code, $e->getCode());
        }
    }
}
