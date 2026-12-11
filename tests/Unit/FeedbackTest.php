<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\FeedbackController;
use App\Utils\Feedback;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class FeedbackTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $stored = [];

    private function feedback(): Feedback
    {
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(fn (string $key) => $this->stored[$key] ?? null);
        $session->method('set')->willReturnCallback(function (string $key, $value) use ($session): Session {
            $this->stored[$key] = $value;
            return $session;
        });
        $session->method('delete')->willReturnCallback(function (string $key) use ($session): Session {
            unset($this->stored[$key]);
            return $session;
        });
        return new Feedback($session);
    }

    private function twig(): Environment
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/app/views'), ['strict_variables' => true]);
        $translator = new \App\Utils\Translator();
        $twig->addExtension($translator);
        $twig->addGlobal('translator', $translator);
        $twig->addGlobal('base_url', '/helpdesk/');
        return $twig;
    }

    public function testNotificationSurvivesRedirectAndIsEscapedAndConsumedOnce(): void
    {
        $this->feedback()->success('Ticket <script>alert(1)</script> restauré.');
        $twig = $this->twig();
        $twig->addGlobal('feedback', $this->feedback());
        $html = $twig->render('partials/feedback.twig');
        self::assertStringContainsString('Succès :', $html);
        self::assertStringContainsString('role="status"', $html);
        self::assertStringContainsString('Fermer cette notification', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertSame('', trim($twig->render('partials/feedback.twig')));
    }

    public function testMultipleNotificationsAreBoundedWithoutAnExpiryTimer(): void
    {
        $feedback = $this->feedback();
        for ($index = 1; $index <= 8; $index++) {
            $feedback->success('Action ' . $index);
        }
        $messages = $feedback->pull();
        self::assertCount(5, $messages);
        self::assertSame('Action 4', $messages[0]['message']);
        self::assertSame('Action 8', $messages[4]['message']);
    }

    public function testUnexpectedErrorHidesTechnicalDetailsAndSuppliesAReference(): void
    {
        $app = new Engine();
        $controller = new FeedbackController($app, $this->twig());
        $controller->unexpected(new \PDOException('SQLSTATE password=secret SELECT * FROM private_table'));
        $html = $app->response()->getBody();
        self::assertSame(500, $app->response()->status());
        self::assertSame('no-store', $app->response()->getHeader('Cache-Control'));
        self::assertStringContainsString('role="alert"', $html);
        self::assertStringContainsString('vérifiez son résultat avant de recommencer', $html);
        self::assertStringContainsString('Référence à communiquer au support', $html);
        self::assertStringNotContainsString('SQLSTATE', $html);
        self::assertStringNotContainsString('secret', $html);
        self::assertStringNotContainsString('PDOException', $html);
        self::assertStringNotContainsString('<style', $html);
    }

    public function testExpectedErrorKeepsHelpfulTextAndEscapesMarkup(): void
    {
        $app = new Engine();
        (new FeedbackController($app, $this->twig()))->show(403, 'Accès interdit <script>');
        $html = $app->response()->getBody();
        self::assertSame(403, $app->response()->status());
        self::assertStringContainsString('Erreur 403', $html);
        self::assertStringContainsString('Accès interdit &lt;script&gt;', $html);
        self::assertStringContainsString('/helpdesk/', $html);
    }
    public function testSharedDesignAssetsAndSkipLinkExistInTwigAndLegacyPhp(): void
    {
        $twig = $this->twig();
        $twig->addGlobal('csp_nonce', 'design-nonce');
        $html = $twig->render('errors/feedback.twig', ['status' => 403, 'message' => 'Accès interdit.', 'reference' => '']);
        self::assertStringContainsString('href="/helpdesk/css/helpdesk.css"', $html);
        self::assertStringContainsString('href="#main-content"', $html);
        self::assertStringContainsString('nonce="design-nonce" src="/helpdesk/js/ui.js"', $html);
        $base_url = '/helpdesk/';
        $csp_nonce = 'design-nonce';
        $csrf_token = 'csrf-test';
        $translator = new \App\Utils\Translator();
        $translate = [$translator, 'text'];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/auth/login.php';
        $html = (string) ob_get_clean();
        self::assertStringContainsString('name="viewport"', $html);
        self::assertStringContainsString('href="/helpdesk/css/helpdesk.css"', $html);
        self::assertStringContainsString('nonce="design-nonce" src="/helpdesk/js/ui.js"', $html);
        self::assertStringContainsString('name="csrf_token"', $html);
    }

    public function testScriptNonceMatchesBothViewEngines(): void
    {
        $twig = $this->twig();
        $twig->addGlobal('csp_nonce', 'request-nonce');
        $html = $twig->render('errors/feedback.twig', ['status' => 403, 'message' => 'Accès interdit.', 'reference' => '']);
        self::assertStringContainsString('<script nonce="request-nonce" src="/helpdesk/js/feedback.js" defer>', $html);
        self::assertStringContainsString('<script nonce="request-nonce" src="/helpdesk/js/search.js" defer>', $html);
        $csp_nonce = 'request-nonce';
        $feedback_script_url = '/helpdesk/js/feedback.js';
        $search_script_url = '/helpdesk/js/search.js';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/layouts/footer.php';
        $html = (string) ob_get_clean();
        self::assertStringContainsString('<script nonce="request-nonce" src="/helpdesk/js/feedback.js" defer>', $html);
        self::assertStringContainsString('<script nonce="request-nonce" src="/helpdesk/js/search.js" defer>', $html);
    }
}
