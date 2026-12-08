<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\Role;
use DomainException;
use flight\database\SimplePdo;
use PDO;

class AssociationsCommerciales
{
    public function __construct(private SimplePdo $db) {}

    /**
     * Une association archivée existante peut être conservée, jamais nouvellement choisie.
     * @param array<string,mixed>|null $courant
     * @return array{id_client:?int,id_commande:?int}
     */
    public function valider(int $acteur, ?int $client, ?int $commande, ?array $courant = null): array
    {
        if ($commande !== null) {
            $stmt = $this->db->prepare('SELECT * FROM commande WHERE id_commande=?');
            $stmt->execute([$commande]);
            $fiche = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($fiche) || !Role::permetCommande((new Role($this->db))->nom($acteur), 'consulter', (int) $fiche['id_createur'] === $acteur)) {
                throw new DomainException('Commande non accessible.', 422);
            }
            if ($fiche['date_suppression'] !== null && $commande !== (int) ($courant['id_commande'] ?? 0)) {
                throw new DomainException('Cette commande est archivée.', 422);
            }
            if ($client !== null && $client !== (int) $fiche['id_client']) {
                throw new DomainException('Le client doit correspondre à celui de la commande.', 422);
            }
            $client = (int) $fiche['id_client'];
        }
        if ($client !== null) {
            $stmt = $this->db->prepare('SELECT date_suppression FROM client WHERE id_client=?');
            $stmt->execute([$client]);
            $fiche = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($fiche) || ($fiche['date_suppression'] !== null && $client !== (int) ($courant['id_client'] ?? 0))) {
                throw new DomainException('Choisissez un client actif.', 422);
            }
        }
        return ['id_client' => $client, 'id_commande' => $commande];
    }

    /** @return list<array<string,mixed>> */
    public function commandes(int $acteur, ?int $actuelle = null): array
    {
        $role = (new Role($this->db))->nom($acteur);
        if (!in_array($role, Role::ROLES, true)) {
            return [];
        }
        $stmt = $this->db->prepare('SELECT id_commande, reference FROM commande WHERE (date_suppression IS NULL OR id_commande=?) AND (?=1 OR id_createur=?) ORDER BY date_creation DESC,id_commande DESC');
        $stmt->execute([$actuelle, $role !== 'EMPLOYE' ? 1 : 0, $acteur]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string,mixed>> */
    public function clients(?int $actuel = null): array
    {
        $stmt = $this->db->prepare('SELECT id_client,nom FROM client WHERE date_suppression IS NULL OR id_client=? ORDER BY nom,id_client');
        $stmt->execute([$actuel]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string,mixed>> */
    public function ticketsClient(int $acteur, int $client): array
    {
        $global = in_array((new Role($this->db))->nom($acteur), ['ADMIN', 'GESTIONNAIRE'], true);
        $stmt = $this->db->prepare('SELECT t.id_ticket,t.titre FROM ticket t WHERE t.id_client=? AND (?=1 OR t.id_utilisateur=?) AND NOT EXISTS(SELECT 1 FROM ticket_corbeille x WHERE x.id_ticket=t.id_ticket) ORDER BY t.id_ticket DESC LIMIT 20');
        $stmt->execute([$client, $global ? 1 : 0, $acteur]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array<string,mixed> $ticket
     * @return array<string,mixed>
     */
    public function visibles(int $acteur, array $ticket): array
    {
        $liens = [];
        if (!empty($ticket['id_client'])) {
            $stmt = $this->db->prepare('SELECT id_client,nom,date_suppression FROM client WHERE id_client=?');
            $stmt->execute([$ticket['id_client']]);
            $c = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($c) && ($c['date_suppression'] === null || (new Role($this->db))->nom($acteur) !== 'EMPLOYE')) {
                $liens['client'] = $c;
            }
        }
        if (!empty($ticket['id_commande'])) {
            try {
                $c = (new Commandes($this->db, new Role($this->db), new TransactionSqlite($this->db)))->fiche($acteur, (int) $ticket['id_commande']);
                $liens['commande'] = ['id_commande' => $c['id_commande'], 'reference' => $c['reference']];
            } catch (DomainException $e) {
                // Le ticket ne révèle aucune référence commerciale hors du périmètre.
            }
        }
        return $liens;
    }
}
