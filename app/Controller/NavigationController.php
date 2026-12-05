<?php

declare(strict_types=1);

namespace App\Controller;

use flight\Engine;
use flight\Session;
use App\Model\Role;

class NavigationController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Role $role
    ) {}

    public function tickets(): void
    {
        $user = $this->session->get('utilisateur');

        $this->app->render('tickets/index.php', [
            'user' => $user,
            'estAdmin' => $this->role->estAdmin((int) $user['id']),
            'titre' => 'Tickets',
            'filAriane' => [
                ['nom' => 'Accueil', 'url' => '/'],
                ['nom' => 'Tickets']
            ]
        ]);
    }
}