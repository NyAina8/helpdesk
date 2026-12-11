<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Feedback;

use flight\Engine;
use flight\Session;
use App\Model\DemandeReinitialisation;
use App\Model\Utilisateur;
use App\Model\TentativeConnexion;
use App\Model\Jeton;
use App\Model\JournalActionsSensibles;
use App\Utils\Mailer;

class AuthController
{
    public function __construct(
        private Engine $app,
        private Utilisateur $utilisateur,
        private Session $session,
        private TentativeConnexion $tentative,
        private Jeton $jeton,
        private Mailer $mailer,
        private Feedback $feedback,
        private \App\Utils\Config $config,
        private DemandeReinitialisation $demandesReinitialisation,
        private JournalActionsSensibles $journal
    ) {}

    private function post(string $nom): string
    {
        $valeur = $this->app->request()->data[$nom] ?? '';

        return is_string($valeur) ? $valeur : '';
    }

    /** @param array<string,mixed> $user */
    private function envoyerLien(array $user, string $type): void
    {
        $token = $this->jeton->creer(
            (int) $user['id_utilisateur'],
            $type
        );

        $origin = rtrim((string) $this->config->get('app.url', 'http://localhost:8000'), '/');
        if ($type === 'verification') {
            $sujet = 'Vérification de votre adresse e-mail';
            $lien = $origin . '/verify-email?token=' . $token;
        } else {
            $sujet = 'Réinitialisation de votre mot de passe';
            $lien = $origin . '/reset-password?token=' . $token;
        }

        try {
            $this->mailer->envoyer(
                $user['email'],
                $sujet,
                "Cliquez sur ce lien :\n" . $lien
            );
        } catch (\Exception $e) {
            error_log('Erreur envoi email : ' . $e->getMessage());
        }
    }

    public function showLogin(): void
    {
        $this->app->render('auth/login.php');
    }

    public function login(): void
    {
        $email = strtolower(trim($this->post('email')));
        $motDePasse = $this->post('mot_de_passe');

        $this->tentative->nettoyer();

        if ($this->tentative->estBloquee($email)) {
            $this->journal->connexionEchouee($email, 'limite');
            $this->app->render('auth/login.php', [
                'erreur' => 'Trop de tentatives. Réessayez plus tard.'
            ]);
            return;
        }

        $user = $this->utilisateur->findByEmail($email);

        if ($user === null ||
            !password_verify($motDePasse, $user['mot_de_passe'])) {

            $this->tentative->enregistrer($email);
            $this->journal->connexionEchouee($email, 'identifiants');

            $this->app->render('auth/login.php', [
                'erreur' => 'Identifiants incorrects.'
            ]);
            return;
        }

        $this->tentative->reinitialiser($email);

        if ((int) $user['email_verifie'] !== 1) {
            $this->journal->connexionEchouee($email, 'non_verifie');
            $this->app->render('auth/login.php', [
                'erreur' => 'Veuillez vérifier votre adresse e-mail.',
                'afficherVerification' => true
            ]);
            return;
        }

        $this->session->regenerate(true);

        $this->session->set('utilisateur', [
            'id' => $user['id_utilisateur'],
            'nom' => $user['nom'],
            'prenom' => $user['prenom'],
            'email' => $user['email'],
            'id_role' => $user['id_role']
        ]);

        $this->feedback->success('Connexion réussie.');
        $this->app->redirect('/');
    }

    public function logout(): void
    {
        $this->session->clear();
        $this->session->regenerate(true);

        $this->feedback->success('Déconnexion réussie.');
        $this->app->redirect('/login');
    }

    public function showRegister(): void
    {
        $this->app->render('auth/register.php');
    }

