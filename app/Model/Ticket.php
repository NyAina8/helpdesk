<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;
use PDO;

class Ticket
{
    public function __construct(
        private SimplePdo $db
    ) {}

    public function findById(int $id): ?array
    {
        $sql = "SELECT
                    t.id_ticket,
                    t.titre,
                    t.description,
                    t.date_creation,
                    t.id_utilisateur,
                    t.id_statut,
                    c.libelle AS categorie,
                    s.libelle AS statut,
                    p.libelle AS priorite,
                    u.nom,
                    u.prenom
                FROM ticket t
                JOIN categorie c
                    ON c.id_categorie = t.id_categorie
                JOIN statut s
                    ON s.id_statut = t.id_statut
                JOIN priorite p
                    ON p.id_priorite = t.id_priorite
                JOIN utilisateur u
                    ON u.id_utilisateur = t.id_utilisateur
                WHERE t.id_ticket = :id";

        $stmt = $this->db->prepare($sql);

        $stmt->execute(['id' => $id]);

        $ticket = $stmt->fetch();

        return $ticket === false ? null : $ticket;
    }

    private function normaliserTexteSql(string $expression): string
    {
        $majuscules = [
            'À', 'Â', 'Ä', 'Ç', 'É', 'È', 'Ê',
            'Ë', 'Î', 'Ï', 'Ô', 'Ö', 'Ù', 'Û',
            'Ü', 'Ÿ', 'Œ', 'Æ'
        ];

        $minuscules = [
            'à', 'â', 'ä', 'ç', 'é', 'è', 'ê',
            'ë', 'î', 'ï', 'ô', 'ö', 'ù', 'û',
            'ü', 'ÿ', 'œ', 'æ'
        ];

        foreach ($majuscules as $i => $lettre) {
            $expression = "REPLACE(
                $expression, '$lettre', '{$minuscules[$i]}'
            )";
        }

