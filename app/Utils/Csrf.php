<?php

declare(strict_types=1);

namespace App\Utils;

use flight\Session;

class Csrf
{
    public function __construct(private Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get('csrf_token');

        if (!$token) {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf_token', $token);
        }

        return $token;
    }

    public function verifier(string $token): bool
    {
        $original = $this->session->get('csrf_token');

        return is_string($original)
            && hash_equals($original, $token);
    }
}