<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\HomeController;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

class HomeControllerTest extends TestCase
{
    public function testIndexRendersWelcome(): void
    {
        $user = [
            'id' => 1,
            'nom' => 'Rakoto',
            'prenom' => 'Jean',
            'email' => 'jean@example.com',
            'id_role' => 2
        ];

        $session = $this->createMock(Session::class);

        $session->method('get')
            ->with('utilisateur')
            ->willReturn($user);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render'])
            ->getMock();

        $app->expects($this->once())
            ->method('render')
            ->with('welcome.php', ['user' => $user]);

        $controller = new HomeController($app, $session);
        $controller->index();
    }

    public function testIndexRedirectsGuest(): void
    {
        $session = $this->createMock(Session::class);

        $session->method('get')
            ->with('utilisateur')
            ->willReturn(null);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect'])
            ->getMock();

        $app->expects($this->once())
            ->method('redirect')
            ->with('/login');

        $controller = new HomeController($app, $session);
        $controller->index();
    }
}