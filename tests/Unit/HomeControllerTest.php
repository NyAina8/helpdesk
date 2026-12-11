<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\HomeController;
use App\Model\Role;
use App\Model\Ticket;
use App\Utils\Csrf;
use App\Utils\Profile;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class HomeControllerTest extends TestCase
{
    /** @param array<string,mixed> $query */
    private function controller(Engine $app, Ticket $ticket, bool $admin, array $query, bool $guest = false, bool $notifications = true, bool $sansAlertes = false): HomeController
    {
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturn($guest ? null : ['id' => 2, 'prenom' => '<script>']);
        $role = $this->createMock(Role::class);
        $role->method('estAdmin')->with(2)->willReturn($admin);
        $request = new Request([
            'base' => '/', 'url' => '', 'type' => 'text/html', 'method' => 'GET', 'query' => new Collection($query),
        ]);
        $app->map('request', fn () => $request);
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/app/views'), ['strict_variables' => true]);
        $translator = new \App\Utils\Translator();
        $twig->addExtension($translator);
        $twig->addGlobal('translator', $translator);
        $twig->addGlobal('base_url', '/helpdesk/');
        $csrf = $this->createMock(Csrf::class);
        $csrf->method('token')->willReturn('valid-csrf');
        $profiles = $this->createMock(Profile::class);
        $profiles->method('get')->willReturn(['notifications' => $notifications ? 1 : 0]);
        $commerce = $this->createMock(\App\Utils\DashboardCommercial::class);
        $commerce->method('indicateurs')->willReturn([
            'stock_bas' => $admin ? ($sansAlertes ? 0 : 2) : null, 'retards' => $sansAlertes ? 0 : 3, 'seuil_stock_bas' => 5, 'delai_retard_jours' => 7,
            'global' => $admin, 'clients' => 0, 'produits' => 0, 'ruptures' => 0, 'montant' => 0, 'total' => $admin ? 0 : 2,
            'commandes_du_jour' => $admin ? 0 : 4, 'statuts' => [],
            'commandes_par_jour' => $admin ? ['2026-12-01' => 0] : ['2026-12-01' => 2, '2026-12-02' => 0, '2026-12-03' => 0],
        ]);
        return new HomeController($app, $session, $role, $ticket, $twig, $csrf, $profiles, $commerce);
    }

    public function testDashboardRendersScopedTotalsLinksAndNoCss(): void
    {
        $app = new Engine();
        $ticket = $this->createMock(Ticket::class);
        $period = ['debut' => '2026-12-01', 'fin' => '2026-12-03'];
        $ticket->expects(self::once())->method('dashboard')->with(2, false, $period)->willReturn([
            ['id_statut' => 1, 'statut' => 'Ouvert', 'id_priorite' => 4, 'priorite' => 'Critique', 'niveau' => 4, 'total' => 2],
            ['id_statut' => 3, 'statut' => 'Résolu', 'id_priorite' => 4, 'priorite' => 'Critique', 'niveau' => 4, 'total' => 1],
        ]);
        $this->controller($app, $ticket, false, $period)->index();
        $html = $app->response()->getBody();
        self::assertStringContainsString('Tableau de bord', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('2 ticket(s) de priorité', $html);
        self::assertStringContainsString('tickets?debut=2026-12-01&amp;fin=2026-12-03', $html);
        self::assertStringContainsString('attention=1', $html);
        self::assertStringContainsString('3 commande(s) en retard', $html);
        self::assertStringContainsString('href="/helpdesk/commandes?retard=1"', $html);
        self::assertStringContainsString('<span aria-hidden="true">⏱</span>', $html);
        self::assertStringNotContainsString('produits?disponibilite=stock_bas', $html);
        self::assertStringContainsString('statut=3', $html);
        self::assertStringContainsString('Critique : 3', $html);
        self::assertStringContainsString('Source :', $html);
        self::assertStringContainsString('vos tickets uniquement', $html);
        self::assertStringContainsString('<dt>Commandes du jour</dt><dd>4</dd>', $html);
        self::assertStringContainsString('<polyline points="60,20 280,130 500,130"', $html);
        self::assertStringContainsString('<time datetime="2026-12-02">2026-12-02</time></th><td>0</td>', $html);
        self::assertStringContainsString('<svg', $html);
        self::assertStringNotContainsString('<style', $html);
        self::assertStringNotContainsString('style=', $html);
        self::assertStringNotContainsString('Gérer la corbeille', $html);
    }

    public function testEmptyAdminDashboard(): void
    {
        $app = new Engine();
        $ticket = $this->createMock(Ticket::class);
        $ticket->method('dashboard')->willReturn([]);
        $this->controller($app, $ticket, true, ['debut' => '2026-12-01', 'fin' => '2026-12-01'])->index();
        $html = $app->response()->getBody();
        self::assertStringContainsString('Aucun ticket créé', $html);
        self::assertStringContainsString('Gérer la corbeille', $html);
        self::assertStringContainsString('2 produit(s) en stock bas', $html);
        self::assertStringContainsString('href="/helpdesk/produits?disponibilite=stock_bas"', $html);
        self::assertStringContainsString('<span aria-hidden="true">⚠</span>', $html);
        self::assertStringContainsString('<dt>Commandes du jour</dt><dd>0</dd>', $html);
        self::assertStringContainsString('<circle cx="280" cy="130"', $html);
        self::assertStringNotContainsString('<polyline', $html);
    }

    public function testDisabledNotificationsHideAlertAndKeepSettingsAccessible(): void
    {
        $app = new Engine();
        $ticket = $this->createMock(Ticket::class);
        $ticket->method('dashboard')->willReturn([
            ['id_statut' => 1, 'statut' => 'Ouvert', 'id_priorite' => 4, 'priorite' => 'Critique', 'niveau' => 4, 'total' => 2],
        ]);
        $this->controller($app, $ticket, false, [], false, false)->index();
        $html = $app->response()->getBody();
        self::assertStringContainsString('Notifications désactivées', $html);
        self::assertStringContainsString('/helpdesk/profil', $html);
        self::assertStringNotContainsString('2 ticket(s) de priorité', $html);
        self::assertStringNotContainsString('commande(s) en retard', $html);
        self::assertStringNotContainsString('produits?disponibilite=stock_bas', $html);
        self::assertStringContainsString('Critique : 2', $html);
    }

    public function testEmptyCommercialAlertsDoNotLinkToUnrelatedLists(): void
    {
        $app = new Engine();
        $ticket = $this->createMock(Ticket::class);
        $ticket->method('dashboard')->willReturn([]);
        $this->controller($app, $ticket, true, [], false, true, true)->index();
        $html = $app->response()->getBody();
        self::assertStringContainsString('Aucun produit en stock bas.', $html);
        self::assertStringContainsString('Aucune commande en retard.', $html);
        self::assertStringNotContainsString('produits?disponibilite=stock_bas', $html);
        self::assertStringNotContainsString('commandes?retard=1', $html);
    }

    public function testInvalidPeriodDoesNotQueryDatabase(): void
    {
        $app = new Engine();
        $status = 0;
        $app->map('halt', function (int $code) use (&$status): void { $status = $code; });
        $ticket = $this->createMock(Ticket::class);
        $ticket->expects(self::never())->method('dashboard');
        $this->controller($app, $ticket, false, ['debut' => '2026-02-30'])->index();
        self::assertSame(400, $status);
    }

    public function testIndexRedirectsGuest(): void
    {
        $app = new Engine();
        $target = '';
        $app->map('redirect', function (string $url) use (&$target): void { $target = $url; });
        $ticket = $this->createMock(Ticket::class);
        $ticket->expects(self::never())->method('dashboard');
        $this->controller($app, $ticket, false, [], true)->index();
        self::assertSame('/login', $target);
    }
}
