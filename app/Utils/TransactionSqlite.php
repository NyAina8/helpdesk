<?php

declare(strict_types=1);

namespace App\Utils;

use DomainException;
use flight\database\SimplePdo;
use PDOException;
use Throwable;

final class TransactionSqlite
{
    public function __construct(private SimplePdo $db) {}

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function executer(callable $operation): mixed
    {
        $this->db->exec('PRAGMA busy_timeout = 1000');
        for ($tentative = 1; ; $tentative++) {
            $ouverte = false;
            try {
                $this->db->exec('BEGIN IMMEDIATE');
                $ouverte = true;
                $resultat = $operation();
                $this->db->exec('COMMIT');
                return $resultat;
            } catch (Throwable $erreur) {
                if ($ouverte) {
                    try {
                        $this->db->exec('ROLLBACK');
                    } catch (Throwable $annulation) {
                        error_log('Rollback SQLite : ' . $annulation->getMessage());
                    }
                }
                if (!$erreur instanceof PDOException || !in_array(((int) ($erreur->errorInfo[1] ?? 0)) & 255, [5, 6], true)) {
                    throw $erreur;
                }
                if ($tentative === 3) {
                    throw new DomainException('La base de données est momentanément occupée. Veuillez réessayer.', 503, $erreur);
                }
                usleep(100000 * $tentative);
            }
        }
    }
}
