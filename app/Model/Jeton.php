<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;

class Jeton
{
    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    private function table(string $type): string
    {
        return match ($type) {
            'verification' => 'verification_email',
            'reset' => 'reinitialisation_mot_de_passe',
            default => throw new \InvalidArgumentException(
                'Type de jeton invalide'
            )
        };
    }

    public function creer(int $id, string $type): string
    {
        $table = $this->table($type);
        $token = bin2hex(random_bytes(32));

        $duree = $type === 'verification' ? 86400 : 1800;

        $sql = "INSERT INTO $table
                    (id_utilisateur, token, date_expiration)
                VALUES (:id, :token, :expiration)
                ON CONFLICT(id_utilisateur) DO UPDATE SET
                    token = excluded.token,
                    date_expiration = excluded.date_expiration";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'id' => $id,
            'token' => hash('sha256', $token),
            'expiration' => time() + $duree
        ]);

        return $token;
    }

    /** @return array<string,mixed>|null */
    public function trouver(string $token, string $type): ?array
    {
        $table = $this->table($type);

        $stmt = $this->db->prepare(
            "SELECT * FROM $table
             WHERE token = :token
             AND date_expiration > :date"
        );

        $stmt->execute([
            'token' => hash('sha256', $token),
            'date' => time()
        ]);

        $resultat = $stmt->fetch();

        return $resultat === false ? null : $resultat;
    }

    public function utiliser(
        string $token,
        string $type,
        ?string $motDePasse = null
    ): bool {
        $table = $this->table($type);
        if ($type !== 'verification' && $motDePasse === null) {
            return false;
        }

        $this->db->beginTransaction();

        try {
            $jeton = $this->trouver($token, $type);

            if ($jeton === null) {
                $this->db->rollBack();
                return false;
            }

            $id = $jeton['id_utilisateur'];

            $stmt = $this->db->prepare(
                "DELETE FROM $table WHERE token = :token"
            );

            $stmt->execute([
                'token' => hash('sha256', $token)
            ]);

            if ($stmt->rowCount() !== 1) {
                $this->db->rollBack();
                return false;
            }

            if ($type === 'verification') {
                $stmt = $this->db->prepare(
                    "UPDATE utilisateur
                     SET email_verifie = 1
                     WHERE id_utilisateur = :id"
                );

                $stmt->execute(['id' => $id]);
            } else {
                $stmt = $this->db->prepare(
                    "UPDATE utilisateur
                     SET mot_de_passe = :mot_de_passe
                     WHERE id_utilisateur = :id"
                );

                $stmt->execute([
                    'id' => $id,
                    'mot_de_passe' => password_hash(
                        (string) $motDePasse,
                        PASSWORD_DEFAULT
                    )
                ]);
            }

            $this->db->commit();

            return true;

        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }
}