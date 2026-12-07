<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

class Notifications
{
    public function __construct(private SimplePdo $db) {}

    public function unread(int $user): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM notification WHERE id_utilisateur = ? AND date_lecture IS NULL');
        $stmt->execute([$user]);
        return (int) $stmt->fetchColumn();
    }

    public function listing(int $user, int $page): \PDOStatement
    {
        $stmt = $this->db->prepare('SELECT n.*, CASE WHEN c.id_ticket IS NULL THEN n.id_ticket ELSE NULL END AS accessible_ticket
            FROM notification n LEFT JOIN ticket_corbeille c ON c.id_ticket = n.id_ticket
            WHERE n.id_utilisateur = ? ORDER BY n.id_notification DESC LIMIT 21 OFFSET ?');
        $stmt->bindValue(1, $user, \PDO::PARAM_INT);
        $stmt->bindValue(2, (max(1, $page) - 1) * 20, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt;
    }

    public function markRead(int $user, int $id): bool
    {
        $stmt = $this->db->prepare('UPDATE notification SET date_lecture = COALESCE(date_lecture, CURRENT_TIMESTAMP) WHERE id_notification = ? AND id_utilisateur = ?');
        $stmt->execute([$id, $user]);
        return $stmt->rowCount() === 1;
    }
}