        return "LOWER($expression)";
    }

    private function construireFiltres(
        int $idUtilisateur,
        bool $estAdmin,
        array $filtres
    ): array {
        $conditions = [];
        $params = [];

        if (!$estAdmin) {
            $conditions[] = 't.id_utilisateur = :utilisateur';
            $params['utilisateur'] = $idUtilisateur;
        }

        if (($filtres['recherche'] ?? '') !== '') {

            $titre = $this->normaliserTexteSql('t.titre');
            $description = $this->normaliserTexteSql('t.description');

            $rechercheTitre = $this->normaliserTexteSql(':titre');
            $rechercheDescription = $this->normaliserTexteSql(':description');

            $conditions[] = "(
                INSTR($titre, $rechercheTitre) > 0
                OR INSTR($description, $rechercheDescription) > 0
            )";

            $params['titre'] = $filtres['recherche'];
            $params['description'] = $filtres['recherche'];
        }

        $colonnes = [
            'categorie' => 't.id_categorie',
            'statut' => 't.id_statut',
            'priorite' => 't.id_priorite'
        ];

        foreach ($colonnes as $filtre => $colonne) {
            if (!empty($filtres[$filtre])) {
                $conditions[] = "$colonne = :$filtre";
                $params[$filtre] = (int) $filtres[$filtre];
            }
        }

        $where = empty($conditions)
            ? ''
            : ' WHERE ' . implode(' AND ', $conditions);

        return [$where, $params];
    }

    public function compter(
        int $idUtilisateur,
        bool $estAdmin,
        array $filtres
    ): int {
        [$where, $params] = $this->construireFiltres(
            $idUtilisateur,
            $estAdmin,
            $filtres
        );

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM ticket t" . $where
        );

        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function lister(
        int $idUtilisateur,
        bool $estAdmin,
        array $filtres,
        string $tri,
        string $ordre,
        int $limite,
        int $offset
    ): array {
        [$where, $params] = $this->construireFiltres(
            $idUtilisateur,
            $estAdmin,
            $filtres
        );

        $colonnesTri = [
            'id' => 't.id_ticket',
            'titre' => 't.titre',
            'categorie' => 'c.libelle',
            'statut' => 's.libelle',
            'priorite' => 'p.niveau',
            'date' => 't.date_creation',
            'demandeur' => 'u.nom'
        ];

        $colonne = $colonnesTri[$tri] ?? 't.date_creation';
        $direction = $ordre === 'asc' ? 'ASC' : 'DESC';
        $orderBy = $tri === 'demandeur'
            ? "u.nom $direction, u.prenom $direction"
            : "$colonne $direction";

        $sql = "SELECT
                    t.id_ticket,
                    t.titre,
                    t.date_creation,
                    c.libelle AS categorie,
                    s.libelle AS statut,
                    p.libelle AS priorite,
                    u.nom,
                    u.prenom
                FROM ticket t
                JOIN categorie c ON c.id_categorie = t.id_categorie
                JOIN statut s ON s.id_statut = t.id_statut
                JOIN priorite p ON p.id_priorite = t.id_priorite
                JOIN utilisateur u
                    ON u.id_utilisateur = t.id_utilisateur
                $where
                ORDER BY $orderBy, t.id_ticket DESC
                LIMIT :limite OFFSET :offset";

        $stmt = $this->db->prepare($sql);

        foreach ($params as $nom => $valeur) {
            $stmt->bindValue(
                ':' . $nom,
                $valeur,
                is_int($valeur) ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }

        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function getCategories(): array
    {
        return $this->db->query(
            "SELECT * FROM categorie ORDER BY libelle"
        )->fetchAll();
    }

    public function getStatuts(): array
    {
        return $this->db->query(
            "SELECT * FROM statut ORDER BY id_statut"
        )->fetchAll();
    }

    public function getPriorites(): array
    {
        return $this->db->query(
            "SELECT * FROM priorite ORDER BY niveau"
        )->fetchAll();
    }

    public function getHistorique(int $idTicket): array
    {
        $sql = "SELECT
                    id_historique,
                    action,
                    description,
                    date_action
                FROM historique_ticket
                WHERE id_ticket = :id
                ORDER BY date_action DESC, id_historique DESC";

        $stmt = $this->db->prepare($sql);

        $stmt->execute(['id' => $idTicket]);

        return $stmt->fetchAll();
    }


    public function changerStatut(
        int $idTicket,
        int $idStatut
    ): bool {
        $this->db->exec('PRAGMA busy_timeout = 1000');

        for ($tentative = 1; $tentative <= 3; $tentative++) {

            $transactionActive = false;

            try {
                $this->db->exec('BEGIN IMMEDIATE');

                $transactionActive = true;

                $ticket = $this->findById($idTicket);

                if ($ticket === null) {
                    $this->db->exec('ROLLBACK');
                    return false;
                }

                $stmt = $this->db->prepare(
                    "SELECT libelle
                    FROM statut
                    WHERE id_statut = :id"
                );

                $stmt->execute(['id' => $idStatut]);

                $nouveauStatut = $stmt->fetch();

                $stmt->closeCursor();

                if ($nouveauStatut === false) {
                    $this->db->exec('ROLLBACK');
                    return false;
                }

                if ((int) $ticket['id_statut'] === $idStatut) {
                    $this->db->exec('COMMIT');
                    return true;
                }

                $stmt = $this->db->prepare(
                    "UPDATE ticket
                    SET id_statut = :statut
                    WHERE id_ticket = :id"
                );

                $stmt->execute([
                    'statut' => $idStatut,
                    'id' => $idTicket
                ]);

                $description =
                    'Statut modifié : ' . $ticket['statut']
                    . ' vers ' . $nouveauStatut['libelle'];

                $stmt = $this->db->prepare(
                    "INSERT INTO historique_ticket (
                        action,
                        description,
                        date_action,
                        id_ticket
                    )
                    VALUES (
                        :action,
                        :description,
                        CURRENT_TIMESTAMP,
                        :id
                    )"
                );

                $stmt->execute([
                    'action' => 'Changement de statut',
                    'description' => $description,
                    'id' => $idTicket
                ]);

                $this->db->exec('COMMIT');

                return true;

            } catch (\Throwable $e) {

                if ($transactionActive) {

                    try {
                            $this->db->exec('ROLLBACK');

                    } catch (\Throwable $rollbackError) {

                        error_log(
                                'Rollback SQLite : '
                                . $rollbackError->getMessage()
                        );
                    }
                }

                if ($e instanceof \PDOException) {

                    $code = (int) ($e->errorInfo[1] ?? 0);

                    $estVerrouille = in_array(
                        $code & 255,
                        [5, 6],
                        true
                    );

                    if ($estVerrouille && $tentative < 3) {
                        usleep(100000 * $tentative);
                        continue;
                    }
                }

                throw $e;
            }
        }

        return false;
    }
}