<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\Role;
use DomainException;
use flight\database\SimplePdo;

final class GestionRoles
{
    public function __construct(private SimplePdo $db, private Role $roles, private TransactionSqlite $transaction) {}

    /** @return array<string, mixed> */
    public function compte(int $id): array
    {
        $stmt = $this->db->prepare('SELECT u.nom, u.prenom, u.email, u.email_verifie, r.libelle AS role FROM utilisateur u JOIN role r USING (id_role) WHERE u.id_utilisateur = ?');
        $stmt->execute([$id]);
        $compte = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($compte)) {
            throw new DomainException('Compte introuvable.', 404);
        }
        return $compte;
    }

    public function modifier(int $auteur, int $id, string $ancien, string $nouveau): bool
    {
        if (!in_array($nouveau, Role::ROLES, true)) {
            throw new DomainException('Rôle invalide.', 422);
        }

        return $this->transaction->executer(function () use ($auteur, $id, $ancien, $nouveau): bool {
            if (!$this->roles->estAdmin($auteur)) {
                throw new DomainException('Accès interdit.', 403);
            }
            $compte = $this->compte($id);
            $role = $compte['role'];
            $verifie = (int) $compte['email_verifie'] === 1;
            if ($ancien !== $role) {
                throw new DomainException('Le rôle a changé. Rechargez la page.', 409);
            }
            if ($role === $nouveau) {
                return false;
            }
            if ($nouveau === 'ADMIN' && !$verifie) {
                throw new DomainException('Ce compte doit vérifier son adresse e-mail avant de devenir administrateur.', 422);
            }
            if ($role === 'ADMIN' && $verifie) {
                $stmt = $this->db->prepare(
                    "SELECT 1 FROM utilisateur u JOIN role r USING (id_role)
                     WHERE r.libelle = 'ADMIN' AND u.email_verifie = 1 AND u.id_utilisateur <> ? LIMIT 1"
                );
                $stmt->execute([$id]);
                if ($stmt->fetchColumn() === false) {
                    throw new DomainException('Le dernier administrateur vérifié ne peut pas être rétrogradé.', 409);
                }
            }
            $stmt = $this->db->prepare('UPDATE utilisateur SET id_role = (SELECT id_role FROM role WHERE libelle = ?) WHERE id_utilisateur = ?');
            $stmt->execute([$nouveau, $id]);
            $stmt = $this->db->prepare("INSERT INTO journal_commercial (id_auteur, entite, id_entite, action, detail) VALUES (?, 'utilisateur', ?, 'role', ?)");
            $stmt->execute([$auteur, $id, $role . ' → ' . $nouveau]);
            return true;
        });
    }
}
