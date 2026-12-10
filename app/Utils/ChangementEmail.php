<?php

declare(strict_types=1);

namespace App\Utils;

use DomainException;
use flight\database\SimplePdo;
use PHPMailer\PHPMailer\Exception as MailException;

class ChangementEmail
{
    public function __construct(
        private SimplePdo $db,
        private TransactionSqlite $transaction,
        private Mailer $mailer,
        private Config $config
    ) {}

    public function demander(int $id, string $email, string $motDePasse): void
    {
        $email = strtolower(trim($email));
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('Adresse e-mail invalide.', 422);
        }
        $compte = $this->compte($id);
        if (!password_verify($motDePasse, (string) $compte['mot_de_passe'])) {
            throw new DomainException('Ancien mot de passe incorrect.', 422);
        }
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $this->transaction->executer(function () use ($id, $email, $compte, $hash): void {
            if ($this->compte($id) !== $compte) {
                throw new DomainException('Le compte a changé. Réessayez.', 409);
            }
            $this->verifierAdresseDisponible($email);
            $stmt = $this->db->prepare('INSERT INTO changement_email
                (id_utilisateur, nouvel_email, token, date_expiration, empreinte_mot_de_passe) VALUES (?, ?, ?, ?, ?)
                ON CONFLICT(id_utilisateur) DO UPDATE SET nouvel_email = excluded.nouvel_email,
                    token = excluded.token, date_expiration = excluded.date_expiration,
                    empreinte_mot_de_passe = excluded.empreinte_mot_de_passe');
            $stmt->execute([$id, $email, $hash, time() + 1800, hash('sha256', (string) $compte['mot_de_passe'])]);
        });

        $url = rtrim((string) $this->config->get('app.url', 'http://localhost:8000'), '/');
        $lien = $url . '/profil/confirmer-email?token=' . $token;
        try {
            $this->mailer->envoyer($email, 'Confirmez votre nouvelle adresse e-mail',
                "Ouvrez ce lien depuis une session de votre compte HelpDesk pour confirmer la nouvelle adresse.\n" . $lien);
        } catch (MailException $error) {
            $this->transaction->executer(fn () => $this->supprimer($id, $hash));
            throw new DomainException('Impossible d’envoyer le lien de confirmation. Réessayez.', 503, $error);
        }
    }

    public function adresseAConfirmer(int $id, string $token): string
    {
        $stmt = $this->db->prepare('SELECT c.nouvel_email, c.empreinte_mot_de_passe, u.mot_de_passe
            FROM changement_email c JOIN utilisateur u USING (id_utilisateur)
            WHERE c.id_utilisateur = ? AND c.token = ? AND c.date_expiration > ?');
        $stmt->execute([$id, hash('sha256', $token), time()]);
        $ligne = $stmt->fetch();
        if (!$ligne || !hash_equals((string) $ligne['empreinte_mot_de_passe'], hash('sha256', (string) $ligne['mot_de_passe']))) {
            throw new DomainException('Lien invalide ou expiré.', 422);
        }
        return (string) $ligne['nouvel_email'];
    }

    public function confirmer(int $id, string $token): string
    {
        return $this->transaction->executer(function () use ($id, $token): string {
            $email = $this->adresseAConfirmer($id, $token);
            $this->verifierAdresseDisponible($email);
            $this->db->prepare('UPDATE utilisateur SET email = ?, email_verifie = 1 WHERE id_utilisateur = ?')->execute([$email, $id]);
            $this->supprimer($id, hash('sha256', $token));
            $this->db->prepare('DELETE FROM reinitialisation_mot_de_passe WHERE id_utilisateur = ?')->execute([$id]);
            $this->db->prepare('DELETE FROM verification_email WHERE id_utilisateur = ?')->execute([$id]);
            return $email;
        });
    }

    /** @return array<string,mixed> */
    private function compte(int $id): array
    {
        $stmt = $this->db->prepare('SELECT email, mot_de_passe FROM utilisateur WHERE id_utilisateur = ?');
        $stmt->execute([$id]);
        $compte = $stmt->fetch();
        if (!$compte) {
            throw new DomainException('Compte introuvable.', 401);
        }
        return $compte;
    }

    private function verifierAdresseDisponible(string $email): void
    {
        $stmt = $this->db->prepare('SELECT 1 FROM utilisateur WHERE email = ? COLLATE NOCASE');
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() !== false) {
            throw new DomainException('Cette adresse e-mail est déjà utilisée.', 409);
        }
    }

    private function supprimer(int $id, string $hash): void
    {
        $this->db->prepare('DELETE FROM changement_email WHERE id_utilisateur = ? AND token = ?')->execute([$id, $hash]);
    }
}
