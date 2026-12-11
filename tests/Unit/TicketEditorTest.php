<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\TicketEditor;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class TicketEditorTest extends TestCase
{
    private SimplePdo $db;
    private TicketEditor $editor;

    protected function setUp(): void
    {
        $this->db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => ':memory:']]));
        foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $file) {
            if (substr($file, -10) !== '.mysql.sql') {
                $sql = file_get_contents($file);
                self::assertIsString($sql);
                $this->db->exec($sql);
            }
        }
        $stmt = $this->db->prepare('INSERT INTO utilisateur (id_utilisateur, nom, prenom, email, mot_de_passe, email_verifie, id_role) VALUES (?, ?, ?, ?, ?, 1, ?)');
        $stmt->execute([1, 'Admin', 'Test', 'admin@example.test', 'unused', 1]);
        $stmt->execute([2, 'Employee', 'Test', 'employee@example.test', 'unused', 2]);
        $stmt->execute([3, 'Other', 'Test', 'other@example.test', 'unused', 2]);
        $this->editor = new TicketEditor($this->db);
    }

    private function createTicket(): int
    {
        return $this->editor->save(2, null, 'Titre initial', 'Description du problème.', 1, 2, str_repeat('a', 64), '');
    }

    public function testCreationIsAtomicAndDuplicateSubmissionReturnsTheSameTicket(): void
    {
        $id = $this->createTicket();
        self::assertSame($id, $this->createTicket());
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM ticket'));
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM historique_ticket'));
        self::assertSame(2, (int) $this->db->fetchField('SELECT id_utilisateur FROM ticket'));
        self::assertSame(1, (int) $this->db->fetchField('SELECT id_statut FROM ticket'));
        self::assertSame(date('Y-m-d'), substr((string) $this->db->fetchField('SELECT date_creation FROM ticket'), 0, 10));
    }

    public function testAjaxRetryAfterCommittedCreationReturnsSameDestinationAndStillRequiresCsrf(): void
    {
        $token = str_repeat('e', 64);
        $app = new \flight\Engine();
        $data = new \flight\util\Collection(['csrf_token' => 'valid', 'submission_token' => $token,
            'titre' => 'Envoi réseau', 'description' => 'Réponse perdue après enregistrement.', 'id_categorie' => '1', 'id_priorite' => '2']);
        $request = new \flight\net\Request(['base' => '/', 'url' => '', 'type' => 'text/html', 'method' => 'POST',
            'ajax' => true, 'data' => $data, 'query' => new \flight\util\Collection()]);
        $app->map('request', static fn () => $request);
        $responses = [];
        $app->map('json', static function (array $result) use (&$responses): void { $responses[] = $result; });
        $status = 200;
        $app->map('halt', static function (int $code) use (&$status): void { $status = $code; });
        $session = $this->createMock(\flight\Session::class);
        $session->method('get')->willReturnCallback(static function (string $key) use ($token) {
            return $key === 'utilisateur' ? ['id' => 2] : ($key === 'ticket_forms' ? [$token => time() + 3600] : null);
        });
        $session->method('set')->willReturn($session);
        $session->method('delete')->willReturn($session);
        $csrf = $this->createMock(\App\Utils\Csrf::class);
        $csrf->method('verifier')->willReturnCallback(static fn (string $value): bool => $value === 'valid');
        $controller = new \App\Controller\TicketFormController($app, $session, new \App\Model\Ticket($this->db),
            new \App\Model\Role($this->db), $this->editor, $csrf, new \App\Utils\Feedback($session),
            new \Twig\Environment(new \Twig\Loader\FilesystemLoader(dirname(__DIR__, 2) . '/app/views')),
            new Config(['app' => ['base_url' => '/helpdesk/']]), new \App\Utils\AssociationsCommerciales($this->db));
        $controller->form(); // Le navigateur ne reçoit pas cette première réponse.
        $controller->form(); // Même requête et même jeton, sans nouvelle création.
        self::assertSame([['redirect' => '/helpdesk/tickets/1'], ['redirect' => '/helpdesk/tickets/1']], $responses);
        self::assertSame('no-store', $app->response()->getHeader('Cache-Control'));
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM ticket'));
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM ticket_soumission'));
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM historique_ticket'));
        $data['csrf_token'] = 'invalid';
        $controller->form();
        self::assertSame(403, $status);
        self::assertCount(2, $responses);
    }

    public function testOnlyActualChangesCreateHistoryAndStaleEditsAreRejected(): void
    {
        $id = $this->createTicket();
        $version = TicketEditor::version('Titre initial', 'Description du problème.', 1, 2);
        $this->editor->save(2, $id, 'Titre initial', 'Description du problème.', 1, 2, str_repeat('b', 64), $version);
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM historique_ticket'));
        $this->editor->save(2, $id, 'Nouveau titre', 'Description du problème.', 1, 3, str_repeat('b', 64), $version);
        self::assertSame(2, (int) $this->db->fetchField('SELECT COUNT(*) FROM historique_ticket'));
        self::assertSame('Informations modifiées : titre, priorité.', $this->db->fetchField('SELECT description FROM historique_ticket ORDER BY id_historique DESC LIMIT 1'));
        try {
            $this->editor->save(2, $id, 'Écriture dépassée', 'Description du problème.', 1, 2, str_repeat('c', 64), $version);
            self::fail('A stale edit must fail');
        } catch (\DomainException $error) {
            self::assertSame(409, $error->getCode());
        }
        self::assertSame('Nouveau titre', $this->db->fetchField('SELECT titre FROM ticket'));
    }

    public function testPermissionsAreRecheckedAndTrashCannotBeEdited(): void
    {
        $id = $this->createTicket();
        $version = TicketEditor::version('Titre initial', 'Description du problème.', 1, 2);
        foreach ([3, 0] as $actor) {
            try {
                $this->editor->save($actor, $id, 'Interdit', 'Description du problème.', 1, 2, str_repeat('b', 64), $version);
                self::fail('Unauthorized edit');
            } catch (\DomainException $error) {
                self::assertSame(403, $error->getCode());
            }
        }
        $this->db->exec('UPDATE ticket SET id_statut = 2');
        try {
            $this->editor->save(2, $id, 'Interdit', 'Description du problème.', 1, 2, str_repeat('b', 64), $version);
            self::fail('Closed employee edit');
        } catch (\DomainException $error) {
            self::assertSame(403, $error->getCode());
        }
        $this->editor->save(1, $id, 'Autorisé', 'Description du problème.', 1, 2, str_repeat('b', 64), $version);
        $this->db->exec("INSERT INTO ticket_corbeille (id_ticket, reference, id_auteur) VALUES (1, 'trash', 1)");
        $this->expectExceptionCode(404);
        $this->editor->save(1, $id, 'Corbeille', 'Description du problème.', 1, 2, str_repeat('b', 64), $version);
    }

    public function testHistoryFailureRollsBackTicketAndReceipt(): void
    {
        $this->db->exec("CREATE TRIGGER fail_history BEFORE INSERT ON historique_ticket BEGIN SELECT RAISE(ABORT, 'history unavailable'); END");
        try {
            $this->createTicket();
            self::fail('Expected failure');
        } catch (\PDOException $error) {
            self::assertStringContainsString('history unavailable', $error->getMessage());
        }
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM ticket'));
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM ticket_soumission'));
        self::assertCount(0, $this->db->fetchAll('PRAGMA foreign_key_check'));
    }

    public function testInitialErrorSurvivesAnAutomaticRollback(): void
    {
        $this->db->exec("CREATE TRIGGER fail_history_rollback BEFORE INSERT ON historique_ticket BEGIN SELECT RAISE(ROLLBACK, 'original ticket error'); END");
        try {
            $this->createTicket();
            self::fail('Failure expected');
        } catch (\PDOException $e) {
            self::assertStringContainsString('original ticket error', $e->getMessage());
        }
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM ticket'));
    }

    public function testPurgedReceiptCannotReturnADeadOrReusedTicket(): void
    {
        $id = $this->createTicket();
        $trash = new \App\Utils\TicketTrash($this->db);
        $trash->apply($id, 1, 'suppression', null);
        $trash->apply($id, 1, 'purge', (string) $this->db->fetchField('SELECT reference FROM ticket_corbeille'));
        $this->db->prepare("INSERT INTO ticket(id_ticket,titre,description,id_utilisateur,id_categorie,id_statut,id_priorite) VALUES (?,'Autre ticket','Autre description.',3,1,1,2)")->execute([$id]);
        $this->expectExceptionCode(409);
        $this->createTicket();
    }

    public function testReferenceAndLengthValidationLeaveDatabaseUntouched(): void
    {
        foreach ([['ab', 'Description valide.', 1, 1], ['Titre', 'court', 1, 1], ['Titre', 'Description valide.', 999, 1], ['Titre', 'Description valide.', 1, 999]] as [$title, $description, $category, $priority]) {
            try {
                $this->editor->save(2, null, $title, $description, $category, $priority, str_repeat('a', 64), '');
                self::fail('Invalid input must fail');
            } catch (\DomainException $error) {
                self::assertSame(422, $error->getCode());
            }
        }
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM ticket'));
    }
    public function testStatusNotificationRespectsPreferencesAndOwnership(): void
    {
        $id = $this->createTicket();
        $tickets = new \App\Model\Ticket($this->db);
        $notifications = new \App\Utils\Notifications($this->db);
        self::assertTrue($tickets->changerStatut($id, 2));
        self::assertSame(1, $notifications->unread(2));
        self::assertSame(0, $notifications->unread(1));
        self::assertFalse($notifications->markRead(3, 1));
        self::assertSame(1, $notifications->unread(2));
        self::assertTrue($notifications->markRead(2, 1));
        self::assertSame(0, $notifications->unread(2));
        self::assertTrue($tickets->changerStatut($id, 2));
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM notification'));
        $this->db->exec("INSERT INTO utilisateur_preferences (id_utilisateur, langue, notifications) VALUES (2, 'en', 0)");
        self::assertTrue($tickets->changerStatut($id, 3));
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM notification'));
        self::assertCount(0, $notifications->listing(3, 1)->fetchAll());
        (new \App\Utils\TicketTrash($this->db))->apply($id, 1, 'suppression', null);
        self::assertNull($notifications->listing(2, 1)->fetch()['accessible_ticket']);
        (new \App\Utils\TicketTrash($this->db))->apply($id, 1, 'purge', (string) $this->db->fetchField('SELECT reference FROM ticket_corbeille'));
        self::assertNull($notifications->listing(2, 1)->fetch()['id_ticket']);
        self::assertCount(0, $this->db->fetchAll('PRAGMA foreign_key_check'));
    }

    public function testNotificationFailureRollsBackStatusAndHistory(): void
    {
        $id = $this->createTicket();
        $this->db->exec("CREATE TRIGGER fail_notification BEFORE INSERT ON notification BEGIN SELECT RAISE(ABORT, 'notification unavailable'); END");
        try {
            (new \App\Model\Ticket($this->db))->changerStatut($id, 2);
            self::fail('Expected notification failure');
        } catch (\PDOException $error) {
            self::assertStringContainsString('notification unavailable', $error->getMessage());
        }
        self::assertSame(1, (int) $this->db->fetchField('SELECT id_statut FROM ticket'));
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM historique_ticket'));
    }
}
