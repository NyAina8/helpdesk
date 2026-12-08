<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\Ticket;
use DomainException;
use flight\database\SimplePdo;

class TicketEditor
{
    public function __construct(private SimplePdo $db) {}

    /** @param array{id_client:?int,id_commande:?int}|null $liens */
    public function save(int $actor, ?int $id, string $title, string $description, int $category, int $priority, string $token, string $version, ?array $liens = null): int
    {
        $title = trim($title);
        $description = trim($description);
        if (strlen($title) < 3 || strlen($title) > 200) {
            throw new DomainException('Le titre doit contenir entre 3 et 200 octets.', 422);
        }
        if (strlen($description) < 10 || strlen($description) > 10000) {
            throw new DomainException('La description doit contenir entre 10 et 10000 octets.', 422);
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new DomainException('Formulaire expiré. Rechargez la page.', 409);
        }
        $this->db->exec('PRAGMA busy_timeout = 1000');
        $originalId = $id;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $id = $originalId;
            $active = false;
            try {
                $this->db->exec('BEGIN IMMEDIATE');
                $active = true;
                $stmt = $this->db->prepare('SELECT r.libelle FROM utilisateur u JOIN role r ON r.id_role = u.id_role WHERE u.id_utilisateur = ?');
                $stmt->execute([$actor]);
                $role = $stmt->fetchColumn();
                if (!in_array($role, \App\Model\Role::ROLES, true)) {
                    throw new DomainException('Accès interdit.', 403);
                }
                foreach (['categorie' => $category, 'priorite' => $priority] as $table => $value) {
                    $stmt = $this->db->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE id_' . $table . ' = ?');
                    $stmt->execute([$value]);
                    if ((int) $stmt->fetchColumn() !== 1) {
                        throw new DomainException($table === 'categorie' ? 'Catégorie invalide.' : 'Priorité invalide.', 422);
                    }
                }
                if ($id === null) {
                    $stmt = $this->db->prepare('SELECT CASE WHEN disponible=1 THEN id_ticket ELSE -1 END FROM ticket_soumission WHERE token = ? AND id_utilisateur = ?');
                    $stmt->execute([$token, $actor]);
                    $previous = $stmt->fetchColumn();
                    if ($previous !== false) {
                        if ((new Ticket($this->db))->findById((int) $previous) === null) {
                            throw new DomainException('Le ticket créé par ce formulaire n’est plus disponible.', 409);
                        }
                        $this->db->exec('COMMIT');
                        return (int) $previous;
                    }
                    $stmt = $this->db->prepare("SELECT id_statut FROM statut WHERE libelle = 'Ouvert'");
                    $stmt->execute();
                    $status = $stmt->fetchColumn();
                    if ($status === false) {
                        throw new DomainException('Statut initial indisponible.', 409);
                    }
                    $stmt = $this->db->prepare('INSERT INTO ticket (titre, description, id_utilisateur, id_categorie, id_priorite, id_statut) VALUES (?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$title, $description, $actor, $category, $priority, $status]);
                    $id = (int) $this->db->lastInsertId();
                    $stmt = $this->db->prepare('INSERT INTO ticket_soumission (token, id_utilisateur, id_ticket) VALUES (?, ?, ?)');
                    $stmt->execute([$token, $actor, $id]);
                    $association = (new AssociationsCommerciales($this->db))->valider($actor, $liens['id_client'] ?? null, $liens['id_commande'] ?? null);
                    $this->db->prepare('UPDATE ticket SET id_client=?,id_commande=? WHERE id_ticket=?')->execute([$association['id_client'], $association['id_commande'], $id]);
                    $action = 'Création';
                    $details = 'Création du ticket.';
                } else {
                    $ticket = (new Ticket($this->db))->findById($id);
                    if ($ticket === null) {
                        throw new DomainException('Ticket introuvable.', 404);
                    }
                    if ($role !== 'ADMIN' && ((int) $ticket['id_utilisateur'] !== $actor || $ticket['statut'] !== 'Ouvert')) {
                        throw new DomainException('Vous pouvez modifier uniquement vos tickets ouverts.', 403);
                    }
                    $changes = [];
                    foreach (['titre' => $title, 'description' => $description, 'id_categorie' => $category, 'id_priorite' => $priority] as $key => $value) {
                        if ((string) $ticket[$key] !== (string) $value) {
                            $changes[] = ['titre' => 'titre', 'description' => 'description', 'id_categorie' => 'catégorie', 'id_priorite' => 'priorité'][$key];
                        }
                    }
                    $association = $liens === null ? ['id_client' => $ticket['id_client'], 'id_commande' => $ticket['id_commande']]
                        : (new AssociationsCommerciales($this->db))->valider($actor, $liens['id_client'], $liens['id_commande'], $ticket);
                    foreach ($association as $champ => $valeur) {
                        if ($ticket[$champ] !== $valeur) {
                            $changes[] = $champ;
                        }
                    }
                    if ($changes === []) {
                        $this->db->exec('COMMIT');
                        return $id;
                    }
                    $current = self::version((string) $ticket['titre'], (string) $ticket['description'], (int) $ticket['id_categorie'], (int) $ticket['id_priorite'], isset($ticket['id_client']) ? (int) $ticket['id_client'] : null, isset($ticket['id_commande']) ? (int) $ticket['id_commande'] : null);
                    if (!hash_equals($current, $version)) {
                        throw new DomainException('Le ticket a changé. Rechargez la page avant de modifier.', 409);
                    }
                    $stmt = $this->db->prepare('UPDATE ticket SET titre = ?, description = ?, id_categorie = ?, id_priorite = ? WHERE id_ticket = ?');
                    $stmt->execute([$title, $description, $category, $priority, $id]);
                    $this->db->prepare('UPDATE ticket SET id_client=?,id_commande=? WHERE id_ticket=?')->execute([$association['id_client'], $association['id_commande'], $id]);
                    $action = 'Modification';
                    $details = 'Informations modifiées : ' . implode(', ', $changes) . '.';
                }
                $stmt = $this->db->prepare('INSERT INTO historique_ticket (action, description, id_ticket) VALUES (?, ?, ?)');
                $stmt->execute([$action, $details, $id]);
                $this->db->exec('COMMIT');
                return $id;
            } catch (\Throwable $error) {
                if ($active) {
                    try {
                        $this->db->exec('ROLLBACK');
                    } catch (\Throwable $rollback) {
                        error_log('Rollback SQLite : ' . $rollback->getMessage());
                    }
                }
                if ($error instanceof \PDOException && in_array(((int) ($error->errorInfo[1] ?? 0)) & 255, [5, 6], true)) {
                    if ($attempt < 3) {
                        usleep(100000 * $attempt);
                        continue;
                    }
                    throw new DomainException('La base de données est momentanément occupée. Veuillez réessayer.', 503);
                }
                throw $error;
            }
        }
        throw new DomainException('Enregistrement indisponible.', 503);
    }

    public static function version(string $title, string $description, int $category, int $priority, ?int $client = null, ?int $commande = null): string
    {
        $valeurs = [$title, $description, $category, $priority];
        if ($client !== null || $commande !== null) {
            $valeurs[] = $client;
            $valeurs[] = $commande;
        }
        return hash('sha256', serialize($valeurs));
    }
}
