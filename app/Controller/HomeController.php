<?php

declare(strict_types=1);

namespace App\Controller;

use flight\Engine;
use flight\Session;

class HomeController
{
    private Engine $app;
    private Session $session;

    public function __construct(Engine $app, Session $session)
    {
        $this->app = $app;
        $this->session = $session;
    }

    public function index(): void
    {
        $user = $this->session->get('utilisateur');

        if (!$user) {
            $this->app->redirect('/login');
            return;
        }

        $this->app->render('welcome.php', [
            'user' => $user
        ]);
    }
}