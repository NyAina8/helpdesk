<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Command\MigrateCommand;
use App\Model\Ticket;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\TicketTrash;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class TicketTrashTest extends TestCase
{
    private SimplePdo $db;
    private TicketTrash $trash;

    protected function setUp(): void
    {
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => ':memory:'],
        ]));
        foreach (MigrateCommand::listMigrationFiles(dirname(__DIR__, 2) . '/migrations', 'sqlite') as $file) {
            $sql = file_get_contents($file);
            self::assertIsString($sql);
            $this->db->exec($sql);
        }
        $statement = $this->db->prepare(
            'INSERT INTO utilisateur (id_utilisateur, nom, prenom, email, mot_de_passe, id_role)
             VALUES (?, ?, ?, ?, ?, (SELECT id_role FROM role WHERE libelle = ?))'
        );
        $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        $statement->execute([1, 'Admin', 'Local', 'admin@example.test', $hash, 'ADMIN']);
        $statement->execute([2, 'Employee', 'Local', 'employee@example.test', $hash, 'EMPLOYE']);
        $this->db->exec("INSERT INTO ticket (id_ticket, titre, description, id_utilisateur, id_categorie, id_statut, id_priorite)
            VALUES (1, 'Printer', 'Broken printer', 2, 1, 1, 1), (2, 'Network', 'Offline', 2, 1, 1, 1)");
        $this->db->exec("INSERT INTO historique_ticket (id_ticket, action, description) VALUES (1, 'Création', 'Original history')");
        $this->trash = new TicketTrash($this->db);
    }

    private function reference(): string
    {
        $ticket = $this->trash->find(1);
        self::assertNotNull($ticket);
        self::assertIsString($ticket['reference']);
        return $ticket['reference'];
    }

    public function testSoftDeleteHidesTicketAndRestorationPreservesHistory(): void
    {
        $tickets = new Ticket($this->db);
        $before = $tickets->findById(1);
        $history = $tickets->getHistorique(1);
        $this->trash->apply(1, 1, 'suppression', null);
        self::assertNull($tickets->findById(1));
        self::assertSame(1, $tickets->compter(2, false, []));
        self::assertSame(1, $tickets->compter(1, true, []));
        self::assertCount(1, $tickets->lister(1, true, [], 'date', 'desc', 20, 0));
        self::assertFalse($tickets->changerStatut(1, 2));
        self::assertSame($history, $tickets->getHistorique(1));
        self::assertCount(1, $this->trash->listing(1));

        $this->trash->apply(1, 1, 'restauration', $this->reference());
        self::assertSame($before, $tickets->findById(1));
        self::assertSame($history, $tickets->getHistorique(1));
        self::assertCount(0, $this->trash->listing(1));
        self::assertSame(['restauration', 'suppression'], array_column($this->trash->journal(1), 'action'));
    }

    public function testPurgeDeletesOnlyTicketAndItsHistoryButRetainsAudit(): void
    {
        $this->trash->apply(1, 1, 'suppression', null);
        $this->trash->apply(1, 1, 'purge', $this->reference());
        self::assertNull($this->trash->find(1));
        self::assertNotNull($this->trash->find(2));
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM historique_ticket'));
        self::assertCount(0, $this->trash->listing(1));
        self::assertSame(2, (int) $this->db->fetchField('SELECT COUNT(*) FROM utilisateur'));
        self::assertSame(5, (int) $this->db->fetchField('SELECT COUNT(*) FROM categorie'));
        $journal = $this->trash->journal(1);
        self::assertSame(['purge', 'suppression'], array_column($journal, 'action'));
        self::assertSame('Printer', $journal[0]['titre_ticket']);
        self::assertSame('Local Admin', $journal[0]['nom_auteur']);
        $statement = $this->db->prepare('PRAGMA foreign_key_check');
        $statement->execute();
        self::assertSame([], $statement->fetchAll());
    }

    public function testEmployeesCannotDeleteEvenTheirOwnTicket(): void
    {
        try {
            $this->trash->apply(1, 2, 'suppression', null);
            self::fail('Employee was able to delete a ticket.');
        } catch (\DomainException $error) {
            self::assertSame(403, $error->getCode());
        }
        self::assertNotNull((new Ticket($this->db))->findById(1));
        self::assertCount(0, $this->trash->journal(1));
    }

    public function testActiveTicketCannotBePurged(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionCode(409);
        $this->trash->apply(1, 1, 'purge', null);
    }

    public function testStaleConfirmationCannotPurgeATicketDeletedAgain(): void
    {
        $this->trash->apply(1, 1, 'suppression', null);
        $old = $this->reference();
        $this->trash->apply(1, 1, 'restauration', $old);
        $this->trash->apply(1, 1, 'suppression', null);
        try {
            $this->trash->apply(1, 1, 'purge', $old);
            self::fail('A stale confirmation was accepted.');
        } catch (\DomainException $error) {
            self::assertSame(409, $error->getCode());
        }
        self::assertNotNull($this->trash->find(1));
        self::assertCount(3, $this->trash->journal(1));
    }

    public function testUnexpectedDependencyBlocksPurgeAndRollsBackEverything(): void
    {
        $this->db->exec('CREATE TABLE attachment (id INTEGER PRIMARY KEY, id_ticket INTEGER REFERENCES ticket(id_ticket))');
        $this->db->exec('INSERT INTO attachment (id_ticket) VALUES (1)');
        $this->trash->apply(1, 1, 'suppression', null);
        $reference = $this->reference();
        try {
            $this->trash->apply(1, 1, 'purge', $reference);
            self::fail('An unknown dependency was silently removed.');
        } catch (\PDOException $error) {
            self::assertSame(19, (int) ($error->errorInfo[1] ?? 0) & 255);
        }
        self::assertSame($reference, $this->reference());
        self::assertCount(1, (new Ticket($this->db))->getHistorique(1));
        self::assertCount(1, $this->trash->journal(1));
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM attachment'));
    }

    public function testAuditFailureRollsBackSoftDeletion(): void
    {
        $this->db->exec("CREATE TRIGGER fail_audit BEFORE INSERT ON journal_suppression BEGIN SELECT RAISE(ABORT, 'audit unavailable'); END");
        try {
            $this->trash->apply(1, 1, 'suppression', null);
            self::fail('Deletion succeeded without an audit record.');
        } catch (\PDOException $error) {
            self::assertStringContainsString('audit unavailable', $error->getMessage());
        }
        self::assertCount(0, $this->trash->listing(1));
        self::assertNotNull((new Ticket($this->db))->findById(1));
    }
}
