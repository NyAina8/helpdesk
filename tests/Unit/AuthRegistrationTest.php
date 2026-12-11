<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use App\Model\DemandeReinitialisation;
use App\Model\Jeton;
use App\Model\JournalActionsSensibles;
use App\Model\TentativeConnexion;
use App\Model\Utilisateur;
use App\Utils\Mailer;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

class AuthRegistrationTest extends TestCase
{
    public function testMissingCreatedUserStopsBeforeSendingVerification(): void
    {
        $saved = $_POST;
        try {
            $_POST = ['nom' => 'Test', 'prenom' => 'User', 'email' => 'test@example.test',
                'mot_de_passe' => 'test-password', 'confirmation' => 'test-password'];
            $app = new Engine();
            $request = new \flight\net\Request(['base' => '/', 'url' => '/register', 'type' => 'text/html', 'method' => 'POST', 'query' => new \flight\util\Collection(), 'data' => new \flight\util\Collection($_POST)]);
            $app->map('request', static fn () => $request);
            $status = 0;
            $app->map('halt', function (int $code) use (&$status): void { $status = $code; });
            $users = $this->createMock(Utilisateur::class);
            $users->method('findByEmail')->willReturn(null);
            $users->expects(self::once())->method('create');
            $tokens = $this->createMock(Jeton::class);
            $tokens->expects(self::never())->method('creer');
            $controller = new AuthController($app, $users, $this->createMock(Session::class),
                $this->createMock(TentativeConnexion::class), $tokens, $this->createMock(Mailer::class),
                new \App\Utils\Feedback($this->createMock(Session::class)), new \App\Utils\Config([]),
                $this->createMock(DemandeReinitialisation::class), $this->createMock(JournalActionsSensibles::class));
            $controller->register();
            self::assertSame(500, $status);
        } finally {
            $_POST = $saved;
        }
    }
    public function testVerificationEmailUsesConfiguredApplicationUrl(): void
    {
        $app = new Engine();
        $request = new \flight\net\Request(['base' => '/', 'url' => '/register', 'type' => 'text/html', 'method' => 'POST', 'query' => new \flight\util\Collection(),
            'data' => new \flight\util\Collection(['nom' => 'Test', 'prenom' => 'User', 'email' => 'test@example.test', 'mot_de_passe' => 'test-password', 'confirmation' => 'test-password'])]);
        $app->map('request', static fn () => $request);
        $app->map('render', static function (): void {});
        $users = $this->createMock(Utilisateur::class);
        $users->method('findByEmail')->willReturnOnConsecutiveCalls(null, ['id_utilisateur' => 2, 'email' => 'test@example.test']);
        $tokens = $this->createMock(Jeton::class);
        $tokens->method('creer')->with(2, 'verification')->willReturn('verification-token');
        $mailer = $this->createMock(Mailer::class);
        $mailer->expects(self::once())->method('envoyer')->with('test@example.test', 'Vérification de votre adresse e-mail', "Cliquez sur ce lien :\nhttp://127.0.0.1:18080/verify-email?token=verification-token");
        $session = $this->createMock(Session::class);
        (new AuthController($app, $users, $session, $this->createMock(TentativeConnexion::class), $tokens, $mailer,
            new \App\Utils\Feedback($session), new \App\Utils\Config(['app' => ['url' => 'http://127.0.0.1:18080/']]),
            $this->createMock(DemandeReinitialisation::class), $this->createMock(JournalActionsSensibles::class)))->register();
    }
}
