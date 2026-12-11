<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\EntiteCommerciale;
use App\Model\Role;
use DomainException;
use flight\database\SimplePdo;
use PDO;
use PDOException;

final class CorbeilleCommerciale
{
    public function __construct(private SimplePdo $db, private Role $roles, private TransactionSqlite $transaction) {}

    /** @return list<array<string,mixed>> */
    public function liste(int $acteur, int $page): array
    {
        $this->autoriser($acteur);
        $stmt = $this->db->prepare("SELECT * FROM (
            SELECT 'clients' AS module, id_client AS id, nom AS libelle, date_suppression FROM client
            UNION ALL SELECT 'categories-commerciales', id_categorie_commerciale, nom, date_suppression FROM categorie_commerciale
            UNION ALL SELECT 'produits', id_produit, reference || ' · ' || nom, date_suppression FROM produit
            UNION ALL SELECT 'commandes', id_commande, reference, date_suppression FROM commande
        ) WHERE date_suppression IS NOT NULL ORDER BY date_suppression DESC, module, id DESC LIMIT 21 OFFSET ?");
        $stmt->bindValue(1, (max(1, min(100000, $page)) - 1) * 20, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string,mixed> */
    public function fiche(int $acteur, EntiteCommerciale $entite, int $id): array
    {
        $this->autoriser($acteur);
        $stmt = $this->db->prepare("SELECT * FROM {$entite->value} WHERE {$entite->identifiant()}=?");
        $stmt->execute([$id]);
        $fiche = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($fiche)) {
            throw new DomainException('Fiche introuvable.', 404);
        }
        if ($fiche['date_suppression'] === null) {
            throw new DomainException('Seules les fiches archivées peuvent être supprimées définitivement.', 409);
        }
        return $fiche;
    }

    public function purger(int $acteur, EntiteCommerciale $entite, int $id, int $version): void
    {
        try {
            $this->transaction->executer(function () use ($acteur, $entite, $id, $version): void {
                $fiche = $this->fiche($acteur, $entite, $id);
                if ((int) $fiche['version'] !== $version) {
                    throw new DomainException('La fiche a changé. Confirmez à nouveau.', 409);
                }
                // Aucun effacement en cascade : commandes, lignes, mouvements et tickets protègent leurs références.
                $this->db->prepare("DELETE FROM {$entite->value} WHERE {$entite->identifiant()}=?")->execute([$id]);
                $this->db->prepare("INSERT INTO journal_commercial(id_auteur,entite,id_entite,action,detail) VALUES (?,?,?,'purge',?)")
                    ->execute([$acteur, $entite->value, $id, (string) $fiche['nom']]);
            });
        } catch (PDOException $erreur) {
            if (((int) ($erreur->errorInfo[1] ?? 0) & 255) === 19
                && strpos($erreur->getMessage(), 'FOREIGN KEY constraint failed') !== false) {
                throw new DomainException('Suppression impossible : des données liées protègent cette fiche.', 409, $erreur);
            }
            throw $erreur;
        }
    }

    private function autoriser(int $acteur): void
    {
        if (!$this->roles->estAdmin($acteur)) {
            throw new DomainException('Action réservée aux administrateurs.', 403);
        }
    }
}
