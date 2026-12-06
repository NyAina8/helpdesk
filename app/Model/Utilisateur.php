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

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        $sql = "SELECT * FROM utilisateur
                WHERE email = :email";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['email' => $email]);

        $user = $stmt->fetch();

        return $user === false ? null : $user;
    }

    public function create(
        string $nom,
        string $prenom,
        string $email,
        string $motDePasse
    ): bool {
        $sql = "INSERT INTO utilisateur (
                    nom, prenom, email, mot_de_passe, id_role
                ) VALUES (
                    :nom, :prenom, :email, :mot_de_passe,
                    (SELECT id_role FROM role WHERE libelle = 'EMPLOYE')
                )";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $email,
            'mot_de_passe' => password_hash(
                $motDePasse, PASSWORD_DEFAULT
            )
        ]);
    }
}