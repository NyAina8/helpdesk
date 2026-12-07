<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\Feedback;
use App\Utils\Notifications;
use flight\Engine;
use flight\Session;
use Twig\Environment;

class NotificationController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Notifications $notifications,
        private Csrf $csrf,
        private Feedback $feedback,
        private Environment $twig,
        private Config $config
    ) {}

    public function index(): void
    {
        $user = $this->session->get('utilisateur');
        $page = $this->app->request()->query['page'];
        $page = is_string($page) && ctype_digit($page) ? max(1, min(100000, (int) $page)) : 1;
        $rows = $this->notifications->listing((int) $user['id'], $page)->fetchAll();
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->write($this->twig->render('notifications.twig', [
            'notifications_list' => array_slice($rows, 0, 20), 'page' => $page, 'has_next' => count($rows) > 20,
            'csrf_token' => $this->csrf->token(),
        ]));
    }

    public function read(string $id): void
    {
        $user = $this->session->get('utilisateur');
        $token = $this->app->request()->data['csrf_token'];
        if (!is_string($token) || !$this->csrf->verifier($token)) {
            $this->app->halt(403, 'Requête non autorisée.');
            return;
        }
        if (!$this->notifications->markRead((int) $user['id'], (int) $id)) {
            $this->app->halt(404, 'Notification introuvable.');
            return;
        }
        $this->feedback->success('Notification marquée comme lue.');
        $page = $this->app->request()->query['page'];
        $suffix = is_string($page) && ctype_digit($page) ? '?page=' . max(1, min(100000, (int) $page)) : '';
        $this->app->redirect($this->config->baseUrl() . 'notifications' . $suffix, 303);
    }
}
