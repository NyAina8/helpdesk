<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\Session;
use App\Model\Role;

class AdminMiddleware
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Role $role
    ) {}

    /** @param array<string,mixed> $params */
    public function before(array $params): void
    {
        $user = $this->session->get('utilisateur');

        if (!$user ||
            !$this->role->estAdmin((int) $user['id'])) {

            $this->app->halt(403, 'Accès interdit.');
        }
    }
}