<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\Commande;
use App\Model\LigneCommande;
use App\Model\Role;
use DomainException;
use flight\database\SimplePdo;
use PDO;

final class Commandes
{
    public const STATUTS = ['brouillon', 'confirmee', 'terminee', 'annulee'];
    public const TRIS = ['reference', 'date_creation', 'client', 'statut', 'montant'];
    // Une commande est bornée ; tous les agrégats restent entiers, même sur SQLite.
    public const MAX_TOTAL = 1000000000000000;

    public function __construct(private SimplePdo $db, private Role $roles, private TransactionSqlite $transaction) {}

    /** @return array<string,mixed> */
    public function fiche(int $acteur, int $id): array
    {
        $role = $this->roles->nom($acteur);
        $stmt = $this->db->prepare('SELECT o.*, c.nom AS client, c.prenom AS client_prenom, u.nom AS createur, u.prenom AS createur_prenom FROM commande o JOIN client c USING(id_client) JOIN utilisateur u ON u.id_utilisateur=o.id_createur WHERE o.id_commande=?');
        $stmt->execute([$id]);
        $fiche = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($fiche)) {
            throw new DomainException('Commande introuvable.', 404);
        }
        if (!Role::permetCommande($role, 'consulter', $acteur === (int) $fiche['id_createur']) || ($fiche['date_suppression'] !== null && !Role::permetCommande($role, 'archives'))) {
            throw new DomainException('Accès interdit.', 403);
        }
        return $fiche;
    }

    /** @return list<array<string,mixed>> */
    public function lignes(int $acteur, int $id): array
    {
        $this->fiche($acteur, $id);
        $stmt = $this->db->prepare('SELECT l.*, p.reference, p.nom, p.type FROM ligne_commande l JOIN produit p USING(id_produit) WHERE l.id_commande=? ORDER BY l.id_ligne_commande');
        $stmt->execute([$id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param list<array<string,mixed>> $lignes */
    public static function total(array $lignes): int
    {
        $total = 0;
        foreach ($lignes as $ligne) {
            $q = (int) $ligne['quantite'];
            $p = (int) $ligne['prix_unitaire_ariary'];
            if ($q < 1 || $p < 0 || $p > intdiv(self::MAX_TOTAL - $total, $q)) {
                throw new DomainException('Le montant maximum de la commande est dépassé.', 422);
            }
            $total += $q * $p;
        }
        return $total;
    }

    /** @param list<array{id_produit:int,quantite:?int}> $lignes */
    public function creer(int $acteur, ?int $client, string $jeton, array $lignes = []): int
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $jeton)) {
            throw new DomainException('Formulaire expiré. Rechargez la page.', 409);
        }
        $client = $this->validerIdentifiantClient($client);
        $lignesValides = $this->validerLignes($lignes);
        return $this->transaction->executer(function () use ($acteur, $client, $jeton, $lignesValides): int {
            $this->autoriser($acteur, 'creer');
            $stmt = $this->db->prepare('SELECT id_commande FROM commande_soumission WHERE jeton=? AND id_utilisateur=?');
            $stmt->execute([$jeton, $acteur]);
            $precedent = $stmt->fetchColumn();
            if ($precedent !== false) {
                $fiche = $this->fiche($acteur, (int) $precedent);
                if ($fiche['date_suppression'] !== null) {
                    throw new DomainException('Cette commande est archivée.', 409);
                }
                return (int) $precedent;
            }
            $this->clientActif($client);
            $commande = new Commande($this->db);
            $commande->reference = 'CMD-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(8)));
            $commande->id_client = $client;
            $commande->id_createur = $acteur;
            $commande->statut = 'brouillon';
            $commande->insert();
            $id = (int) $commande->id_commande;
            $stmt = $this->db->prepare('INSERT INTO commande_soumission VALUES (?,?,?)');
            $stmt->execute([$jeton, $acteur, $id]);
            $this->journaliser($acteur, $id, 'creation');
            foreach ($lignesValides as $ligne) {
                $this->enregistrerLigne($acteur, $id, null, $ligne['id_produit'], $ligne['quantite']);
            }
            return $id;
        });
    }

    /** @param list<array{id_produit:int,quantite:?int}>|null $lignes */
    public function modifier(int $acteur, int $id, int $version, ?int $client, ?array $lignes = null): void
    {
        $this->transaction->executer(function () use ($acteur, $id, $version, $client, $lignes): void {
            $fiche = $this->modifiable($acteur, $id, $version);
            $client = $this->validerIdentifiantClient($client);
            $lignesValides = $lignes === null ? null : $this->validerLignes($lignes);
            if ((int) $fiche['id_client'] !== $client) {
                $this->clientActif($client);
                $stmt = $this->db->prepare('SELECT 1 FROM ticket WHERE id_commande=? LIMIT 1');
                $stmt->execute([$id]);
                if ($stmt->fetchColumn() !== false) {
                    throw new DomainException('Retirez les associations des tickets avant de changer de client.', 409);
                }
                $stmt = $this->db->prepare('UPDATE commande SET id_client=? WHERE id_commande=?');
                $stmt->execute([$client, $id]);
                $this->avancer($acteur, $id, 'modification', 'id_client');
            }
            if ($lignesValides !== null) {
                $this->synchroniserLignes($acteur, $id, $lignesValides);
            }
        });
    }

    /** @param list<array{id_produit:int,quantite:int}> $lignes */
    private function synchroniserLignes(int $acteur, int $id, array $lignes): void
    {
        $parProduit = [];
        foreach ($this->lignes($acteur, $id) as $courante) {
            $parProduit[(int) $courante['id_produit']][] = $courante;
        }
        $reductions = [];
        $augmentations = [];
        foreach ($lignes as $ligne) {
            $produit = $ligne['id_produit'];
            $courante = empty($parProduit[$produit]) ? null : array_shift($parProduit[$produit]);
            $quantite = $ligne['quantite'];
            $idLigne = $courante === null ? null : (int) $courante['id_ligne_commande'];
            if ($courante !== null && $quantite < (int) $courante['quantite']) {
                $reductions[] = [$idLigne, $produit, $quantite];
            } elseif ($courante === null || $quantite > (int) $courante['quantite']) {
                $augmentations[] = [$idLigne, $produit, $quantite];
            }
        }
        foreach ($parProduit as $produit => $restantes) {
            foreach ($restantes as $courante) {
                $this->enregistrerLigne($acteur, $id, (int) $courante['id_ligne_commande'], $produit, 0);
            }
        }
        // Libérer les montants retirés avant d'appliquer les augmentations.
        foreach ([...$reductions, ...$augmentations] as [$idLigne, $produit, $quantite]) {
            $this->enregistrerLigne($acteur, $id, $idLigne, $produit, $quantite);
        }
    }

    public function ligne(int $acteur, int $id, int $version, ?int $ligne, int $produit, ?int $quantite): void
    {
        $quantite = $this->validerQuantite($ligne, $quantite);
        $this->transaction->executer(function () use ($acteur, $id, $version, $ligne, $produit, $quantite): void {
            $this->modifiable($acteur, $id, $version);
            $this->enregistrerLigne($acteur, $id, $ligne, $produit, $quantite);
        });
    }

    private function validerIdentifiantClient(?int $client): int
    {
        if ($client === null || $client < 1) {
            throw new DomainException('Choisissez un client actif.', 422);
        }
        return $client;
    }

    /**
     * @param list<array{id_produit:int,quantite:?int}> $lignes
     * @return list<array{id_produit:int,quantite:int}>
     */
    private function validerLignes(array $lignes): array
    {
        return array_map(fn (array $ligne): array => [
            'id_produit' => $ligne['id_produit'],
            'quantite' => $this->validerQuantite(null, $ligne['quantite']),
        ], $lignes);
    }

    private function validerQuantite(?int $ligne, ?int $quantite): int
    {
        if ($quantite === null || $quantite < 0 || $quantite > 1000000 || ($ligne === null && $quantite === 0)) {
            throw new DomainException('La quantité doit être un entier entre 1 et 1 000 000.', 422);
        }
        return $quantite;
    }

    private function enregistrerLigne(int $acteur, int $id, ?int $ligne, int $produit, int $quantite): void
    {
        $lignes = $this->lignes($acteur, $id);
        if ($ligne === null) {
            $article = $this->articleActif($produit);
            if ($article['type'] === 'produit' && (int) $article['stock'] < $quantite) {
                throw new DomainException('Stock insuffisant.', 409);
            }
            $nouvelle = ['quantite' => $quantite, 'prix_unitaire_ariary' => (int) $article['prix_ariary']];
            self::total([...$lignes, $nouvelle]);
            // Les ajouts restent distincts : chaque ligne conserve son prix historique.
            $modele = new LigneCommande($this->db);
            $modele->id_commande = $id;
            $modele->id_produit = $produit;
            $modele->quantite = $quantite;
            $modele->prix_unitaire_ariary = (int) $article['prix_ariary'];
            $modele->insert();
        } else {
            $trouve = false;
            foreach ($lignes as &$courante) {
                if ((int) $courante['id_ligne_commande'] === $ligne) {
                    $trouve = true;
                    if ((int) $courante['quantite'] === $quantite) {
                        return;
                    }
                    $courante['quantite'] = $quantite;
                }
            }
            unset($courante);
            if (!$trouve) {
                throw new DomainException('Ligne introuvable.', 404);
            }
            self::total(array_values(array_filter($lignes, static fn (array $l): bool => (int) $l['quantite'] > 0)));
            if ($quantite === 0) {
                $stmt = $this->db->prepare('DELETE FROM ligne_commande WHERE id_commande=? AND id_ligne_commande=?');
                $stmt->execute([$id, $ligne]);
            } else {
                $stmt = $this->db->prepare('UPDATE ligne_commande SET quantite=? WHERE id_commande=? AND id_ligne_commande=?');
                $stmt->execute([$quantite, $id, $ligne]);
            }
        }
        $this->avancer($acteur, $id, 'ligne', $ligne === null ? 'ajout' : ($quantite === 0 ? 'retrait' : 'quantite'));
    }

    public function transition(int $acteur, int $id, int $version, string $action): void
    {
        $this->transaction->executer(function () use ($acteur, $id, $version, $action): void {
            $fiche = $this->fiche($acteur, $id);
            $this->autoriser($acteur, $action, $fiche);
            $this->version($fiche, $version);
            if (in_array($action, ['archiver', 'restaurer'], true)) {
                $this->modifierArchive($acteur, $id, $fiche, $action === 'archiver');
                return;
            }
            if ($fiche['date_suppression'] !== null) {
                throw new DomainException('Cette commande est archivée.', 409);
            }
            $statut = match ($action) {
                'confirmer' => $fiche['statut'] === 'brouillon' ? 'confirmee' : '',
                'terminer' => $fiche['statut'] === 'confirmee' ? 'terminee' : '',
                'annuler' => in_array($fiche['statut'], ['brouillon', 'confirmee'], true) ? 'annulee' : '',
                default => '',
            };
            if ($statut === '') {
                throw new DomainException('Transition de commande interdite.', 409);
            }
            if ($action === 'confirmer') {
                $this->clientActif((int) $fiche['id_client']);
                $lignes = $this->lignes($acteur, $id);
                if ($lignes === []) {
                    throw new DomainException('Ajoutez au moins une ligne avant confirmation.', 422);
                }
                self::total($lignes);
                $debits = [];
                foreach ($lignes as $ligne) {
                    $article = $this->articleActif((int) $ligne['id_produit']);
                    if ($article['type'] === 'produit') {
                        $p = (int) $article['id_produit'];
                        $debits[$p] = ($debits[$p] ?? 0) + (int) $ligne['quantite'];
                        if ($debits[$p] > (int) $article['stock']) {
                            throw new DomainException('Stock insuffisant.', 409);
                        }
                    }
                }
                foreach ($debits as $p => $q) {
                    $stmt = $this->db->prepare('UPDATE produit SET stock=stock-?, version=version+1, date_modification=CURRENT_TIMESTAMP WHERE id_produit=? AND stock>=?');
                    $stmt->execute([$q, $p, $q]);
                    if ($stmt->rowCount() !== 1) {
                        throw new DomainException('Stock insuffisant.', 409);
                    }
                    $this->mouvement($id, $p, $q, 'debit');
                }
            }
            if ($action === 'annuler' && $fiche['statut'] === 'confirmee') {
                $stmt = $this->db->prepare("SELECT m.*, p.type, p.stock, p.stock_restitue FROM mouvement_stock m JOIN produit p USING(id_produit) WHERE m.id_commande=? AND m.sens='debit'");
                $stmt->execute([$id]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
                    $champ = $m['type'] === 'produit' ? 'stock' : 'stock_restitue';
                    $q = (int) $m['quantite'];
                    if ((int) $m[$champ] > 1000000 - $q) {
                        throw new DomainException('La restitution dépasserait la capacité du stock. Ajustez le catalogue.', 409);
                    }
                    $this->db->prepare("UPDATE produit SET $champ=$champ+?, version=version+1, date_modification=CURRENT_TIMESTAMP WHERE id_produit=?")->execute([$q, $m['id_produit']]);
                    $this->mouvement($id, (int) $m['id_produit'], $q, 'restitution');
                }
            }
            $this->db->prepare("UPDATE commande SET statut=?, date_terminaison=CASE WHEN ?='terminee' THEN CURRENT_TIMESTAMP ELSE date_terminaison END WHERE id_commande=?")->execute([$statut, $statut, $id]);
            $this->avancer($acteur, $id, ['confirmer' => 'confirmation', 'annuler' => 'annulation', 'terminer' => 'terminaison'][$action],
                $fiche['statut'] . ' → ' . $statut);
        });
    }

    public function archiver(int $acteur, int $id): void
    {
        $this->transaction->executer(function () use ($acteur, $id): void {
            $fiche = $this->fiche($acteur, $id);
            $this->autoriser($acteur, 'archiver', $fiche);
            if ($fiche['date_suppression'] === null) {
                $this->modifierArchive($acteur, $id, $fiche, true);
            }
        });
    }

    /** @param array<string,mixed> $fiche */
    private function modifierArchive(int $acteur, int $id, array $fiche, bool $archiver): void
    {
        if ($archiver === ($fiche['date_suppression'] !== null) || !in_array($fiche['statut'], ['terminee', 'annulee'], true)) {
            throw new DomainException('Transition de commande interdite.', 409);
        }
        $date = $archiver ? 'CURRENT_TIMESTAMP' : 'NULL';
        $this->db->prepare("UPDATE commande SET date_suppression=$date WHERE id_commande=?")->execute([$id]);
        $this->avancer($acteur, $id, $archiver ? 'archivage' : 'restauration');
    }

    /**
     * @param array<string,mixed> $entree
     * @return array<string,int|string|null>
     */
    public function normaliserFiltres(array $entree): array
    {
        $f = [];
        foreach (['q', 'statut', 'client', 'tri', 'ordre', 'page', 'archives', 'debut', 'fin', 'retard'] as $cle) {
            $v = $entree[$cle] ?? null;
            if ($v !== null && !is_string($v)) {
                throw new DomainException('Filtres invalides.', 400);
            }
            $f[$cle] = $v ?? '';
        }
        if (strlen($f['q']) > 200 || !mb_check_encoding($f['q'], 'UTF-8')
            || ($f['statut'] !== '' && !in_array($f['statut'], self::STATUTS, true))
            || ($f['tri'] !== '' && !in_array($f['tri'], self::TRIS, true))
            || !in_array($f['retard'], ['', '0', '1'], true)
            || !in_array($f['ordre'], ['', 'asc', 'desc'], true) || !in_array($f['archives'], ['', '0', '1'], true)) {
            throw new DomainException('Filtres invalides.', 400);
        }
        foreach (['client' => null, 'page' => 1] as $cle => $defaut) {
            if ($f[$cle] === '') {
                $f[$cle] = $defaut;
                continue;
            }
            $valeur = filter_var($f[$cle], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($valeur === false) {
                throw new DomainException('Filtres invalides.', 400);
            }
            $f[$cle] = $valeur;
        }
        if ($f['debut'] !== '' || $f['fin'] !== '') {
            try {
                $f = array_replace($f, TicketPeriod::parse($f['debut'], $f['fin']));
            } catch (\InvalidArgumentException $e) {
                throw new DomainException($e->getMessage(), 400);
            }
        }
        return $f;
    }

    /** @param array<string,mixed> $f */
    public function filtres(int $acteur, array $f): void
    {
        $this->autoriser($acteur, !empty($f['archives']) ? 'archives' : 'consulter');
    }

    /**
     * @param array<string,mixed> $f
     * @return array{lignes:list<array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function liste(int $acteur, array $f, ?\DateTimeImmutable $maintenant = null, int $limite = 10, bool $bornerPage = true): array
    {
        if ($limite < 1 || $limite > 100 || (int) ($f['page'] ?? 1) > intdiv(PHP_INT_MAX, $limite)) {
            throw new DomainException('Filtres invalides.', 400);
        }
        [$source, $params] = $this->sourceListe($acteur, $f, $maintenant);
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM ' . $source);
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $pages = max(1, (int) ceil($total / $limite));
        $page = max(1, (int) ($f['page'] ?? 1));
        $page = $bornerPage ? min($pages, $page) : $page;
        return ['lignes' => $this->selectionListe($source, $params, $f, $page, $limite), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return list<array<string,mixed>> */
    public function listeSansPagination(int $acteur): array
    {
        [$source, $params] = $this->sourceListe($acteur, [], null);
        return $this->selectionListe($source, $params, []);
    }

    /**
     * @param array<string,mixed> $f
     * @return array{string, list<mixed>}
     */
    private function sourceListe(int $acteur, array $f, ?\DateTimeImmutable $maintenant): array
    {
        $this->filtres($acteur, $f);
        $where = [!empty($f['archives']) ? 'o.date_suppression IS NOT NULL' : 'o.date_suppression IS NULL'];
        $params = [];
        if (($f['retard'] ?? '') === '1') {
            $where[] = AlertesCommerciales::retardSql();
            $params[] = ($maintenant ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        if ($this->roles->nom($acteur) === 'EMPLOYE') {
            $where[] = 'o.id_createur=?';
            $params[] = $acteur;
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = "instr(lower(o.reference || ' ' || c.nom || ' ' || c.prenom),lower(?))>0";
            $params[] = $f['q'];
        }
        foreach (['statut' => 'o.statut', 'client' => 'o.id_client'] as $cle => $colonne) {
            if (!empty($f[$cle])) {
                $where[] = "$colonne=?";
                $params[] = $f[$cle];
            }
        }
        if (!empty($f['debut']) && !empty($f['fin'])) {
            $where[] = 'o.date_creation>=? AND o.date_creation<?';
            $params[] = $f['debut'] . ' 00:00:00';
            $params[] = (new \DateTimeImmutable((string) $f['fin'], new \DateTimeZone('UTC')))
                ->modify('+1 day')->format('Y-m-d H:i:s');
        }
        return ['commande o JOIN client c USING(id_client) WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * @param list<mixed> $params
     * @param array<string,mixed> $f
     * @return list<array<string,mixed>>
     */
    private function selectionListe(string $source, array $params, array $f, ?int $page = null, int $limite = 10): array
    {
        $tri = in_array($f['tri'] ?? '', self::TRIS, true) ? (string) $f['tri'] : 'date_creation';
        $tri = match ($tri) { 'client' => 'c.nom', 'montant' => 'montant', default => 'o.' . $tri };
        $ordre = ($f['ordre'] ?? '') === 'asc' ? 'ASC' : 'DESC';
        $sql = "SELECT o.*, c.nom AS client, (SELECT COALESCE(SUM(l.quantite*l.prix_unitaire_ariary),0) FROM ligne_commande l WHERE l.id_commande=o.id_commande) AS montant FROM $source ORDER BY $tri $ordre, o.id_commande DESC";
        $stmt = $this->db->prepare($sql . ($page !== null ? ' LIMIT ? OFFSET ?' : ''));
        foreach ($params as $i => $p) {
            $stmt->bindValue($i + 1, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        if ($page !== null) {
            $stmt->bindValue(count($params) + 1, $limite, PDO::PARAM_INT);
            $stmt->bindValue(count($params) + 2, ($page - 1) * $limite, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string,mixed>> */
    public function clients(): array
    {
        $stmt = $this->db->prepare('SELECT id_client, nom, prenom FROM client WHERE date_suppression IS NULL ORDER BY nom,id_client');
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string,mixed>> */
    public function produits(): array
    {
        $stmt = $this->db->prepare('SELECT p.id_produit, p.reference, p.nom, p.prix_ariary FROM produit p JOIN categorie_commerciale c USING(id_categorie_commerciale) WHERE p.actif=1 AND p.date_suppression IS NULL AND c.date_suppression IS NULL AND (p.type=\'service\' OR p.stock>0) ORDER BY p.nom,p.id_produit');
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string,mixed>> */
    public function historique(int $acteur, int $id): array
    {
        $this->fiche($acteur, $id);
        $stmt = $this->db->prepare("SELECT j.*, u.nom, u.prenom FROM journal_commercial j JOIN utilisateur u ON u.id_utilisateur=j.id_auteur
            WHERE j.entite='commande' AND j.id_entite=? ORDER BY j.date_action DESC, j.id_action DESC");
        $stmt->execute([$id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string,mixed>> */
    public function tickets(int $acteur, int $id): array
    {
        $this->fiche($acteur, $id);
        $stmt = $this->db->prepare('SELECT t.id_ticket, t.titre FROM ticket t WHERE t.id_commande=? AND (?=1 OR t.id_utilisateur=?) AND NOT EXISTS(SELECT 1 FROM ticket_corbeille x WHERE x.id_ticket=t.id_ticket)');
        $stmt->execute([$id, in_array($this->roles->nom($acteur), ['ADMIN', 'GESTIONNAIRE'], true) ? 1 : 0, $acteur]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array<string,mixed>|null $fiche */
    private function autoriser(int $acteur, string $action, ?array $fiche = null): void
    {
        if (!Role::permetCommande($this->roles->nom($acteur), $action, ($fiche === null && $action === 'consulter') || ($fiche !== null && (int) $fiche['id_createur'] === $acteur), (string) ($fiche['statut'] ?? ''))) {
            throw new DomainException('Accès interdit.', 403);
        }
    }

    /** @return array<string,mixed> */
    private function modifiable(int $acteur, int $id, int $version): array
    {
        $fiche = $this->fiche($acteur, $id);
        $this->autoriser($acteur, 'modifier', $fiche);
        $this->version($fiche, $version);
        if ($fiche['statut'] !== 'brouillon' || $fiche['date_suppression'] !== null) {
            throw new DomainException('Seuls les brouillons actifs sont modifiables.', 409);
        }
        return $fiche;
    }

    /** @param array<string,mixed> $fiche */
    private function version(array $fiche, int $version): void
    {
        if ((int) $fiche['version'] !== $version) {
            throw new DomainException('La commande a changé. Rechargez la page.', 409);
        }
    }

    private function clientActif(int $id): void
    {
        $stmt = $this->db->prepare('SELECT 1 FROM client WHERE id_client=? AND date_suppression IS NULL');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('Choisissez un client actif.', 422);
        }
    }

    /** @return array<string,mixed> */
    private function articleActif(int $id): array
    {
        $stmt = $this->db->prepare('SELECT p.* FROM produit p JOIN categorie_commerciale c USING(id_categorie_commerciale) WHERE p.id_produit=? AND p.actif=1 AND p.date_suppression IS NULL AND c.date_suppression IS NULL');
        $stmt->execute([$id]);
        $article = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($article)) {
            throw new DomainException('Choisissez un produit ou service actif dans une catégorie active.', 422);
        }
        return $article;
    }

    private function avancer(int $acteur, int $id, string $action, string $detail = ''): void
    {
        $this->db->prepare('UPDATE commande SET version=version+1, date_modification=CURRENT_TIMESTAMP WHERE id_commande=?')->execute([$id]);
        $this->journaliser($acteur, $id, $action, $detail);
    }

    private function journaliser(int $acteur, int $id, string $action, string $detail = ''): void
    {
        $this->db->prepare("INSERT INTO journal_commercial(id_auteur,entite,id_entite,action,detail) VALUES (?,'commande',?,?,?)")->execute([$acteur, $id, $action, $detail]);
    }

    private function mouvement(int $id, int $produit, int $quantite, string $sens): void
    {
        $this->db->prepare('INSERT INTO mouvement_stock(id_commande,id_produit,quantite,sens) VALUES (?,?,?,?)')->execute([$id, $produit, $quantite, $sens]);
    }
}
