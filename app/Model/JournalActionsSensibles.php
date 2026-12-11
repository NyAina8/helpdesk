<?php

declare(strict_types=1);

namespace App\Model;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use flight\database\SimplePdo;
use PDO;

class JournalActionsSensibles
{
    public const ACTIONS = [
        'connexion_echouee' => 'Connexion échouée',
        'suppression' => 'Mise à la corbeille',
        'purge' => 'Suppression définitive',
        'archivage' => 'Archivage',
        'restauration' => 'Restauration',
        'retrait_ligne' => 'Retrait d’une ligne de commande',
        'role' => 'Changement de rôle',
    ];

    private const TAILLE_PAGE = 20;

    public function __construct(private SimplePdo $db) {}

    public function connexionEchouee(string $email, string $motif): void
    {
        $this->db->prepare("INSERT INTO journal_commercial (entite, id_entite, action, detail)
            VALUES ('utilisateur', (SELECT id_utilisateur FROM utilisateur WHERE email = ?), 'connexion_echouee', ?)")
            ->execute([$email, $motif]);
    }

    /** @return array{lignes: list<array<string,mixed>>, page: int, pages: int} */
    public function liste(string $action, ?int $utilisateur, string $date, int $page): array
    {
        $where = [];
        $params = [];
        if ($action !== '') {
            if (!array_key_exists($action, self::ACTIONS)) {
                throw new DomainException('Filtres invalides.', 400);
            }
            $where[] = 'action = ?';
            $params[] = $action;
        }
        if ($utilisateur !== null) {
            $where[] = "(id_auteur = ? OR (entite = 'utilisateur' AND id_entite = ?))";
            $params[] = $utilisateur;
            $params[] = $utilisateur;
        }
        if ($date !== '') {
            $jour = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
                ? DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC')) : false;
            if (!$jour || $jour->format('Y-m-d') !== $date) {
                throw new DomainException('Filtres invalides.', 400);
            }
            $where[] = 'date_action >= ? AND date_action < ?';
            $params[] = $jour->format('Y-m-d H:i:s');
            $params[] = $jour->modify('+1 day')->format('Y-m-d H:i:s');
        }
        $source = "(SELECT 0 AS source, id_action, date_action, action, id_auteur, 'ticket' AS entite,
                           id_ticket AS id_entite, '' AS detail
                    FROM journal_suppression
                    UNION ALL
                    SELECT 1, id_action, date_action,
                           CASE WHEN action = 'ligne' THEN 'retrait_ligne' ELSE action END,
                           id_auteur, entite, id_entite,
                           CASE WHEN action IN ('role', 'connexion_echouee') THEN detail ELSE '' END
                    FROM journal_commercial
                    WHERE action IN ('role', 'connexion_echouee', 'archivage', 'restauration', 'purge')
                       OR (action = 'ligne' AND detail = 'retrait')) AS journal";
        if ($where !== []) {
            $source .= ' WHERE ' . implode(' AND ', $where);
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM $source");
        $stmt->execute($params);
        $pages = max(1, (int) ceil((int) $stmt->fetchColumn() / self::TAILLE_PAGE));
        $page = min(max(1, $page), $pages);
        $stmt = $this->db->prepare("SELECT date_action, action, id_auteur, entite, id_entite, detail FROM $source
            ORDER BY date_action DESC, source DESC, id_action DESC LIMIT ? OFFSET ?");
        foreach ($params as $index => $param) {
            $stmt->bindValue($index + 1, $param, is_int($param) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(count($params) + 1, self::TAILLE_PAGE, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, ($page - 1) * self::TAILLE_PAGE, PDO::PARAM_INT);
        $stmt->execute();
        return ['lignes' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'page' => $page, 'pages' => $pages];
    }
}
