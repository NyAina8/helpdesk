<?php

declare(strict_types=1);

namespace App\Model;

use App\Utils\TransactionSqlite;
use flight\database\SimplePdo;

class DemandeReinitialisation
{
    private const LIMITE = 3;
    private const DUREE_FENETRE = 900;

    public function __construct(private SimplePdo $db, private TransactionSqlite $transaction) {}

    public function autoriser(string $email, ?int $maintenant = null): bool
    {
        $empreinte = hash('sha256', $email);
        $maintenant ??= time();

        return $this->transaction->executer(function () use ($empreinte, $maintenant): bool {
            $this->db->prepare('DELETE FROM demande_reinitialisation WHERE date_demande <= ?')
                ->execute([$maintenant - self::DUREE_FENETRE]);

            $stmt = $this->db->prepare('SELECT COUNT(*) FROM demande_reinitialisation WHERE empreinte_email = ?');
            $stmt->execute([$empreinte]);
            if ((int) $stmt->fetchColumn() >= self::LIMITE) {
                return false;
            }

            $this->db->prepare('INSERT INTO demande_reinitialisation (empreinte_email, date_demande) VALUES (?, ?)')
                ->execute([$empreinte, $maintenant]);
            return true;
        });
    }
}
