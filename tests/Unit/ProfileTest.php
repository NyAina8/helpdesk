<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Command\MigrateCommand;
use App\Controller\ProfileController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Utils\ChangementEmail;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\DatabaseFactory;
use App\Utils\Mailer;
use App\Utils\Profile;
use App\Utils\TransactionSqlite;
use App\Model\Jeton;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class ProfileTest extends TestCase
{
    private SimplePdo $db;
    private Profile $profiles;
    private Engine $app;
    /** @var array<string,mixed> */
    private array $sessionData;
    private int $status = 200;
    private string $redirect = '';
    private int $regenerations = 0;
    private ChangementEmail $changementEmail;
    private string $token = '';

    protected function setUp(): void
    {
        $this->db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => ':memory:']]));
        foreach (MigrateCommand::listMigrationFiles(dirname(__DIR__, 2) . '/migrations', 'sqlite') as $file) {
            $sql = file_get_contents($file);
            self::assertIsString($sql);
            $this->db->exec($sql);
        }
        $stmt = $this->db->prepare("INSERT INTO utilisateur (id_utilisateur, nom, prenom, email, mot_de_passe, email_verifie, id_role)
            VALUES (?, ?, ?, ?, ?, 1, 2)");
        $stmt->execute([2, 'Employee', 'Test', 'user@example.test', password_hash('old-password', PASSWORD_DEFAULT)]);
        $stmt->execute([3, 'Other', 'Test', 'other@example.test', password_hash('other-password', PASSWORD_DEFAULT)]);
        $this->profiles = new Profile($this->db);
        $mailer = $this->createMock(Mailer::class);
        $mailer->method('envoyer')->willReturnCallback(function (string $recipient, string $subject, string $message): void {
            self::assertStringContainsString('/profil/confirmer-email?token=', $message);
            self::assertMatchesRegularExpression('/[a-f0-9]{64}$/', $message);
            $this->token = substr($message, -64);
        });
        $this->changementEmail = new ChangementEmail(
            $this->db, new TransactionSqlite($this->db), $mailer, new Config([])
        );
        $this->app = new Engine();
        $this->sessionData = ['utilisateur' => ['id' => 2, 'nom' => 'Employee', 'prenom' => 'Test', 'id_role' => 2, 'email' => 'user@example.test']];
    }

    /** @param array<string,mixed> $data */
    private function controller(array $data = []): ProfileController
    {
        $request = new Request(['base' => '/', 'url' => '', 'type' => 'text/html', 'method' => 'POST',
            'query' => new Collection(), 'data' => new Collection($data)]);
        $this->app->map('request', fn () => $request);
        $this->app->map('halt', function (int $code): void { $this->status = $code; });
        $this->app->map('redirect', function (string $url, int $status = 302): void {
            $this->redirect = $url;
            $this->status = $status;
        });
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
        $session->method('regenerate')->willReturnCallback(function () use ($session): Session {
            $this->regenerations++;
            return $session;
        });
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/app/views'), ['strict_variables' => true]);
        $translator = new \App\Utils\Translator($this->profiles, $session);
        $twig->addExtension($translator);
        $twig->addGlobal('translator', $translator);
        $twig->addGlobal('base_url', '/helpdesk/');
        $csrf = $this->createMock(Csrf::class);
        $csrf->method('token')->willReturn('valid');
        $csrf->method('verifier')->willReturnCallback(fn (string $token): bool => $token === 'valid');
        return new ProfileController($this->app, $session, $this->profiles, $twig, $csrf, new Config(['app' => ['base_url' => '/helpdesk/']]), $this->changementEmail);
    }

    public function testDefaultsAndProfileContainNoPassword(): void
    {
        $profile = $this->profiles->get(2);
        self::assertSame('fr', $profile['langue']);
        self::assertSame(1, (int) $profile['notifications']);
        self::assertArrayNotHasKey('mot_de_passe', $profile);
        $this->controller()->index();
        $html = $this->app->response()->getBody();
        self::assertStringContainsString('Profil et paramètres', $html);
        self::assertStringContainsString('Ancien mot de passe', $html);
        self::assertStringNotContainsString('<style', $html);
        self::assertStringNotContainsString('name="email"', $html);
        self::assertStringContainsString('name="nouvel_email"', $html);
        self::assertStringNotContainsString('name="id_role"', $html);
    }

    public function testSavePersistsPreferencesAndIgnoresForgedIdentityEmailAndRole(): void
    {
        $this->controller(['csrf_token' => 'valid', 'action' => 'profile', 'nom' => '<script>', 'prenom' => 'New',
            'langue' => 'en', 'id_utilisateur' => '3', 'id_role' => '1', 'email' => 'forged@example.test'])->save();
        self::assertSame(303, $this->status);
        self::assertSame('/helpdesk/profil', $this->redirect);
        $this->sessionData = ['utilisateur' => ['id' => 2]]; // New login, without session preferences.
        $fresh = (new Profile($this->db))->get(2);
        self::assertSame('en', $fresh['langue']);
        self::assertSame(0, (int) $fresh['notifications']);
        self::assertSame('EMPLOYE', $fresh['role']);
        self::assertSame('user@example.test', $fresh['email']);
        self::assertSame('Other', $this->profiles->get(3)['nom']);
        $this->controller()->index();
        $html = $this->app->response()->getBody();
        self::assertStringContainsString('<html lang="en">', $html);
        self::assertStringContainsString('Profile and settings', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testIncorrectOldPasswordDoesNotChangeHashOrConsumeResetToken(): void
    {
        $tokens = new Jeton($this->db);
        $token = $tokens->creer(2, 'reset');
        $before = $this->db->fetchField('SELECT mot_de_passe FROM utilisateur WHERE id_utilisateur = 2');
        $this->controller(['csrf_token' => 'valid', 'action' => 'password', 'ancien' => 'wrong',
            'nouveau' => 'new-password', 'confirmation' => 'new-password'])->save();
        self::assertSame(422, $this->app->response()->status());
        self::assertSame($before, $this->db->fetchField('SELECT mot_de_passe FROM utilisateur WHERE id_utilisateur = 2'));
        self::assertNotNull($tokens->trouver($token, 'reset'));
        self::assertSame(0, $this->regenerations);
        self::assertStringNotContainsString('value="wrong"', $this->app->response()->getBody());
    }

    public function testCorrectPasswordChangeRevokesResetAndRegeneratesSession(): void
    {
        $tokens = new Jeton($this->db);
        $token = $tokens->creer(2, 'reset');
        $this->sessionData['csrf_token'] = 'valid';
        $this->controller(['csrf_token' => 'valid', 'action' => 'password', 'ancien' => 'old-password',
            'nouveau' => 'new-password', 'confirmation' => 'new-password'])->save();
        self::assertSame(303, $this->status);
        $hash = (string) $this->db->fetchField('SELECT mot_de_passe FROM utilisateur WHERE id_utilisateur = 2');
        self::assertTrue(password_verify('new-password', $hash));
        self::assertFalse(password_verify('old-password', $hash));
        self::assertNull($tokens->trouver($token, 'reset'));
        self::assertSame(1, $this->regenerations);
        self::assertArrayNotHasKey('csrf_token', $this->sessionData);
    }

    public function testInvalidCsrfAndGuestCannotSave(): void
    {
        $this->controller(['csrf_token' => 'wrong', 'action' => 'profile', 'nom' => 'Changed'])->save();
        self::assertSame(403, $this->status);
        self::assertSame('Employee', $this->profiles->get(2)['nom']);
        $this->sessionData = [];
        $this->controller()->index();
        self::assertSame('/helpdesk/login', $this->redirect);
        $this->controller(['csrf_token' => 'valid', 'action' => 'password'])->save();
        self::assertSame('/helpdesk/login', $this->redirect);
    }

    public function testInvalidProfileDoesNotPartiallySave(): void
    {
        $this->controller(['csrf_token' => 'valid', 'action' => 'profile', 'nom' => 'Changed', 'prenom' => 'Valid', 'langue' => 'xx'])->save();
        self::assertSame(422, $this->app->response()->status());
        self::assertSame('Employee', $this->profiles->get(2)['nom']);
        self::assertSame('fr', $this->profiles->get(2)['langue']);
        $html = $this->app->response()->getBody();
        self::assertStringContainsString('value="Changed"', $html);
        self::assertStringContainsString('value="Valid"', $html);
        self::assertStringContainsString('id="error-langue"', $html);
        self::assertStringContainsString('Annuler', $html);
    }

    public function testPasswordConfirmationMustMatch(): void
    {
        $this->expectException(\DomainException::class);
        $this->profiles->changePassword(2, 'old-password', 'new-password', 'different-password');
    }

    public function testRoutesKeepAuthenticationAndCsrf(): void
    {
        $app = $this->app;
        $router = $app->router();
        $session = $this->createMock(Session::class);
        require dirname(__DIR__, 2) . '/app/config/routes.php';
        $routes = array_filter($router->getRoutes(), static fn (\flight\net\Route $route): bool => is_array($route->callback) && $route->callback[0] === ProfileController::class);
        self::assertCount(4, $routes);
        foreach ($routes as $route) {
            self::assertContains(AuthMiddleware::class, $route->middleware);
            self::assertContains(CsrfMiddleware::class, $route->middleware);
        }
    }

    public function testEmailConfirmationRechecksUniquenessAndRevokesOldRecoveryLinks(): void
    {
        $reset = (new Jeton($this->db))->creer(2, 'reset');
        $this->changementEmail->demander(2, ' New@Example.test ', 'old-password');
        self::assertSame('user@example.test', $this->profiles->get(2)['email']);
        $this->refuseEmail(422, fn () => $this->changementEmail->confirmer(3, $this->token));
        self::assertSame(hash('sha256', $this->token), $this->db->fetchField('SELECT token FROM changement_email'));
        $this->db->exec("UPDATE utilisateur SET email='new@example.test' WHERE id_utilisateur=3");
        $this->refuseEmail(409, fn () => $this->changementEmail->confirmer(2, $this->token));
        self::assertSame('user@example.test', $this->profiles->get(2)['email']);
        $this->db->exec("UPDATE utilisateur SET email='other@example.test' WHERE id_utilisateur=3");
        self::assertSame('new@example.test', $this->changementEmail->confirmer(2, $this->token));
        self::assertSame('EMPLOYE', $this->profiles->get(2)['role']);
        self::assertNull((new Jeton($this->db))->trouver($reset, 'reset'));
        $this->refuseEmail(422, fn () => $this->changementEmail->confirmer(2, $this->token));
    }

    public function testEmailTokensAreReplacedExpiredAndInvalidatedByPasswordChange(): void
    {
        $this->changementEmail->demander(2, 'first@example.test', 'old-password');
        $first = $this->token;
        $this->changementEmail->demander(2, 'second@example.test', 'old-password');
        $this->refuseEmail(422, fn () => $this->changementEmail->confirmer(2, $first));
        $this->db->exec('UPDATE changement_email SET date_expiration=0');
        $this->refuseEmail(422, fn () => $this->changementEmail->confirmer(2, $this->token));
        $this->changementEmail->demander(2, 'third@example.test', 'old-password');
        $this->profiles->changePassword(2, 'old-password', 'new-password', 'new-password');
        $this->refuseEmail(422, fn () => $this->changementEmail->confirmer(2, $this->token));
        self::assertSame('user@example.test', $this->profiles->get(2)['email']);
    }

    public function testFailedMailLeavesCurrentAddressAndClearsUnsentToken(): void
    {
        $mailer = $this->createMock(Mailer::class);
        $mailer->method('envoyer')->willThrowException(new \PHPMailer\PHPMailer\Exception('Test SMTP'));
        $service = new ChangementEmail($this->db, new TransactionSqlite($this->db), $mailer, new Config([]));
        $this->refuseEmail(503, fn () => $service->demander(2, 'new@example.test', 'old-password'));
        self::assertSame('user@example.test', $this->profiles->get(2)['email']);
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM changement_email'));
    }

    private function refuseEmail(int $code, callable $operation): void
    {
        try {
            $operation();
            self::fail('Le changement d’adresse devait être refusé.');
        } catch (\DomainException $error) {
            self::assertSame($code, $error->getCode());
        }
    }
}
