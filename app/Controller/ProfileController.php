<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ChangementEmail;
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
        private Config $config,
        private ChangementEmail $changementEmail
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
            } elseif ($action === 'email') {
                $this->changementEmail->demander($id, $this->input('nouvel_email'), $this->input('mot_de_passe_actuel'));
                $notice = 'email_pending';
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

    public function confirmationEmail(): void
    {
        $id = $this->userId();
        if ($id === null) {
            return;
        }
        $request = $this->app->request();
        $post = $request->method === 'POST';
        if ($post && !$this->csrf->verifier($this->input('csrf_token'))) {
            $this->app->halt(403, 'Requête non autorisée.');
            return;
        }
        $token = $post ? $this->input('token') : $request->query['token'];
        $token = is_string($token) ? $token : '';
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->header('Referrer-Policy', 'no-referrer');
        try {
            if (!$post) {
                $email = $this->changementEmail->adresseAConfirmer($id, $token);
                $this->app->response()->write($this->twig->render('confirmer_email_profil.twig', [
                    'email' => $email, 'token' => $token, 'csrf_token' => $this->csrf->token(),
                ]));
                return;
            }
            $email = $this->changementEmail->confirmer($id, $token);
        } catch (\DomainException $error) {
            $this->app->response()->status($error->getCode());
            $this->render($id, $error->getMessage());
            return;
        }
        $user = $this->session->get('utilisateur');
        $user['email'] = $email;
        $this->session->set('utilisateur', $user);
        $this->session->regenerate(true);
        $this->session->delete('csrf_token');
        $this->session->set('profile_notice', 'email_confirmed');
        $this->app->redirect($this->config->baseUrl() . 'profil', 303);
    }
}
