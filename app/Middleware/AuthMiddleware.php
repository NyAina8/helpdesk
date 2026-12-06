<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\Session;

class AuthMiddleware
{
    public function __construct(
        private Engine $app,
        private Session $session
    ) {}

    /** @param array<string,mixed> $params */
    public function before(array $params): void
    {
        if (!$this->session->get('utilisateur')) {
            $this->app->redirect('/login');
            exit;
        }
    }
}