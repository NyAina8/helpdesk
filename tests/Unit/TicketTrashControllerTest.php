<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\TicketTrashController;
use App\Model\Role;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\TicketTrash;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class TicketTrashControllerTest extends TestCase
{
    private Engine $app;
    private Request $request;
    /** @var TicketTrash&MockObject */
    private TicketTrash $trash;
    private TicketTrashController $controller;
    /** @var array<string,mixed> */
    private array $sessionData = [];
    private int $status = 200;
    private string $redirect = '';
    private bool $admin = true;

    protected function setUp(): void
    {
        $this->app = new Engine();
        $this->request = new Request([
            'base' => '/', 'url' => '', 'type' => 'application/x-www-form-urlencoded',
            'method' => 'POST', 'data' => new Collection(['csrf_token' => 'csrf-valid']),
            'query' => new Collection(),
        ]);
        $this->app->map('request', fn () => $this->request);
        $this->app->map('halt', function (int $code, string $message): void {
            $this->status = $code;
        });
        $this->app->map('redirect', function (string $url, int $code): void {
            $this->redirect = $url;
            $this->status = $code;
        });
        $this->sessionData = ['utilisateur' => ['id' => 1]];
        $session = $this->createMock(Session::class);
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
        $role->method('estAdmin')->willReturnCallback(fn (int $id): bool => $this->admin && $id === 1);
        $this->trash = $this->createMock(TicketTrash::class);
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/app/views'), ['strict_variables' => true]);
        $translator = new \App\Utils\Translator();
        $twig->addExtension($translator);
        $twig->addGlobal('translator', $translator);
        $feedback = new \App\Utils\Feedback($session);
        $twig->addGlobal('feedback', $feedback);
        $twig->addGlobal('base_url', '/helpdesk/');
        $twig->addGlobal('csp_nonce', 'test-nonce');
        $csrf = $this->createMock(Csrf::class);
        $csrf->method('token')->willReturn('csrf-valid');
        $csrf->method('verifier')->willReturnCallback(fn (string $value): bool => $value === 'csrf-valid');
        $this->controller = new TicketTrashController(
            $this->app, $session, $role, $this->trash, $twig, $csrf,
            new Config(['app' => ['base_url' => '/helpdesk/']]), $feedback
        );
    }

    private function confirm(string $action = 'suppression'): void
    {
        $this->trash->method('find')->willReturn([
            'id_ticket' => 7, 'titre' => '<script>alert(1)</script>', 'history_count' => 2,
            'reference' => $action === 'suppression' ? null : 'trash-version',
        ]);
        $this->controller->confirm('7', $action);
        $this->request->data['confirmation'] = $this->sessionData['ticket_action_7_' . $action]['token'];
    }

    public function testConfirmationIsReadOnlyAndEscapesTicketTitle(): void
    {
        $this->trash->expects(self::never())->method('apply');
        $this->confirm();
        $html = $this->app->response()->getBody();
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('name="csrf_token" value="csrf-valid"', $html);
        self::assertStringContainsString('action="/helpdesk/tickets/7/suppression"', $html);
        self::assertStringContainsString('Annuler', $html);
    }

    public function testDeleteRequiresConfirmationEvenWithValidCsrf(): void
    {
        $this->trash->expects(self::never())->method('apply');
        $this->controller->execute('7', 'suppression');
        self::assertSame(400, $this->status);
    }

    public function testConfirmedDeletionRedirectsAndCannotBeReplayed(): void
    {
        $this->confirm();
        $this->trash->expects(self::once())->method('apply')->with(7, 1, 'suppression', null);
        $this->controller->execute('7', 'suppression');
        self::assertSame(303, $this->status);
        self::assertSame('/helpdesk/corbeille', $this->redirect);
        $this->controller->execute('7', 'suppression');
        self::assertSame(400, $this->status);
    }

    public function testSuccessMessageAppearsAfterDeletionAndIsNotRepeated(): void
    {
        $this->confirm();
        $this->trash->expects(self::once())->method('apply')->with(7, 1, 'suppression', null);
        $this->controller->execute('7', 'suppression');
        $this->app->response()->clearBody();
        $this->trash->method('listing')->willReturn([]);
        $this->controller->index();
        self::assertStringContainsString('Ticket mis à la corbeille.', $this->app->response()->getBody());
        self::assertStringContainsString('role="status"', $this->app->response()->getBody());
        $this->app->response()->clearBody();
        $this->controller->index();
        self::assertStringNotContainsString('Ticket mis à la corbeille.', $this->app->response()->getBody());
    }

    public function testInvalidCsrfPreventsMutation(): void
    {
        $this->confirm();
        $this->request->data['csrf_token'] = 'invalid';
        $this->trash->expects(self::never())->method('apply');
        $this->controller->execute('7', 'suppression');
        self::assertSame(403, $this->status);
    }

    public function testExpiredConfirmationPreventsMutation(): void
    {
        $this->confirm();
        $this->sessionData['ticket_action_7_suppression']['expires'] = time() - 1;
        $this->trash->expects(self::never())->method('apply');
        $this->controller->execute('7', 'suppression');
        self::assertSame(400, $this->status);
    }

    public function testConfirmationIsBoundToTicketAndAction(): void
    {
        $this->confirm();
        $this->trash->expects(self::never())->method('apply');
        $this->controller->execute('8', 'suppression');
        self::assertSame(400, $this->status);
        $this->controller->execute('7', 'purge');
        self::assertSame(400, $this->status);
    }

    public function testPurgeRequiresCorrectTicketNumber(): void
    {
        $this->confirm('purge');
        $this->request->data['ticket_number'] = '8';
        $this->trash->expects(self::once())->method('apply')->with(7, 1, 'purge', 'trash-version');
        $this->controller->execute('7', 'purge');
        self::assertSame(400, $this->status);
        $this->request->data['ticket_number'] = '7';
        $this->controller->execute('7', 'purge');
        self::assertSame(303, $this->status);
    }

    public function testRestorationReturnsToTicket(): void
    {
        $this->confirm('restauration');
        $this->trash->expects(self::once())->method('apply')->with(7, 1, 'restauration', 'trash-version');
        $this->controller->execute('7', 'restauration');
        self::assertSame('/helpdesk/tickets/7', $this->redirect);
    }

    public function testEmployeeCannotReadTrashOrJournalOrMutate(): void
    {
        $this->admin = false;
        $this->trash->expects(self::never())->method('apply');
        $this->trash->expects(self::never())->method('listing');
        $this->trash->expects(self::never())->method('journal');
        $this->trash->expects(self::never())->method('find');
        $this->controller->index();
        self::assertSame(403, $this->status);
        $this->controller->journal();
        self::assertSame(403, $this->status);
        $this->controller->confirm('7', 'suppression');
        self::assertSame(403, $this->status);
        $this->controller->execute('7', 'suppression');
        self::assertSame(403, $this->status);
    }

    public function testEmptyTrashAndJournalRender(): void
    {
        $this->trash->method('listing')->willReturn([]);
        $this->trash->method('journal')->willReturn([]);
        $this->controller->index();
        $this->controller->journal();
        $html = $this->app->response()->getBody();
        self::assertStringContainsString('Aucun ticket', $html);
        self::assertStringContainsString('Aucune action', $html);
    }

    public function testRoutesMatchActionsAndKeepAuthAdminAndCsrfMiddleware(): void
    {
        $app = $this->app;
        $router = $app->router();
        $session = $this->createMock(Session::class);
        require dirname(__DIR__, 2) . '/app/config/routes.php';
        $routes = array_filter($router->getRoutes(), static function (\flight\net\Route $route): bool {
            return is_array($route->callback) && $route->callback[0] === TicketTrashController::class;
        });
        self::assertCount(4, $routes);
        foreach ($routes as $route) {
            self::assertContains(\App\Middleware\AuthMiddleware::class, $route->middleware);
            self::assertContains(\App\Middleware\AdminMiddleware::class, $route->middleware);
            self::assertContains(\App\Middleware\CsrfMiddleware::class, $route->middleware);
            if (strpos($route->pattern, '@action') !== false) {
                foreach (['suppression', 'restauration', 'purge'] as $action) {
                    self::assertTrue($route->matchUrl('/tickets/7/' . $action));
                    self::assertSame(['id' => '7', 'action' => $action], $route->params);
                }
                self::assertFalse($route->matchUrl('/tickets/7/statut'));
                self::assertFalse($route->matchUrl('/tickets/7/invalid'));
            }
        }
    }
    public function testConfirmationRetainsOnlyAllowedListContext(): void
    {
        $this->request->query->setData(['recherche' => '<script>', 'page' => '3', 'redirect' => 'https://example.test']);
        $this->confirm();
        $html = $this->app->response()->getBody();
        self::assertStringContainsString('/suppression?recherche=%3Cscript%3E&amp;page=3', $html);
        self::assertStringContainsString('/tickets/7?recherche=%3Cscript%3E&amp;page=3', $html);
        self::assertStringNotContainsString('example.test', $html);
    }

    public function testPurgeReturnsToTheSameTrashPage(): void
    {
        $this->request->query->setData(['page' => '3']);
        $this->confirm('purge');
        $this->request->data['ticket_number'] = '7';
        $this->trash->expects(self::once())->method('apply')->with(7, 1, 'purge', 'trash-version');
        $this->controller->execute('7', 'purge');
        self::assertSame('/helpdesk/corbeille?page=3', $this->redirect);
        self::assertSame(303, $this->status);
    }
}
