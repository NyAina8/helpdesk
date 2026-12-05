<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;

class TentativeConnexion
{
    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    public function estBloquee(string $email): bool
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM tentative_connexion
             WHERE email = :email
             AND date_tentative > :limite"
        );

        $stmt->execute([
            'email' => $email,
            'limite' => time() - 900
        ]);

        return (int) $stmt->fetchColumn() >= 5;
    }

    public function enregistrer(string $email): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO tentative_connexion
             (email, date_tentative)
             VALUES (:email, :date)"
        );

        $stmt->execute([
            'email' => $email,
            'date' => time()
        ]);
    }

    public function nettoyer(): void
    {
        $stmt = $this->db->prepare(
            "DELETE FROM tentative_connexion
             WHERE date_tentative <= :limite"
        );

        $stmt->execute([
            'limite' => time() - 900
        ]);
    }

    public function reinitialiser(string $email): void
    {
        $stmt = $this->db->prepare(
            "DELETE FROM tentative_connexion
             WHERE email = :email"
        );

        $stmt->execute(['email' => $email]);
    }
}