    public function register(): void
    {
        $nom = trim($this->post('nom'));
        $prenom = trim($this->post('prenom'));
        $email = strtolower(trim($this->post('email')));
        $motDePasse = $this->post('mot_de_passe');
        $confirmation = $this->post('confirmation');

        $erreurs = [];

        if (strlen($nom) < 2 || strlen($nom) > 100) {
            $erreurs[] = 'Nom invalide.';
        }

        if (strlen($prenom) < 2 || strlen($prenom) > 100) {
            $erreurs[] = 'Prénom invalide.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = 'Adresse e-mail invalide.';
        }

        if (strlen($motDePasse) < 8 || strlen($motDePasse) > 72
            || str_contains($motDePasse, "\0")) {
            $erreurs[] = 'Mot de passe invalide (8 à 72 octets).';
        }

        if ($motDePasse !== $confirmation) {
            $erreurs[] = 'Les mots de passe ne correspondent pas.';
        }

        if ($this->utilisateur->findByEmail($email) !== null) {
            $erreurs[] = 'Impossible de créer ce compte.';
        }

        if (empty($erreurs)) {
            try {
                $this->utilisateur->create(
                    $nom, $prenom, $email, $motDePasse
                );
            } catch (\PDOException $e) {
                $erreurs[] = 'Impossible de créer le compte.';
            }
        }

        if (!empty($erreurs)) {
            $this->app->render('auth/register.php', [
                'erreurs' => $erreurs,
                'nom' => $nom,
                'prenom' => $prenom,
                'email' => $email
            ]);
            return;
        }

        $user = $this->utilisateur->findByEmail($email);
        if ($user === null) {
            $this->app->halt(500, 'Impossible de retrouver le compte créé.');
            return;
        }

        $this->envoyerLien($user, 'verification');

        $this->app->render('auth/login.php', [
            'succes' => 'Compte créé. Consultez votre boîte e-mail.'
        ]);
    }

    public function showVerification(): void
    {
        $token = $this->app->request()->query['token'] ?? '';

        if (!is_string($token) || $token === '') {
            $this->app->render('auth/email.php', [
                'verification' => true
            ]);
            return;
        }

        if ($this->jeton->trouver($token, 'verification') === null) {
            $this->app->render('auth/login.php', [
                'erreur' => 'Lien invalide ou expiré.'
            ]);
            return;
        }

        $this->app->render('auth/verify.php', [
            'token' => $token
        ]);
    }

    public function verifyEmail(): void
    {
        $token = $this->post('token');

        if ($this->jeton->utiliser($token, 'verification')) {
            $this->app->render('auth/login.php', [
                'succes' => 'Adresse e-mail vérifiée.'
            ]);
            return;
        }

        $this->app->render('auth/login.php', [
            'erreur' => 'Lien invalide ou expiré.'
        ]);
    }

    public function resendVerification(): void
    {
        $email = strtolower(trim($this->post('email')));
        $user = $this->utilisateur->findByEmail($email);

        if ($user !== null && (int) $user['email_verifie'] === 0) {
            $this->envoyerLien($user, 'verification');
        }

        $this->app->render('auth/email.php', [
            'verification' => true,
            'message' => 'Si le compte est concerné, un lien sera envoyé.'
        ]);
    }

    public function showForgotPassword(): void
    {
        $this->app->render('auth/email.php', [
            'verification' => false
        ]);
    }

    public function forgotPassword(): void
    {
        $email = strtolower(trim($this->post('email')));
        if (strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && $this->demandesReinitialisation->autoriser($email)) {
            $user = $this->utilisateur->findByEmail($email);
            if ($user !== null) {
                $this->envoyerLien($user, 'reset');
            }
        }

        $this->app->render('auth/email.php', [
            'verification' => false,
            'message' => 'Si le compte existe, un lien sera envoyé.'
        ]);
    }

    public function showResetPassword(): void
    {
        $token = $this->app->request()->query['token'] ?? '';

        if (!is_string($token) ||
            $this->jeton->trouver($token, 'reset') === null) {

            $this->app->render('auth/login.php', [
                'erreur' => 'Lien invalide ou expiré.'
            ]);
            return;
        }

        $this->app->render('auth/reset.php', [
            'token' => $token
        ]);
    }

    public function resetPassword(): void
    {
        $token = $this->post('token');
        $motDePasse = $this->post('mot_de_passe');
        $confirmation = $this->post('confirmation');

        if (strlen($motDePasse) < 8 ||
            strlen($motDePasse) > 72 ||
            str_contains($motDePasse, "\0") ||
            $motDePasse !== $confirmation) {

            $this->app->render('auth/reset.php', [
                'token' => $token,
                'erreur' => 'Mot de passe invalide ou confirmation incorrecte.'
            ]);
            return;
        }

        if ($this->jeton->utiliser($token, 'reset', $motDePasse)) {
            $this->session->clear();
            $this->session->regenerate(true);
            $this->feedback->success('Mot de passe réinitialisé. Vous pouvez vous connecter.');

            $this->app->redirect('/login');
            return;
        }

        $this->app->render('auth/login.php', [
            'erreur' => 'Lien invalide ou expiré.'
        ]);
    }
}
