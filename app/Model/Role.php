<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;

class Role
{
    public const ROLES = ['EMPLOYE', 'GESTIONNAIRE', 'ADMIN'];

    public function __construct(private SimplePdo $db) {}

    public function nom(int $idUtilisateur): ?string
    {
        $stmt = $this->db->prepare('SELECT r.libelle FROM utilisateur u JOIN role r USING (id_role) WHERE u.id_utilisateur = ?');
        $stmt->execute([$idUtilisateur]);
        $role = $stmt->fetchColumn();
        return is_string($role) ? $role : null;
    }

    public function estAdmin(int $idUtilisateur): bool
    {
        return $this->nom($idUtilisateur) === 'ADMIN';
    }

    public function estGestionnaire(int $idUtilisateur): bool
    {
        return $this->nom($idUtilisateur) === 'GESTIONNAIRE';
    }

    public function peutTraiterTickets(int $idUtilisateur): bool
    {
        return $this->estAdmin($idUtilisateur) || $this->estGestionnaire($idUtilisateur);
    }

    public static function permetCommande(?string $role, string $action, bool $proprietaire = false, string $statut = ''): bool
    {
        if (!in_array($role, self::ROLES, true)) {
            return false;
        }
        if ($role !== 'EMPLOYE') {
            return in_array($action, ['consulter', 'creer', 'modifier', 'confirmer', 'annuler', 'terminer', 'archiver', 'restaurer', 'archives'], true);
        }
        return $action === 'creer' || ($proprietaire && ($action === 'consulter'
            || (in_array($action, ['modifier', 'confirmer', 'annuler'], true) && $statut === 'brouillon')));
    }

    public static function permetCommerce(?string $role, string $entite, string $action): bool
    {
        if (!in_array($role, self::ROLES, true)) {
            return false;
        }
        return match ($action) {
            'consulter' => true,
            'creer', 'modifier' => $entite === 'client' || $role !== 'EMPLOYE',
            'archiver', 'restaurer', 'archives' => $role !== 'EMPLOYE',
            default => false,
        };
    }
}
