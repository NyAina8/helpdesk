<?php

declare(strict_types=1);

namespace App\Controller;

use flight\Engine;
use flight\Session;
use App\Model\Role;

class HomeController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Role $role
    ) {}

    public function index(): void
    {
        $user = $this->session->get('utilisateur');

        if (!$user) {
            $this->app->redirect('/login');
            return;
        }

        $this->app->render('welcome.php', [
            'user' => $user,
            'estAdmin' => $this->role->estAdmin((int) $user['id']),
            'titre' => 'Accueil - HelpDesk',
            'filAriane' => [
                ['nom' => 'Accueil']
            ]
        ]);
    }
}