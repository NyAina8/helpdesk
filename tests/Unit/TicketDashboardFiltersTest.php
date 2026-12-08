<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\TicketController;
use App\Model\Role;
use App\Model\Ticket;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class TicketDashboardFiltersTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $sessionData = [];
    /**
     * @param array<string,mixed> $query
     * @param Ticket&\PHPUnit\Framework\MockObject\MockObject $ticket
     */
    private function controller(Engine $app, Ticket $ticket, array $query): TicketController
    {
        $request = new Request(['base' => '/', 'url' => '', 'type' => 'text/html', 'method' => 'GET', 'query' => new Collection($query)]);
        $app->map('request', fn () => $request);
        $session = $this->createMock(Session::class);
        $this->sessionData = ['utilisateur' => ['id' => 2]];
        $session->method('get')->willReturnCallback(fn (string $key) => $this->sessionData[$key] ?? null);
        $session->method('set')->willReturnCallback(function (string $key, $value) use ($session): Session {
            $this->sessionData[$key] = $value;
            return $session;
        });
        $session->method('delete')->willReturnCallback(function (string $key) use ($session): Session {
            unset($this->sessionData[$key]);
            return $session;
        });
        $role = $this->createMock(Role::class);
        $role->method('estAdmin')->willReturn(true);
        $ticket->method('getCategories')->willReturn([]);
        $ticket->method('getStatuts')->willReturn([]);
        $ticket->method('getPriorites')->willReturn([]);
        return new TicketController($app, $session, $ticket, $role, new \App\Utils\Feedback($session), $this->createMock(\App\Utils\AssociationsCommerciales::class));
    }

    public function testListKeepsDashboardPeriodAndAlertAcrossPagination(): void
    {
        $app = new Engine();
        $ticket = $this->createMock(Ticket::class);
        $query = ['debut' => '2026-12-01', 'fin' => '2026-12-06', 'attention' => '1', 'page' => '2'];
        $ticket->expects(self::once())->method('compter')->with(2, true, self::callback(
            fn (array $filters): bool => $filters['debut'] === $query['debut'] && $filters['fin'] === $query['fin'] && $filters['attention'] === '1'
        ))->willReturn(8);
        $ticket->method('lister')->willReturn([]);
        $captured = [];
        $app->map('render', function (string $name, array $data) use (&$captured): void { $captured = $data; });
        $this->controller($app, $ticket, $query)->index();
        self::assertSame(2, $captured['page']);
        self::assertSame('2026-12-01', $captured['parametres']['debut']);
        self::assertSame('1', $captured['parametres']['attention']);
    }

    public function testStatusChangeConfirmsSuccessAfterRedirect(): void
    {
        $app = new Engine();
        $ticket = $this->createMock(Ticket::class);
        $ticket->method('findById')->willReturn(['id_ticket' => 1]);
        $ticket->method('changerStatut')->willReturn(true);
        $controller = $this->controller($app, $ticket, []);
        $app->request()->data = new Collection(['id_statut' => '2']);
        $target = '';
        $app->map('redirect', function (string $url, int $status) use (&$target): void {
            $target = $url;
            self::assertSame(303, $status);
        });
        $controller->changerStatut('1');
        self::assertStringContainsString('/tickets/1?', $target);
        self::assertSame('Statut du ticket enregistré.', $this->sessionData['feedback_messages'][0]['message']);
    }

    public function testInvalidPeriodRejectsListAndStatusChangeBeforeMutation(): void
    {
        $app = new Engine();
        $status = 0;
        $app->map('halt', function (int $code) use (&$status): void { $status = $code; });
        $ticket = $this->createMock(Ticket::class);
        $ticket->method('findById')->willReturn(['id_ticket' => 1]);
        $ticket->expects(self::never())->method('compter');
        $ticket->expects(self::never())->method('changerStatut');
        $controller = $this->controller($app, $ticket, ['debut' => 'invalid']);
        $controller->index();
        self::assertSame(400, $status);
        $status = 0;
        $controller->changerStatut('1');
        self::assertSame(400, $status);
    }
}
