<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use App\Model\Jeton;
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
            $status = 0;
            $app->map('halt', function (int $code) use (&$status): void { $status = $code; });
            $users = $this->createMock(Utilisateur::class);
            $users->method('findByEmail')->willReturn(null);
            $users->expects(self::once())->method('create');
            $tokens = $this->createMock(Jeton::class);
            $tokens->expects(self::never())->method('creer');
            $controller = new AuthController($app, $users, $this->createMock(Session::class),
                $this->createMock(TentativeConnexion::class), $tokens, $this->createMock(Mailer::class),
                new \App\Utils\Feedback($this->createMock(Session::class)));
            $controller->register();
            self::assertSame(500, $status);
        } finally {
            $_POST = $saved;
        }
    }
}
