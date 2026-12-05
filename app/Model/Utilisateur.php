<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;

class Utilisateur
{
    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    public function findByEmail(string $email): ?array
    {
        $sql = "SELECT *
                FROM utilisateur
                WHERE email = :email";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'email' => $email
        ]);

        $utilisateur = $stmt->fetch();

        return $utilisateur === false ? null : $utilisateur;
    }
}