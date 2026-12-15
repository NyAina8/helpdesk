<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Csrf;
use App\Utils\Reponse;
use flight\Engine;
use flight\net\Request;

class CsrfMiddleware
{
    public function __construct(
        private Engine $app,
        private Csrf $csrf
    ) {}

    /** @param array<string,mixed> $params */
    public function before(array $params): void
    {
        $requete = $this->app->request();
        if (Reponse::estApi($requete->url)) {
            if (in_array($requete->method, ['POST', 'PUT', 'DELETE'], true)
                && !$this->csrf->verifier(Request::getHeader('X-CSRF-Token'))) {
                $this->app->halt(403, 'Requête non autorisée.');
            }
            return;
        }

        if ($requete->method === 'POST') {
            $token = $requete->data['csrf_token'] ?? '';

            if (!is_string($token) ||
                !$this->csrf->verifier($token)) {
                $this->app->halt(403, 'Requête non autorisée.');
            }
        }
    }
}
