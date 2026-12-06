<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Command\MigrateCommand;
use App\Model\Ticket;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\TicketPeriod;
use App\Utils\TicketTrash;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class DashboardTest extends TestCase
{
    private SimplePdo $db;
    private Ticket $tickets;

    protected function setUp(): void
    {
        $this->db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => ':memory:']]));
        foreach (MigrateCommand::listMigrationFiles(dirname(__DIR__, 2) . '/migrations', 'sqlite') as $file) {
            $sql = file_get_contents($file);
            self::assertIsString($sql);
            $this->db->exec($sql);
        }
        $this->db->exec("INSERT INTO utilisateur (id_utilisateur, nom, prenom, email, mot_de_passe, id_role)
            VALUES (1, 'Admin', 'A', 'admin@example.test', 'unused', 1),
                   (2, 'Employee', 'B', 'employee@example.test', 'unused', 2)");
        $this->db->exec("INSERT INTO ticket (id_ticket, titre, description, date_creation, id_utilisateur, id_categorie, id_statut, id_priorite) VALUES
            (1, 'Start', '', '2026-12-01 00:00:00', 2, 1, 1, 4),
            (2, 'End', '', '2026-12-06 23:59:59', 2, 1, 3, 4),
            (3, 'Other owner', '', '2026-12-02 12:00:00', 1, 1, 2, 3),
            (4, 'Before', '', '2026-11-30 23:59:59', 2, 1, 1, 1),
            (5, 'After', '', '2026-12-07 00:00:00', 2, 1, 1, 4),
            (6, 'Trash', '', '2026-12-03 00:00:00', 2, 1, 1, 4)");
        (new TicketTrash($this->db))->apply(6, 1, 'suppression', null);
        $this->tickets = new Ticket($this->db);
    }

    public function testDashboardMatchesListForEachRoleAndEachBreakdown(): void
    {
        $period = ['debut' => '2026-12-01', 'fin' => '2026-12-06'];
        foreach ([false, true] as $admin) {
            $rows = $this->tickets->dashboard(2, $admin, $period);
            $total = array_sum(array_column($rows, 'total'));
            self::assertSame($admin ? 3 : 2, $total);
            self::assertSame($total, $this->tickets->compter(2, $admin, $period));
            self::assertCount($total, $this->tickets->lister(2, $admin, $period, 'date', 'asc', 100, 0));
            foreach (['statut' => 'id_statut', 'priorite' => 'id_priorite'] as $filter => $column) {
                $counts = [];
                foreach ($rows as $row) {
                    $id = (int) $row[$column];
                    $counts[$id] = ($counts[$id] ?? 0) + (int) $row['total'];
                }
                foreach ($counts as $id => $count) {
                    self::assertSame($count, $this->tickets->compter(2, $admin, array_merge($period, [$filter => $id])));
                }
            }
            $alertFilters = array_merge($period, ['attention' => '1']);
            self::assertSame($admin ? 2 : 1, $this->tickets->compter(2, $admin, $alertFilters));
            self::assertCount($admin ? 2 : 1, $this->tickets->lister(2, $admin, $alertFilters, 'date', 'asc', 100, 0));
        }
    }

    public function testResetWithoutPasswordDoesNotConsumeToken(): void
    {
        $tokens = new \App\Model\Jeton($this->db);
        $token = $tokens->creer(2, 'reset');
        self::assertFalse($tokens->utiliser($token, 'reset'));
        self::assertNotNull($tokens->trouver($token, 'reset'));
        self::assertFalse($this->db->inTransaction());
    }

    public function testChangesAppearImmediatelyWithoutStaleCache(): void
    {
        $period = ['debut' => '2026-12-01', 'fin' => '2026-12-06'];
        $before = $this->tickets->dashboard(2, false, $period);
        (new TicketTrash($this->db))->apply(1, 1, 'suppression', null);
        $after = $this->tickets->dashboard(2, false, $period);
        self::assertSame(2, array_sum(array_column($before, 'total')));
        self::assertSame(1, array_sum(array_column($after, 'total')));
    }

    /** @dataProvider invalidPeriods */
    public function testRejectsInvalidPeriods(mixed $start, mixed $end): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TicketPeriod::parse($start, $end);
    }

    /** @return list<array{mixed,mixed}> */
    public function invalidPeriods(): array
    {
        return [
            ['2026-02-30', '2026-03-01'], ['2026-12-06', '2026-12-01'],
            ['2025-01-01', '2026-12-01'], [['2026-12-01'], '2026-12-06'],
            ['2026-1-1', '2026-12-06'], ['bad', 'bad'],
        ];
    }

    public function testDefaultPeriodAndSingleDayAreValid(): void
    {
        $period = TicketPeriod::parse(null, null);
        self::assertSame(date('Y-m-d'), $period['fin']);
        self::assertSame(date('Y-m-d', (int) strtotime('-29 days')), $period['debut']);
        self::assertSame(['debut' => '2026-12-01', 'fin' => '2026-12-01'], TicketPeriod::parse('2026-12-01', '2026-12-01'));
    }
}
