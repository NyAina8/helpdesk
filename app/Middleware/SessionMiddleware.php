<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Reponse;
use flight\Engine;
use flight\Session;

class SessionMiddleware
{
    public function __construct(
        private Engine $app,
        private Session $session
    ) {}

    /** @param array<string,mixed> $params */
    public function before(array $params): void
    {
        if (!$this->session->get('utilisateur')) {
            return;
        }

        $derniereActivite = $this->session->get('derniere_activite');

        if ($derniereActivite !== null &&
            time() - $derniereActivite >= 1800) {

            $this->session->clear();
            $this->session->regenerate(true);

            if (Reponse::estApi($this->app->request()->url)) {
                $this->app->halt(401);
                return;
            }
            $this->app->redirect('/login');
            return;
        }

        $this->session->set('derniere_activite', time());
    }
}
