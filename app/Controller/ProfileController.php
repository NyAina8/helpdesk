<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\Profile;
use flight\Engine;
use flight\Session;
use Twig\Environment;

class ProfileController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Profile $profiles,
        private Environment $twig,
        private Csrf $csrf,
        private Config $config
    ) {}

    private function userId(): ?int
    {
        $user = $this->session->get('utilisateur');
        if (!is_array($user) || (int) ($user['id'] ?? 0) < 1) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return null;
        }
        return (int) $user['id'];
    }

    private function input(string $key): string
    {
        $value = $this->app->request()->data[$key];
        return is_string($value) ? $value : '';
    }

    public function index(): void
    {
        $id = $this->userId();
        if ($id === null) {
            return;
        }
        $this->render($id);
    }

    private function render(int $id, string $error = ''): void
    {
        try {
            $profile = $this->profiles->get($id);
        } catch (\DomainException $exception) {
            $this->app->halt($exception->getCode(), $exception->getMessage());
            return;
        }
        $fieldErrors = [];
        if ($error !== '' && $this->input('action') === 'profile') {
            foreach (['nom', 'prenom'] as $field) {
                $profile[$field] = $this->input($field);
                $length = strlen(trim($profile[$field]));
                if ($length < 2 || $length > 100) {
                    $fieldErrors[$field] = 'Entre 2 et 100 octets.';
                }
            }
            $profile['notifications'] = $this->input('notifications') === '1';
            if (in_array($this->input('langue'), ['fr', 'en'], true)) {
                $profile['langue'] = $this->input('langue');
            } else {
                $fieldErrors['langue'] = 'Langue invalide.';
            }
        }
        $notice = $this->session->get('profile_notice');
        $this->session->delete('profile_notice');
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->write($this->twig->render('profile.twig', [
            'profile' => $profile, 'error' => $error, 'notice' => $notice, 'field_errors' => $fieldErrors,
            'csrf_token' => $this->csrf->token(),
        ]));
    }

    public function save(): void
    {
        $id = $this->userId();
        if ($id === null) {
            return;
        }
        if (!$this->csrf->verifier($this->input('csrf_token'))) {
            $this->app->halt(403, 'Requête non autorisée.');
            return;
        }
        try {
            $action = $this->input('action');
            if ($action === 'password') {
                $this->profiles->changePassword($id, $this->input('ancien'), $this->input('nouveau'), $this->input('confirmation'));
                $this->session->regenerate(true);
                $this->session->delete('csrf_token');
                $notice = 'password';
            } elseif ($action === 'profile') {
                $this->profiles->save($id, $this->input('nom'), $this->input('prenom'), $this->input('langue'), $this->input('notifications') === '1');
                $profile = $this->profiles->get($id);
                $user = $this->session->get('utilisateur');
                $user['nom'] = $profile['nom'];
                $user['prenom'] = $profile['prenom'];
                $this->session->set('utilisateur', $user);
                $notice = 'profile';
            } else {
                throw new \DomainException('Action invalide.', 422);
            }
        } catch (\DomainException $error) {
            $this->app->response()->status($error->getCode());
            $this->render($id, $error->getMessage());
            return;
        }
        $this->session->set('profile_notice', $notice);
        $this->app->redirect($this->config->baseUrl() . 'profil', 303);
    }
}
