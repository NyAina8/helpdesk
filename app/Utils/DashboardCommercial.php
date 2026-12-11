<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\Role;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use flight\database\SimplePdo;
use PDO;

class DashboardCommercial
{
    public function __construct(private SimplePdo $db, private Role $roles) {}

    /** @param array{debut:string,fin:string} $periode
     * @return array<string,mixed>
     */
    public function indicateurs(int $acteur, array $periode, ?DateTimeImmutable $maintenant = null): array
    {
        $role = $this->roles->nom($acteur);
        if (!in_array($role, Role::ROLES, true)) {
            throw new DomainException('Accès interdit.', 403);
        }
        $global = $role !== 'EMPLOYE';
        $scope = $global ? '' : ' AND o.id_createur=' . $acteur;
        $utc = new DateTimeZone('UTC');
        $debut = new DateTimeImmutable($periode['debut'], $utc);
        $fin = (new DateTimeImmutable($periode['fin'], $utc))->modify('+1 day');
        $bornes = [$debut->format('Y-m-d H:i:s'), $fin->format('Y-m-d H:i:s')];
        $commandesParJour = [];
        foreach (new \DatePeriod($debut, new \DateInterval('P1D'), $fin) as $jour) {
            $commandesParJour[$jour->format('Y-m-d')] = 0;
        }
        $stmt = $this->db->prepare("SELECT substr(o.date_creation, 1, 10) AS jour, o.statut, COUNT(*) AS total
            FROM commande o
            WHERE o.date_suppression IS NULL AND o.date_creation>=? AND o.date_creation<? $scope
            GROUP BY jour, o.statut");
        $stmt->execute($bornes);
        $statuts = array_fill_keys(Commandes::STATUTS, 0);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $nombre = (int) $s['total'];
            $statuts[(string) $s['statut']] += $nombre;
            $commandesParJour[(string) $s['jour']] += $nombre;
        }
        $madagascar = new DateTimeZone('Indian/Antananarivo');
        $maintenant = $maintenant ?? new DateTimeImmutable('now', $utc);
        $debutJour = $maintenant->setTimezone($madagascar)->setTime(0, 0);
        $finJour = $debutJour->modify('+1 day');
        // SQLite enregistre les dates de création en UTC.
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM commande o WHERE o.date_suppression IS NULL AND o.date_creation>=? AND o.date_creation<? $scope");
        $stmt->execute([$debutJour->setTimezone($utc)->format('Y-m-d H:i:s'), $finJour->setTimezone($utc)->format('Y-m-d H:i:s')]);
        $commandesDuJour = (int) $stmt->fetchColumn();

        // Une somme monétaire SQL est lancée seulement lorsque sa borne est entière et sûre.
        $where = "o.statut='terminee' AND o.date_suppression IS NULL AND o.date_terminaison>=? AND o.date_terminaison<? $scope";
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM commande o WHERE $where");
        $stmt->execute($bornes);
        $nombre = (int) $stmt->fetchColumn();
        $montant = null;
        if ($nombre <= intdiv(PHP_INT_MAX, Commandes::MAX_TOTAL)) {
            $stmt = $this->db->prepare("SELECT COALESCE(SUM(l.quantite*l.prix_unitaire_ariary),0) FROM ligne_commande l JOIN commande o USING(id_commande) WHERE $where");
            $stmt->execute($bornes);
            $montant = (int) $stmt->fetchColumn();
        }
        $clients = $global ? (int) $this->db->fetchField('SELECT COUNT(*) FROM client WHERE date_suppression IS NULL') : null;
        $produits = $global ? (int) $this->db->fetchField('SELECT COUNT(*) FROM produit p JOIN categorie_commerciale c USING(id_categorie_commerciale) WHERE p.date_suppression IS NULL AND c.date_suppression IS NULL AND p.actif=1') : null;
        $ruptures = $global ? (int) $this->db->fetchField("SELECT COUNT(*) FROM produit p JOIN categorie_commerciale c USING(id_categorie_commerciale) WHERE p.type='produit' AND p.stock=0 AND p.actif=1 AND p.date_suppression IS NULL AND c.date_suppression IS NULL") : null;
        $stockBas = null;
        if ($global) {
            $stockBas = (int) $this->db->fetchField('SELECT COUNT(*) FROM produit p JOIN categorie_commerciale c USING(id_categorie_commerciale) WHERE ' . AlertesCommerciales::stockBasSql());
        }
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM commande o WHERE ' . AlertesCommerciales::retardSql() . $scope);
        $stmt->execute([$maintenant->setTimezone($utc)->format('Y-m-d H:i:s')]);
        $retards = (int) $stmt->fetchColumn();
        return ['stock_bas' => $stockBas, 'retards' => $retards,
            'seuil_stock_bas' => AlertesCommerciales::SEUIL_STOCK_BAS, 'delai_retard_jours' => AlertesCommerciales::DELAI_RETARD_JOURS,
            'statuts' => $statuts, 'total' => array_sum($statuts), 'commandes_par_jour' => $commandesParJour,
            'commandes_du_jour' => $commandesDuJour, 'montant' => $montant, 'clients' => $clients,
            'produits' => $produits, 'ruptures' => $ruptures, 'global' => $global];
    }
}
