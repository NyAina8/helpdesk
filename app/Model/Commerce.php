<?php

declare(strict_types=1);

namespace App\Model;

use App\Utils\TransactionSqlite;
use App\Utils\AlertesCommerciales;
use DomainException;
use flight\database\SimplePdo;
use PDO;

final class Commerce
{
    public const TAILLE_PAGE = 10;

    public function __construct(private SimplePdo $db, private Role $roles, private TransactionSqlite $transaction) {}

    /** @return list<array<string, mixed>> */
    public function categories(?int $categorieArchivee = null): array
    {
        $stmt = $this->db->prepare(
            'SELECT id_categorie_commerciale, nom FROM categorie_commerciale
             WHERE date_suppression IS NULL OR id_categorie_commerciale = ?
             ORDER BY nom COLLATE NOCASE, id_categorie_commerciale'
        );
        $stmt->execute([$categorieArchivee]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null */
    public function trouver(EntiteCommerciale $entite, int $id): ?array
    {
        $select = $entite === EntiteCommerciale::Produit ? 'e.*, c.nom AS categorie' : 'e.*';
        $from = $this->source($entite);
        $stmt = $this->db->prepare("SELECT $select FROM $from WHERE e.{$entite->identifiant()} = ?");
        $stmt->execute([$id]);
        $ligne = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($ligne) ? $ligne : null;
    }

    /**
     * @param array{q:string,type:string,categorie:int,disponibilite:string,tri:string,ordre:string,page:int,archives:bool} $filtres
     * @return array{lignes:list<array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function liste(EntiteCommerciale $entite, ?string $role, array $filtres): array
    {
        $this->autoriser($role, $entite, $filtres['archives'] ? 'archives' : 'consulter');
        $conditions = [$filtres['archives'] ? 'e.date_suppression IS NOT NULL' : 'e.date_suppression IS NULL'];
        $params = [];
        if ($entite === EntiteCommerciale::Produit && $role === 'EMPLOYE') {
            $conditions[] = 'e.actif = 1';
        }
        if ($filtres['q'] !== '') {
            $colonnes = implode(" || ' ' || ", array_map(static fn (string $champ): string => 'e.' . $champ, $entite->champsRecherche()));
            $conditions[] = "instr(lower($colonnes), lower(?)) > 0";
            $params[] = $filtres['q'];
        }
        if (in_array($filtres['type'], $entite->types(), true)) {
            $conditions[] = 'e.type = ?';
            $params[] = $filtres['type'];
        }
        if ($entite === EntiteCommerciale::Produit) {
            if ($filtres['categorie'] > 0) {
                $conditions[] = 'e.id_categorie_commerciale = ?';
                $params[] = $filtres['categorie'];
            }
            $disponible = "(e.actif = 1 AND (e.type = 'service' OR e.stock > 0))";
            if ($filtres['disponibilite'] === 'disponible') {
                $conditions[] = $disponible;
            } elseif ($filtres['disponibilite'] === 'indisponible') {
                $conditions[] = 'NOT ' . $disponible;
            } elseif ($filtres['disponibilite'] === 'stock_bas') {
                $this->autoriser($role, $entite, 'modifier');
                $conditions[] = AlertesCommerciales::stockBasSql('e');
            }
        }
        $from = $this->source($entite);
        $where = implode(' AND ', $conditions);
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM $from WHERE $where");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $pages = max(1, (int) ceil($total / self::TAILLE_PAGE));
        $page = max(1, min($pages, $filtres['page']));
        $tri = in_array($filtres['tri'], $entite->tris(), true) ? $filtres['tri'] : 'nom';
        $ordre = $filtres['ordre'] === 'desc' ? 'DESC' : 'ASC';
        $select = $entite === EntiteCommerciale::Produit ? 'e.*, c.nom AS categorie' : 'e.*';
        $stmt = $this->db->prepare("SELECT $select FROM $from WHERE $where ORDER BY e.$tri COLLATE NOCASE $ordre, e.{$entite->identifiant()} ASC LIMIT ? OFFSET ?");
        foreach ($params as $i => $param) {
            $stmt->bindValue($i + 1, $param, is_int($param) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(count($params) + 1, self::TAILLE_PAGE, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, ($page - 1) * self::TAILLE_PAGE, PDO::PARAM_INT);
        $stmt->execute();
        return ['lignes' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @param array<string, mixed> $ligne */
    public function visible(?string $role, EntiteCommerciale $entite, array $ligne): bool
    {
        if (!Role::permetCommerce($role, $entite->value, 'consulter')) {
            return false;
        }
        if ($ligne['date_suppression'] !== null) {
            return Role::permetCommerce($role, $entite->value, 'archives');
        }
        return $entite !== EntiteCommerciale::Produit || $role !== 'EMPLOYE' || (int) $ligne['actif'] === 1;
    }

    /** @param array<string, string> $saisie */
    public function enregistrer(EntiteCommerciale $entite, int $acteur, ?int $id, array $saisie, string $jeton, int $version): int
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $jeton)) {
            throw new DomainException('Formulaire expiré. Rechargez la page.', 409);
        }
        $valeurs = $this->valider($entite, $saisie);
        return $this->transaction->executer(function () use ($entite, $acteur, $id, $valeurs, $jeton, $version): int {
            $this->autoriser($this->roles->nom($acteur), $entite, $id === null ? 'creer' : 'modifier');
            if ($id === null) {
                $stmt = $this->db->prepare('SELECT id_entite FROM soumission_commerciale WHERE jeton = ? AND id_utilisateur = ? AND entite = ?');
                $stmt->execute([$jeton, $acteur, $entite->value]);
                $dejaCree = $stmt->fetchColumn();
                if ($dejaCree !== false) {
                    $precedente = $this->trouver($entite, (int) $dejaCree);
                    if ($precedente === null || $precedente['date_suppression'] !== null) {
                        throw new DomainException('Cette fiche est archivée.', 409);
                    }
                    return (int) $dejaCree;
                }
                $this->verifierReferences($entite, $valeurs, null);
                $champs = implode(', ', $entite->champs());
                $params = implode(', ', array_fill(0, count($valeurs), '?'));
                $stmt = $this->db->prepare("SELECT COALESCE(MAX(id),0)+1 FROM (
                    SELECT {$entite->identifiant()} AS id FROM {$entite->value}
                    UNION ALL SELECT id_entite FROM journal_commercial WHERE entite=?
                    UNION ALL SELECT id_entite FROM soumission_commerciale WHERE entite=?
                )");
                $stmt->execute([$entite->value, $entite->value]);
                $nouvelId = (int) $stmt->fetchColumn();
                $stmt = $this->db->prepare("INSERT INTO {$entite->value} ({$entite->identifiant()}, $champs) VALUES ($nouvelId, $params)");
                $stmt->execute(array_values($valeurs));
                $id = (int) $this->db->lastInsertId();
                $stmt = $this->db->prepare('INSERT INTO soumission_commerciale (jeton, id_utilisateur, entite, id_entite) VALUES (?, ?, ?, ?)');
                $stmt->execute([$jeton, $acteur, $entite->value, $id]);
                $this->journaliser($acteur, $entite, $id, 'creation');
                return $id;
            }

            $courant = $this->exiger($entite, $id);
            if ($courant['date_suppression'] !== null) {
                throw new DomainException('Cette fiche est archivée.', 409);
            }
            $modifies = [];
            foreach ($valeurs as $champ => $valeur) {
                if ($valeur !== $courant[$champ]) {
                    $modifies[] = $champ;
                }
            }
            if ($modifies === []) {
                return $id;
            }
            $this->verifierVersion($courant, $version);
            if ($entite === EntiteCommerciale::Produit && $valeurs['type'] === 'produit' && (int) $courant['stock_restitue'] > 0) {
                $reserve = (int) $courant['stock_restitue'];
                if ((int) $valeurs['stock'] > 1000000 - $reserve) {
                    throw new DomainException('La restitution dépasserait la capacité du stock. Ajustez le catalogue.', 409);
                }
                $valeurs['stock'] = (int) $valeurs['stock'] + $reserve;
                $this->db->prepare('UPDATE produit SET stock_restitue=0 WHERE id_produit=?')->execute([$id]);
            }
            $this->verifierReferences($entite, $valeurs, $id);
            $champs = implode(', ', array_map(static fn (string $champ): string => "$champ = ?", $entite->champs()));
            $stmt = $this->db->prepare("UPDATE {$entite->value} SET $champs, version = version + 1, date_modification = CURRENT_TIMESTAMP WHERE {$entite->identifiant()} = ?");
            $stmt->execute([...array_values($valeurs), $id]);
            $this->journaliser($acteur, $entite, $id, 'modification', implode(', ', $modifies));
            return $id;
        });
    }

    public function changerArchive(EntiteCommerciale $entite, int $acteur, int $id, int $version, bool $archiver): void
    {
        $this->transaction->executer(function () use ($entite, $acteur, $id, $version, $archiver): void {
            $this->autoriser($this->roles->nom($acteur), $entite, $archiver ? 'archiver' : 'restaurer');
            $ligne = $this->exiger($entite, $id);
            $this->verifierVersion($ligne, $version);
            if ($archiver === ($ligne['date_suppression'] !== null)) {
                throw new DomainException('Cette action ne correspond plus à l’état de la fiche.', 409);
            }
            if ($archiver && $entite === EntiteCommerciale::Categorie) {
                $stmt = $this->db->prepare('SELECT 1 FROM produit WHERE id_categorie_commerciale = ? AND date_suppression IS NULL AND actif = 1 LIMIT 1');
                $stmt->execute([$id]);
                if ($stmt->fetchColumn() !== false) {
                    throw new DomainException('Désactivez ou déplacez les produits et services actifs avant d’archiver cette catégorie.', 409);
                }
            }
            if (!$archiver && $entite === EntiteCommerciale::Produit) {
                $this->exigerCategorieActive((int) $ligne['id_categorie_commerciale']);
            }
            $date = $archiver ? 'CURRENT_TIMESTAMP' : 'NULL';
            $stmt = $this->db->prepare("UPDATE {$entite->value} SET date_suppression = $date, version = version + 1, date_modification = CURRENT_TIMESTAMP WHERE {$entite->identifiant()} = ?");
            $stmt->execute([$id]);
            $this->journaliser($acteur, $entite, $id, $archiver ? 'archivage' : 'restauration');
        });
    }

    /** @return list<array<string, mixed>> */
    public function journal(EntiteCommerciale $entite, int $id): array
    {
        $stmt = $this->db->prepare('SELECT j.action, j.detail, j.date_action, u.nom, u.prenom FROM journal_commercial j JOIN utilisateur u ON u.id_utilisateur = j.id_auteur WHERE j.entite = ? AND j.id_entite = ? ORDER BY j.id_action DESC LIMIT 20');
        $stmt->execute([$entite->value, $id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string,mixed>> */
    public function journalGeneral(int $acteur, int $page): array
    {
        if (!in_array($this->roles->nom($acteur), ['ADMIN', 'GESTIONNAIRE'], true)) {
            throw new DomainException('Accès interdit.', 403);
        }
        $stmt = $this->db->prepare('SELECT j.*,u.nom,u.prenom FROM journal_commercial j JOIN utilisateur u ON u.id_utilisateur=j.id_auteur ORDER BY j.id_action DESC LIMIT 21 OFFSET ?');
        $stmt->bindValue(1, (max(1, min($page, 1000000)) - 1) * 20, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function nombreCommandes(int $id, ?int $acteur = null): int
    {
        $scope = $acteur !== null && $this->roles->nom($acteur) === 'EMPLOYE' ? ' AND id_createur=?' : '';
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM commande WHERE id_client = ? AND date_suppression IS NULL' . $scope);
        $stmt->execute($scope === '' ? [$id] : [$id, $acteur]);
        return (int) $stmt->fetchColumn();
    }

    private function source(EntiteCommerciale $entite): string
    {
        return $entite->value . ($entite === EntiteCommerciale::Produit
            ? ' e JOIN categorie_commerciale c ON c.id_categorie_commerciale = e.id_categorie_commerciale'
            : ' e');
    }

    private function autoriser(?string $role, EntiteCommerciale $entite, string $action): void
    {
        if (!Role::permetCommerce($role, $entite->value, $action)) {
            throw new DomainException('Accès interdit.', 403);
        }
    }

    /** @return array<string, mixed> */
    private function exiger(EntiteCommerciale $entite, int $id): array
    {
        return $this->trouver($entite, $id) ?? throw new DomainException('Fiche introuvable.', 404);
    }

    /** @param array<string, mixed> $ligne */
    private function verifierVersion(array $ligne, int $version): void
    {
        if ((int) $ligne['version'] !== $version) {
            throw new DomainException('La fiche a changé. Rechargez la page.', 409);
        }
    }

    /** @param array<string, int|string|null> $valeurs */
    private function verifierReferences(EntiteCommerciale $entite, array $valeurs, ?int $id): void
    {
        if ($entite === EntiteCommerciale::Produit) {
            $this->exigerCategorieActive((int) $valeurs['id_categorie_commerciale']);
        }
        if ($entite !== EntiteCommerciale::Client) {
            $champ = $entite === EntiteCommerciale::Produit ? 'reference' : 'nom';
            $stmt = $this->db->prepare("SELECT 1 FROM {$entite->value} WHERE $champ = ? AND {$entite->identifiant()} <> ? LIMIT 1");
            $stmt->execute([$valeurs[$champ], $id ?? 0]);
            if ($stmt->fetchColumn() !== false) {
                throw new DomainException($champ === 'reference' ? 'Cette référence existe déjà.' : 'Ce nom de catégorie existe déjà.', 422);
            }
        }
    }

    private function exigerCategorieActive(int $id): void
    {
        $categorie = $this->trouver(EntiteCommerciale::Categorie, $id);
        if ($categorie === null || $categorie['date_suppression'] !== null) {
            throw new DomainException('Choisissez une catégorie commerciale active.', 422);
        }
    }

    private function journaliser(int $acteur, EntiteCommerciale $entite, int $id, string $action, string $detail = ''): void
    {
        $stmt = $this->db->prepare('INSERT INTO journal_commercial (id_auteur, entite, id_entite, action, detail) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$acteur, $entite->value, $id, $action, $detail]);
    }

    /**
     * @param array<string, string> $saisie
     * @return array<string, int|string|null>
     */
    private function valider(EntiteCommerciale $entite, array $saisie): array
    {
        $nom = $this->texte($saisie['nom'] ?? '', 120, 'Le nom doit contenir entre 2 et 120 caractères.', 2);
        $type = $saisie['type'] ?? '';
        if ($entite !== EntiteCommerciale::Categorie && !in_array($type, $entite->types(), true)) {
            throw new DomainException('Type invalide.', 422);
        }
        if ($entite === EntiteCommerciale::Client) {
            $telephone = trim($saisie['telephone'] ?? '');
            if (!preg_match('/^[+0-9(). -]{6,30}$/D', $telephone) || strlen((string) preg_replace('/\D/', '', $telephone)) < 6) {
                throw new DomainException('Saisissez un numéro de téléphone valide.', 422);
            }
            $email = trim($saisie['email'] ?? '');
            if ($email !== '' && (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
                throw new DomainException('Adresse e-mail invalide.', 422);
            }
            $prenom = $this->texte($saisie['prenom'] ?? '', 120, 'Le prénom ne peut pas dépasser 120 caractères.');
            if ($type === 'entreprise' && $prenom !== '') {
                throw new DomainException('Laissez le prénom vide pour une entreprise.', 422);
            }
            $adresse = $this->texte($saisie['adresse'] ?? '', 500, 'L’adresse ne peut pas dépasser 500 caractères.');
            return compact('type', 'nom', 'prenom', 'email', 'telephone', 'adresse');
        }
        $description = $this->texte($saisie['description'] ?? '', 5000, 'La description ne peut pas dépasser 5000 caractères.');
        if ($entite === EntiteCommerciale::Categorie) {
            return compact('nom', 'description');
        }
        $reference = strtoupper(trim($saisie['reference'] ?? ''));
        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,39}$/D', $reference)) {
            throw new DomainException('Saisissez une référence de 2 à 40 caractères (lettres, chiffres, point, tiret ou soulignement).', 422);
        }
        $id_categorie_commerciale = $this->entier($saisie['id_categorie_commerciale'] ?? '', 1, PHP_INT_MAX, 'Choisissez une catégorie commerciale active.');
        $prix_ariary = $this->entier($saisie['prix_ariary'] ?? '', 0, 1000000000, 'Le prix doit être un montant entier entre 0 et 1 000 000 000 ariary.');
        $stock = $type === 'produit' ? $this->entier($saisie['stock'] ?? '', 0, 1000000, 'Le stock doit être un entier entre 0 et 1 000 000.') : null;
        $actif = $this->entier($saisie['actif'] ?? '', 0, 1, 'Disponibilité invalide.');
        return compact('reference', 'nom', 'description', 'id_categorie_commerciale', 'type', 'prix_ariary', 'stock', 'actif');
    }

    private function texte(string $valeur, int $maximum, string $message, int $minimum = 0): string
    {
        $valeur = trim($valeur);
        if (!mb_check_encoding($valeur, 'UTF-8') || str_contains($valeur, "\0") || mb_strlen($valeur) < $minimum || mb_strlen($valeur) > $maximum) {
            throw new DomainException($message, 422);
        }
        return $valeur;
    }

    private function entier(string $valeur, int $minimum, int $maximum, string $message): int
    {
        $nombre = filter_var($valeur, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum, 'max_range' => $maximum]]);
        if ($nombre === false) {
            throw new DomainException($message, 422);
        }
        return $nombre;
    }
}
