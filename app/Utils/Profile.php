<?php

declare(strict_types=1);

namespace App\Utils;

use DomainException;
use flight\database\SimplePdo;

class Profile
{
    public function __construct(private SimplePdo $db) {}

    /** @return array<string,mixed> */
    public function get(int $id): array
    {
        $stmt = $this->db->prepare("SELECT u.id_utilisateur, u.nom, u.prenom, u.email,
            r.libelle AS role, COALESCE(p.langue, 'fr') AS langue,
            COALESCE(p.notifications, 1) AS notifications
            FROM utilisateur u JOIN role r ON r.id_role = u.id_role
            LEFT JOIN utilisateur_preferences p ON p.id_utilisateur = u.id_utilisateur
            WHERE u.id_utilisateur = :id");
        $stmt->execute(['id' => $id]);
        $profile = $stmt->fetch();
        if ($profile === false) {
            throw new DomainException('Compte introuvable.', 401);
        }
        return $profile;
    }

    public function save(int $id, string $nom, string $prenom, string $language, bool $notifications): void
    {
        $nom = trim($nom);
        $prenom = trim($prenom);
        if (strlen($nom) < 2 || strlen($nom) > 100 || strlen($prenom) < 2 || strlen($prenom) > 100) {
            throw new DomainException('Le nom et le prénom doivent contenir entre 2 et 100 octets.', 422);
        }
        if (!in_array($language, ['fr', 'en'], true)) {
            throw new DomainException('Langue invalide.', 422);
        }
        $this->db->beginTransaction();
        try {
            $this->get($id);
            $stmt = $this->db->prepare('UPDATE utilisateur SET nom = :nom, prenom = :prenom WHERE id_utilisateur = :id');
            $stmt->execute(['nom' => $nom, 'prenom' => $prenom, 'id' => $id]);
            $stmt = $this->db->prepare('INSERT INTO utilisateur_preferences (id_utilisateur, langue, notifications)
                VALUES (:id, :langue, :notifications) ON CONFLICT(id_utilisateur) DO UPDATE SET
                langue = excluded.langue, notifications = excluded.notifications');
            $stmt->execute(['id' => $id, 'langue' => $language, 'notifications' => $notifications ? 1 : 0]);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function changePassword(int $id, string $old, string $password, string $confirmation): void
    {
        if (strlen($password) < 8 || strlen($password) > 72 || strpos($password, "\0") !== false || $password !== $confirmation) {
            throw new DomainException('Le nouveau mot de passe doit contenir 8 à 72 octets et correspondre à la confirmation.', 422);
        }
        $stmt = $this->db->prepare('SELECT mot_de_passe FROM utilisateur WHERE id_utilisateur = :id');
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();
        if (!is_string($hash) || !password_verify($old, $hash)) {
            throw new DomainException('Ancien mot de passe incorrect.', 422);
        }
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('UPDATE utilisateur SET mot_de_passe = :nouveau
                WHERE id_utilisateur = :id AND mot_de_passe = :ancien');
            $stmt->execute(['nouveau' => $newHash, 'id' => $id, 'ancien' => $hash]);
            if ($stmt->rowCount() !== 1) {
                throw new DomainException('Le compte a changé. Réessayez.', 409);
            }
            $stmt = $this->db->prepare('DELETE FROM reinitialisation_mot_de_passe WHERE id_utilisateur = :id');
            $stmt->execute(['id' => $id]);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
