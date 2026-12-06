<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Csrf;
use flight\Engine;

class CsrfMiddleware
{
    public function __construct(
        private Engine $app,
        private Csrf $csrf
    ) {}

    /** @param array<string,mixed> $params */
    public function before(array $params): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $token = $_POST['csrf_token'] ?? '';

            if (!is_string($token) ||
                !$this->csrf->verifier($token)) {
                $this->app->halt(403, 'Requête non autorisée.');
            }
        }
    }
}