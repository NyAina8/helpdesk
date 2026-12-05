<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;

class Role
{
    public function __construct(
        private SimplePdo $db
    ) {}

    public function estAdmin(int $idUtilisateur): bool
    {
        $sql = "SELECT r.libelle
                FROM utilisateur u
                JOIN role r ON r.id_role = u.id_role
                WHERE u.id_utilisateur = :id";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'id' => $idUtilisateur
        ]);

        return $stmt->fetchColumn() === 'ADMIN';
    }
}