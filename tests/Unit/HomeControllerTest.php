<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\HomeController;
use App\Model\Role;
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

        $role = $this->createMock(Role::class);
        $role->method('estAdmin')
            ->with(1)
            ->willReturn(false);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render'])
            ->getMock();

        $app->expects($this->once())
            ->method('render')
            ->with('welcome.php', [
                'user' => $user,
                'estAdmin' => false,
                'titre' => 'Accueil - HelpDesk',
                'filAriane' => [
                    ['nom' => 'Accueil']
                ]
            ]);

        $controller = new HomeController($app, $session, $role);
        $controller->index();
    }

    public function testIndexRedirectsGuest(): void
    {
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturn(null);

        $role = $this->createMock(Role::class);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect'])
            ->getMock();

        $app->expects($this->once())
            ->method('redirect')
            ->with('/login');

        $controller = new HomeController($app, $session, $role);
        $controller->index();
    }
}