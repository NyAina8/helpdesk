<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Role;
use App\Utils\Commandes;
use App\Utils\Config;
use App\Utils\DashboardCommercial;
use App\Utils\DatabaseFactory;
use App\Utils\TransactionSqlite;
use DateTimeImmutable;
use DomainException;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

final class CommandesTest extends TestCase
{
    private SimplePdo $db;
    private Commandes $commandes;

    protected function setUp(): void
    {
        $this->db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => ':memory:']]));
        $racine = dirname(__DIR__, 2);
        foreach (\App\Command\MigrateCommand::listMigrationFiles($racine . '/migrations', 'sqlite') as $fichier) {
            $this->db->exec((string) file_get_contents($fichier));
        }
        $this->db->exec((string) file_get_contents($racine . '/database/seed_test.sql'));
        $this->db->exec((string) file_get_contents($racine . '/database/seed_commerce_demo.sql'));
        $this->db->exec('UPDATE produit SET stock=10 WHERE type=\'produit\'');
        $this->commandes = new Commandes($this->db, new Role($this->db), new TransactionSqlite($this->db));
    }

    public function testPermissionsAndIdempotentCreation(): void
    {
        self::assertFalse(Role::permetCommande(null, 'consulter', true));
        foreach (['ADMIN', 'GESTIONNAIRE'] as $role) {
            self::assertTrue(Role::permetCommande($role, 'terminer'));
            self::assertTrue(Role::permetCommande($role, 'archives'));
        }
        self::assertFalse(Role::permetCommande('EMPLOYE', 'annuler', true, 'confirmee'));
        $jeton = bin2hex(random_bytes(32));
        $id = $this->commandes->creer(1, 1, $jeton);
        self::assertSame($id, $this->commandes->creer(1, 1, $jeton));
        self::assertSame('brouillon', $this->commandes->fiche(1, $id)['statut']);
        self::assertSame(1, $this->commandes->liste(1, [])['total']);
        $this->refuse(403, fn () => $this->commandes->creer(0, 1, bin2hex(random_bytes(32))));
        $autre = $this->creer(3);
        $this->refuse(403, fn () => $this->commandes->fiche(1, $autre));
        $this->refuse(403, fn () => $this->commandes->liste(1, ['archives' => 1]));
        $this->refuse(422, fn () => $this->commandes->creer(1, 999, bin2hex(random_bytes(32))));
    }

    public function testApiPaginationReusesFiltersAndOwnership(): void
    {
        $this->creer(1);
        $this->creer(1);
        $other = $this->creer(3);
        $first = $this->commandes->liste(1, ['page' => 1, 'statut' => 'brouillon'], null, 1, false);
        $second = $this->commandes->liste(1, ['page' => 2, 'statut' => 'brouillon'], null, 1, false);
        self::assertSame(2, $first['total']);
        self::assertCount(1, $first['lignes']);
        self::assertNotSame($first['lignes'][0]['id_commande'], $second['lignes'][0]['id_commande']);
        self::assertNotEquals($other, $first['lignes'][0]['id_commande']);
        $empty = $this->commandes->liste(1, ['page' => 99], null, 1, false);
        self::assertSame(99, $empty['page']);
        self::assertSame([], $empty['lignes']);
        self::assertSame(0, $this->commandes->liste(1, ['statut' => 'confirmee'], null, 1, false)['total']);
        self::assertSame(1, $this->commandes->liste(1, ['page' => 99])['page']);
        $this->refuse(400, fn () => $this->commandes->liste(1, [], null, 0, false));
        $this->refuse(400, fn () => $this->commandes->liste(1, ['page' => PHP_INT_MAX], null, 100, false));
    }

    public function testListFiltersCanBeValidatedWithoutHttp(): void
    {
        $filtres = $this->commandes->normaliserFiltres([
            'statut' => 'brouillon', 'client' => '1', 'tri' => 'reference',
            'ordre' => 'asc', 'debut' => '2026-12-01', 'fin' => '2026-12-03',
        ]);
        self::assertSame(1, $filtres['client']);
        self::assertSame(1, $filtres['page']);
        self::assertSame('2026-12-03', $filtres['fin']);
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur,date_creation)
            VALUES ('FILTRE',1,1,'2026-12-03 23:59:59')");
        self::assertSame(1, $this->commandes->liste(1, $filtres)['total']);
        foreach ([['q' => ['texte']], ['page' => '0'], ['tri' => 'inconnu'], ['fin' => '2026-02-30']] as $invalide) {
            $this->refuse(400, fn () => $this->commandes->normaliserFiltres($invalide));
        }
    }

    public function testHistoricalPricesDistinctLinesAndVersion(): void
    {
        $id = $this->creer();
        $p = $this->produit();
        $prix = (int) $this->db->fetchField('SELECT prix_ariary FROM produit WHERE id_produit=' . $p);
        $this->commandes->ligne(1, $id, 1, null, $p, 2);
        $this->db->exec('UPDATE produit SET prix_ariary=13 WHERE id_produit=' . $p);
        $this->commandes->ligne(1, $id, 2, null, $p, 1);
        $lignes = $this->commandes->lignes(1, $id);
        self::assertCount(2, $lignes);
        self::assertSame(2 * $prix + 13, Commandes::total($lignes));
        self::assertSame(10, (int) $this->db->fetchField('SELECT stock FROM produit WHERE id_produit=' . $p));
        $this->refuse(409, fn () => $this->commandes->ligne(1, $id, 1, (int) $lignes[0]['id_ligne_commande'], 0, 3));
        $this->refuse(404, fn () => $this->commandes->ligne(1, $id, 3, 999, 0, 3));
        $this->refuse(422, fn () => $this->commandes->ligne(1, $id, 3, null, $p, -1));
        $this->commandes->ligne(1, $id, 3, (int) $lignes[1]['id_ligne_commande'], 0, 0);
        self::assertCount(1, $this->commandes->lignes(1, $id));
        $journal = (new \App\Model\JournalActionsSensibles($this->db))->liste('retrait_ligne', 1, '', 1);
        self::assertSame([$id], array_column($journal['lignes'], 'id_entite'));
        $this->refuse(422, fn () => Commandes::total([['quantite' => 1000000, 'prix_unitaire_ariary' => 1000000000], ['quantite' => 1, 'prix_unitaire_ariary' => 1]]));
    }

    public function testStockDebitRestitutionAndArchives(): void
    {
        $id = $this->creer();
        $p = $this->produit();
        $service = (int) $this->db->fetchField("SELECT id_produit FROM produit WHERE type='service' LIMIT 1");
        $this->commandes->ligne(1, $id, 1, null, $p, 3);
        $this->commandes->ligne(1, $id, 2, null, $service, 2);
        $this->commandes->transition(1, $id, 3, 'confirmer');
        self::assertSame(7, (int) $this->db->fetchField('SELECT stock FROM produit WHERE id_produit=' . $p));
        self::assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM mouvement_stock'));
        $this->refuse(409, fn () => $this->commandes->transition(3, $id, 4, 'confirmer'));
        $this->refuse(403, fn () => $this->commandes->transition(1, $id, 4, 'annuler'));
        $this->commandes->transition(3, $id, 4, 'annuler');
        self::assertSame(10, (int) $this->db->fetchField('SELECT stock FROM produit WHERE id_produit=' . $p));
        $this->refuse(409, fn () => $this->commandes->transition(3, $id, 5, 'annuler'));
        $this->commandes->transition(3, $id, 5, 'archiver');
        $this->refuse(403, fn () => $this->commandes->fiche(1, $id));
        $this->commandes->transition(3, $id, 6, 'restaurer');
        self::assertSame('annulee', $this->commandes->fiche(1, $id)['statut']);
        $historique = $this->commandes->historique(1, $id);
        self::assertSame(['restauration', 'archivage', 'annulation', 'confirmation', 'ligne', 'ligne', 'creation'],
            array_column($historique, 'action'));
        self::assertSame(['confirmee → annulee', 'brouillon → confirmee'], array_column(array_slice($historique, 2, 2), 'detail'));
        self::assertSame([3, 1], array_column(array_slice($historique, 2, 2), 'id_auteur'));
        self::assertSame([], $this->db->fetchAll('PRAGMA foreign_key_check'));
    }

    public function testChangedCatalogueTypeDoesNotLoseRestitution(): void
    {
        $id = $this->creer();
        $p = $this->produit();
        $this->commandes->ligne(1, $id, 1, null, $p, 3);
        $this->commandes->transition(1, $id, 2, 'confirmer');
        $this->db->exec("UPDATE produit SET type='service',stock=NULL WHERE id_produit=$p");
        $this->commandes->transition(3, $id, 3, 'annuler');
        self::assertSame(3, (int) $this->db->fetchField('SELECT stock_restitue FROM produit WHERE id_produit=' . $p));
        self::assertNull($this->db->fetchField('SELECT stock FROM produit WHERE id_produit=' . $p));
        self::assertSame(3, (int) $this->db->fetchField("SELECT quantite FROM mouvement_stock WHERE sens='restitution'"));
    }

    public function testInsufficientStockAndJournalFailureAreAtomic(): void
    {
        $id = $this->creer();
        $p = $this->produit();
        $this->refuse(422, fn () => $this->commandes->transition(1, $id, 1, 'confirmer'));
        $this->commandes->ligne(1, $id, 1, null, $p, 6);
        $this->commandes->ligne(1, $id, 2, null, $p, 6);
        $this->refuse(409, fn () => $this->commandes->transition(1, $id, 3, 'confirmer'));
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM mouvement_stock'));
        self::assertSame(10, (int) $this->db->fetchField('SELECT stock FROM produit WHERE id_produit=' . $p));
        $this->db->exec('UPDATE ligne_commande SET quantite=1');
        $historique = $this->commandes->historique(1, $id);
        $this->db->exec("CREATE TRIGGER fail_audit BEFORE INSERT ON journal_commercial BEGIN SELECT RAISE(ROLLBACK,'order audit failure'); END");
        try {
            $this->commandes->transition(1, $id, 3, 'confirmer');
            self::fail('Rollback attendu');
        } catch (\PDOException $e) {
            self::assertStringContainsString('order audit failure', $e->getMessage());
        }
        self::assertSame('brouillon', $this->commandes->fiche(1, $id)['statut']);
        self::assertSame(3, $this->commandes->fiche(1, $id)['version']);
        self::assertSame($historique, $this->commandes->historique(1, $id));
        self::assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM mouvement_stock'));
        self::assertSame(10, (int) $this->db->fetchField('SELECT stock FROM produit WHERE id_produit=' . $p));
    }

    public function testCompletionCannotBeCancelledAndFiltersAreScoped(): void
    {
        $id = $this->creer();
        $this->commandes->ligne(1, $id, 1, null, $this->produit(), 1);
        $this->commandes->transition(1, $id, 2, 'confirmer');
        $this->refuse(403, fn () => $this->commandes->transition(1, $id, 3, 'terminer'));
        $this->commandes->transition(3, $id, 3, 'terminer');
        $this->refuse(409, fn () => $this->commandes->transition(3, $id, 4, 'annuler'));
        self::assertNotNull($this->commandes->fiche(1, $id)['date_terminaison']);
        $terminaison = $this->commandes->historique(1, $id)[0];
        self::assertSame('confirmee → terminee', $terminaison['detail']);
        self::assertSame(3, $terminaison['id_auteur']);
        self::assertSame($id, $terminaison['id_entite']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $terminaison['date_action']);
        for ($i = 0; $i < 12; $i++) {
            $this->creer(3);
        }
        self::assertSame(1, $this->commandes->liste(1, [])['total']);
        self::assertSame(13, $this->commandes->liste(3, [])['total']);
        self::assertCount(3, $this->commandes->liste(3, ['page' => 2])['lignes']);
        self::assertSame(1, $this->commandes->liste(3, ['statut' => 'terminee'])['total']);
        self::assertSame(0, $this->commandes->liste(3, ['q' => "' OR 1=1 --"])['total']);
    }

    public function testStatusHistoryKeepsLegacyEntriesAndSortsByDateThenId(): void
    {
        $id = $this->creer();
        $this->commandes->transition(1, $id, 1, 'annuler');
        $this->db->prepare("UPDATE journal_commercial SET date_action='2026-01-02 00:00:00'
            WHERE entite='commande' AND id_entite=?")->execute([$id]);
        $this->db->prepare("INSERT INTO journal_commercial(id_auteur, entite, id_entite, action, date_action)
            VALUES (2, 'commande', ?, 'confirmation', '2026-01-01 00:00:00')")->execute([$id]);

        $historique = $this->commandes->historique(2, $id);
        self::assertSame(['annulation', 'creation', 'confirmation'], array_column($historique, 'action'));
        self::assertSame(['brouillon → annulee', '', ''], array_column($historique, 'detail'));
        self::assertSame(['2026-01-02 00:00:00', '2026-01-02 00:00:00', '2026-01-01 00:00:00'],
            array_column($historique, 'date_action'));
        $autre = $this->creer(3);
        $this->refuse(403, fn () => $this->commandes->transition(1, $autre, 1, 'annuler'));
        self::assertSame(['creation'], array_column($this->commandes->historique(2, $autre), 'action'));
        $this->commandes->transition(2, $autre, 1, 'annuler');
        self::assertSame('brouillon → annulee', $this->commandes->historique(2, $autre)[0]['detail']);
    }

    public function testAssociationsRespectOwnershipClientAndArchivedHistory(): void
    {
        $id = $this->creer();
        $liens = new \App\Utils\AssociationsCommerciales($this->db);
        self::assertSame(['id_client' => 1, 'id_commande' => $id], $liens->valider(1, null, $id));
        $this->refuse(422, fn () => $liens->valider(1, 2, $id));
        $autre = $this->creer(3);
        $this->refuse(422, fn () => $liens->valider(1, null, $autre));
        self::assertCount(1, $liens->commandes(1));
        $editor = new \App\Utils\TicketEditor($this->db);
        $ticket = $editor->save(1, null, 'Ticket commercial', 'Description commerciale.', 1, 2, bin2hex(random_bytes(32)), '', ['id_client' => null, 'id_commande' => $id]);
        $t = (new \App\Model\Ticket($this->db))->findById($ticket) ?? [];
        self::assertSame(1, $t['id_client']);
        self::assertSame($id, $t['id_commande']);
        $this->refuse(409, fn () => $this->commandes->modifier(1, $id, 1, 2));
        self::assertArrayNotHasKey('commande', $liens->visibles(1, ['id_commande' => $autre]));
        $this->commandes->transition(1, $id, 1, 'annuler');
        $this->commandes->transition(3, $id, 2, 'archiver');
        self::assertSame($id, $liens->valider(1, 1, $id, $t)['id_commande']);
        $this->refuse(422, fn () => $liens->valider(1, 1, $id));
        self::assertArrayNotHasKey('commande', $liens->visibles(1, $t));
    }

    public function testCommercialDashboardMatchesIndependentSqlAndEmployeeScope(): void
    {
        $id = $this->creer();
        $this->commandes->ligne(1, $id, 1, null, $this->produit(), 2);
        $this->commandes->transition(1, $id, 2, 'confirmer');
        $this->commandes->transition(3, $id, 3, 'terminer');
        $this->creer(3);
        $dashboard = new DashboardCommercial($this->db, new Role($this->db));
        $p = ['debut' => gmdate('Y-m-d'), 'fin' => gmdate('Y-m-d')];
        $global = $dashboard->indicateurs(3, $p);
        $employe = $dashboard->indicateurs(1, $p);
        self::assertSame(2, $global['total']);
        self::assertSame(1, $employe['total']);
        self::assertNull($employe['clients']);
        self::assertSame((int) $this->db->fetchField("SELECT SUM(l.quantite*l.prix_unitaire_ariary) FROM ligne_commande l JOIN commande o USING(id_commande) WHERE o.statut='terminee'"), $global['montant']);
        self::assertSame($global['montant'], $employe['montant']);
        self::assertSame((int) $this->db->fetchField('SELECT COUNT(*) FROM client WHERE date_suppression IS NULL'), $global['clients']);
        $this->commandes->transition(3, $id, 4, 'archiver');
        self::assertSame(0, $dashboard->indicateurs(1, $p)['montant']);
    }

    public function testOrdersTodayFollowMadagascarMidnightsWithUtcTimestamps(): void
    {
        $dashboard = new DashboardCommercial($this->db, new Role($this->db));
        $periode = ['debut' => '2026-12-01', 'fin' => '2026-12-01'];
        $maintenant = new DateTimeImmutable('2026-12-07T21:00:00Z');
        $insert = $this->db->prepare('INSERT INTO commande(reference,id_client,id_createur,date_creation) VALUES (?,1,1,?)');

        foreach ([
            ['2026-12-07 20:59:59', 0],
            ['2026-12-07 21:00:00', 1],
            ['2026-12-08 20:59:59', 2],
            ['2026-12-08 21:00:00', 2],
        ] as $index => [$dateCreation, $total]) {
            $insert->execute(['JOUR-' . $index, $dateCreation]);
            $indicateurs = $dashboard->indicateurs(1, $periode, $maintenant);
            self::assertSame($total, $indicateurs['commandes_du_jour'], $dateCreation);
            self::assertSame(0, $indicateurs['total']);
        }
    }

    public function testCommercialDashboardDailySeriesMatchesPeriodTotalsAndRoleScope(): void
    {
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur,statut,date_creation,date_suppression) VALUES
            ('AVANT',1,1,'brouillon','2028-02-27 23:59:59',NULL),
            ('DEBUT',1,1,'brouillon','2028-02-28 00:00:00',NULL),
            ('AUTRE',1,3,'confirmee','2028-02-28 10:00:00',NULL),
            ('ARCHIVEE',1,1,'terminee','2028-03-01 11:00:00','2028-03-02 12:00:00'),
            ('FIN',1,1,'annulee','2028-03-02 23:59:59',NULL),
            ('APRES',1,3,'brouillon','2028-03-03 00:00:00',NULL)");
        $dashboard = new DashboardCommercial($this->db, new Role($this->db));
        $periode = ['debut' => '2028-02-28', 'fin' => '2028-03-02'];
        $attendu = ['2028-02-28' => 1, '2028-02-29' => 0, '2028-03-01' => 0, '2028-03-02' => 1];

        $employe = $dashboard->indicateurs(1, $periode);
        self::assertSame($attendu, $employe['commandes_par_jour']);
        self::assertSame(2, $employe['total']);
        self::assertSame(['brouillon' => 1, 'confirmee' => 0, 'terminee' => 0, 'annulee' => 1], $employe['statuts']);

        $attendu['2028-02-28'] = 2;
        foreach ([2, 3] as $acteur) {
            $global = $dashboard->indicateurs($acteur, $periode);
            self::assertSame($attendu, $global['commandes_par_jour']);
            self::assertSame(3, $global['total']);
            self::assertSame(array_sum($global['commandes_par_jour']), $global['total']);
            self::assertSame(['brouillon' => 1, 'confirmee' => 1, 'terminee' => 0, 'annulee' => 1], $global['statuts']);
        }

        $jourVide = $dashboard->indicateurs(2, ['debut' => '2028-03-01', 'fin' => '2028-03-01']);
        self::assertSame(['2028-03-01' => 0], $jourVide['commandes_par_jour']);
        self::assertSame(0, $jourVide['total']);
    }

    public function testOrderListUsesSameUtcDateBoundsAsDashboard(): void
    {
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur,statut,date_creation) VALUES
            ('DANS-PERIODE',1,1,'terminee','2011-12-29 23:59:59'),
            ('HORS-PERIODE',1,1,'terminee','2011-12-30 00:00:00')");
        $dashboard = new DashboardCommercial($this->db, new Role($this->db));
        $periode = ['debut' => '2011-12-29', 'fin' => '2011-12-29'];
        $timezone = date_default_timezone_get();
        // Le 30 décembre 2011 a été sauté localement aux Samoa, mais existe en UTC.
        date_default_timezone_set('Pacific/Apia');
        try {
            $indicateurs = $dashboard->indicateurs(1, $periode);
            $liste = $this->commandes->liste(1, $periode + ['statut' => 'terminee']);
            self::assertSame(1, $indicateurs['statuts']['terminee']);
            self::assertSame($indicateurs['statuts']['terminee'], $liste['total']);
            self::assertSame(['DANS-PERIODE'], array_column($liste['lignes'], 'reference'));
        } finally {
            date_default_timezone_set($timezone);
        }
    }

    public function testOrdersTodayExcludeArchivesAndRespectRoleScope(): void
    {
        $this->db->exec("INSERT INTO commande(reference,id_client,id_createur,statut,date_creation,date_suppression) VALUES
            ('EMP-ACTIVE',1,1,'brouillon','2026-12-08 07:00:00',NULL),
            ('GEST-ACTIVE',1,3,'annulee','2026-12-08 07:00:00',NULL),
            ('EMP-ARCHIVEE',1,1,'annulee','2026-12-08 07:00:00','2026-12-08 08:00:00'),
            ('GEST-ARCHIVEE',1,3,'terminee','2026-12-08 07:00:00','2026-12-08 08:00:00')");
        $dashboard = new DashboardCommercial($this->db, new Role($this->db));
        $periode = ['debut' => '2026-12-08', 'fin' => '2026-12-08'];
        $maintenant = new DateTimeImmutable('2026-12-08T09:00:00Z');

        self::assertSame(1, $dashboard->indicateurs(1, $periode, $maintenant)['commandes_du_jour']);
        self::assertSame(2, $dashboard->indicateurs(2, $periode, $maintenant)['commandes_du_jour']);
        self::assertSame(2, $dashboard->indicateurs(3, $periode, $maintenant)['commandes_du_jour']);
        $this->refuse(403, fn () => $dashboard->indicateurs(0, $periode, $maintenant));
    }

    public function testDeferredStockIsIntegratedOnceWhenProductTypeReturns(): void
    {
        $p = $this->produit();
        $this->db->exec("UPDATE produit SET type='service',stock=NULL,stock_restitue=3 WHERE id_produit=$p");
        $c = new \App\Model\Commerce($this->db, new Role($this->db), new TransactionSqlite($this->db));
        $fiche = $c->trouver(\App\Model\EntiteCommerciale::Produit, $p) ?? [];
        $valeurs = [];
        foreach (\App\Model\EntiteCommerciale::Produit->champs() as $champ) {
            $valeurs[$champ] = (string) $fiche[$champ];
        }
        $valeurs['type'] = 'produit';
        $valeurs['stock'] = '5';
        $c->enregistrer(\App\Model\EntiteCommerciale::Produit, 3, $p, $valeurs, bin2hex(random_bytes(32)), 1);
        self::assertSame(8, (int) $this->db->fetchField('SELECT stock FROM produit WHERE id_produit=' . $p));
        self::assertSame(0, (int) $this->db->fetchField('SELECT stock_restitue FROM produit WHERE id_produit=' . $p));
    }

    private function creer(int $acteur = 1): int
    {
        return $this->commandes->creer($acteur, 1, bin2hex(random_bytes(32)));
    }

    private function produit(): int
    {
        return (int) $this->db->fetchField("SELECT id_produit FROM produit WHERE type='produit' LIMIT 1");
    }

    private function refuse(int $code, callable $operation): void
    {
        try {
            $operation();
            self::fail('Erreur attendue');
        } catch (DomainException $e) {
            self::assertSame($code, $e->getCode(), $e->getMessage());
        }
    }
}
