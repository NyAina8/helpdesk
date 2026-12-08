<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

/** Transactional SQLite workflow for trash, restoration and audit retention. */
class TicketTrash
{
    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT t.*, c.reference, c.date_suppression,
                (SELECT COUNT(*) FROM historique_ticket h WHERE h.id_ticket = t.id_ticket) AS history_count
             FROM ticket t LEFT JOIN ticket_corbeille c ON c.id_ticket = t.id_ticket
             WHERE t.id_ticket = ?'
        );
        $statement->execute([$id]);
        $ticket = $statement->fetch();
        return $ticket === false ? null : $ticket;
    }

    /** @return list<array<string,mixed>> */
    public function listing(int $page): array
    {
        $statement = $this->db->prepare(
            'SELECT t.id_ticket, t.titre, c.date_suppression, u.nom, u.prenom
             FROM ticket_corbeille c JOIN ticket t ON t.id_ticket = c.id_ticket
             LEFT JOIN utilisateur u ON u.id_utilisateur = c.id_auteur
             ORDER BY c.date_suppression DESC, c.id_ticket DESC LIMIT 21 OFFSET ?'
        );
        $statement->bindValue(1, (max(1, $page) - 1) * 20, \PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function journal(int $page): array
    {
        $statement = $this->db->prepare('SELECT * FROM journal_suppression ORDER BY id_action DESC LIMIT 21 OFFSET ?');
        $statement->bindValue(1, (max(1, $page) - 1) * 20, \PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    /**
     * Recheck permissions and the confirmed trash version while holding the write lock.
     * A failed delete (including a new restrictive FK) rolls back the journal and all related deletes.
     */
    public function apply(int $id, int $actor, string $action, ?string $reference): void
    {
        if (!in_array($action, ['suppression', 'restauration', 'purge'], true)) {
            throw new \InvalidArgumentException('Action invalide.');
        }
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $statement = $this->db->prepare(
                "SELECT u.nom, u.prenom FROM utilisateur u JOIN role r ON r.id_role = u.id_role
                 WHERE u.id_utilisateur = ? AND r.libelle = 'ADMIN'"
            );
            $statement->execute([$actor]);
            $user = $statement->fetch();
            if ($user === false) {
                throw new \DomainException('Action réservée aux administrateurs.', 403);
            }
            $ticket = $this->find($id);
            if ($ticket === null) {
                throw new \DomainException('Ticket introuvable.', 404);
            }
            if ($ticket['reference'] !== $reference
                || ($action === 'suppression' ? $reference !== null : $reference === null)) {
                throw new \DomainException('Le ticket a changé. Rechargez la page et confirmez à nouveau.', 409);
            }

            if ($action === 'suppression') {
                $statement = $this->db->prepare('INSERT INTO ticket_corbeille (id_ticket, reference, id_auteur) VALUES (?, ?, ?)');
                $statement->execute([$id, bin2hex(random_bytes(16)), $actor]);
            } else {
                $statement = $this->db->prepare('DELETE FROM ticket_corbeille WHERE id_ticket = ?');
                $statement->execute([$id]);
                if ($action === 'purge') {
                    $this->db->prepare('UPDATE ticket_soumission SET disponible=0 WHERE id_ticket=?')->execute([$id]);
                    // Only these known child records are removed; other dependencies block deletion.
                    $statement = $this->db->prepare('DELETE FROM historique_ticket WHERE id_ticket = ?');
                    $statement->execute([$id]);
                    $statement = $this->db->prepare('DELETE FROM ticket WHERE id_ticket = ?');
                    $statement->execute([$id]);
                }
            }

            $statement = $this->db->prepare(
                'INSERT INTO journal_suppression (id_ticket, titre_ticket, id_auteur, nom_auteur, action)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $statement->execute([$id, $ticket['titre'], $actor, trim($user['prenom'] . ' ' . $user['nom']), $action]);
            $this->db->exec('COMMIT');
        } catch (\Throwable $error) {
            try {
                $this->db->exec('ROLLBACK');
            } catch (\Throwable $rollback) {
                error_log('Rollback SQLite : ' . $rollback->getMessage());
            }
            throw $error;
        }
    }
}
