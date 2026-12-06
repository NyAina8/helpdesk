<?php
/**
 * @var array<string,mixed> $parametres
 * @var bool $estAdmin
 * @var list<array<string,mixed>> $categories
 * @var list<array<string,mixed>> $statuts
 * @var list<array<string,mixed>> $priorites
 * @var list<array<string,mixed>> $tickets
 * @var int $total
 * @var int $page
 * @var int $limite
 * @var int $nombrePages
 */
require __DIR__ . '/../layouts/header.php'; ?>

<?php

$urlListe = function (array $modifications = []) use ($parametres): string {
    return htmlspecialchars(
        '/tickets?' . http_build_query(
            array_merge($parametres, $modifications)
        )
    );
};

$urlTri = function (string $colonne) use ($parametres, $urlListe): string {
    $ordre = $parametres['tri'] === $colonne
        && $parametres['ordre'] === 'asc'
        ? 'desc'
        : 'asc';

    return $urlListe([
        'tri' => $colonne,
        'ordre' => $ordre,
        'page' => 1
    ]);
};

$fleche = function (string $colonne) use ($parametres): string {
    if ($parametres['tri'] !== $colonne) {
        return '';
    }

    return $parametres['ordre'] === 'asc' ? ' ↑' : ' ↓';
};

?>

<h2><?= $estAdmin ? 'Tous les tickets' : 'Mes tickets' ?></h2>

<form action="/tickets" method="GET">

    <label>Du <input type="date" name="debut" value="<?= htmlspecialchars($parametres['debut'] ?? '') ?>"></label>
    <label>Au <input type="date" name="fin" value="<?= htmlspecialchars($parametres['fin'] ?? '') ?>"></label>
    <label><input type="checkbox" name="attention" value="1" <?= $parametres['attention'] === '1' ? 'checked' : '' ?>> Priorité haute ou critique, non résolus</label>
    <p>Période basée sur la date de création des tickets, bornes incluses.</p>
    <label>Recherche :</label>

    <input type="search"
           name="recherche"
           placeholder="Rechercher un ticket"
           value="<?= htmlspecialchars($parametres['recherche']) ?>">

    <br><br>

    <label>Catégorie :</label>

    <select name="categorie">
        <option value="0">Toutes les catégories</option>

        <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id_categorie'] ?>"
                <?= $parametres['categorie'] === (int) $c['id_categorie']
                    ? 'selected' : '' ?>>

                <?= htmlspecialchars($c['libelle']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label>Statut :</label>

    <select name="statut">
        <option value="0">Tous les statuts</option>

        <?php foreach ($statuts as $s): ?>
            <option value="<?= (int) $s['id_statut'] ?>"
                <?= $parametres['statut'] === (int) $s['id_statut']
                    ? 'selected' : '' ?>>

                <?= htmlspecialchars($s['libelle']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label>Priorité :</label>

    <select name="priorite">
        <option value="0">Toutes les priorités</option>

        <?php foreach ($priorites as $p): ?>
            <option value="<?= (int) $p['id_priorite'] ?>"
                <?= $parametres['priorite'] === (int) $p['id_priorite']
                    ? 'selected' : '' ?>>

                <?= htmlspecialchars($p['libelle']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <input type="hidden" name="tri"
           value="<?= htmlspecialchars($parametres['tri']) ?>">

    <input type="hidden" name="ordre"
           value="<?= htmlspecialchars($parametres['ordre']) ?>">

    <button type="submit">Rechercher</button>

    <a href="/tickets">Réinitialiser</a>

</form>

<p><?= $total ?> ticket(s) trouvé(s).</p>

<?php if (empty($tickets)): ?>

    <p role="status">Aucun ticket ne correspond à votre recherche.</p>
    <p><a href="/tickets">Réinitialiser les filtres</a></p>

<?php else: ?>

    <table border="1">
        <thead>
            <tr>
                <th>
                    <a href="<?= $urlTri('id') ?>">
                        ID<?= $fleche('id') ?>
                    </a>
                </th>

                <th>
                    <a href="<?= $urlTri('titre') ?>">
                        Titre<?= $fleche('titre') ?>
                    </a>
                </th>

                <?php if ($estAdmin): ?>
                    <th>
                        <a href="<?= $urlTri('demandeur') ?>">
                            Demandeur<?= $fleche('demandeur') ?>
                        </a>
                    </th>
                <?php endif; ?>

                <th>
                    <a href="<?= $urlTri('categorie') ?>">
                        Catégorie<?= $fleche('categorie') ?>
                    </a>
                </th>

                <th>
                    <a href="<?= $urlTri('statut') ?>">
                        Statut<?= $fleche('statut') ?>
                    </a>
                </th>

                <th>
                    <a href="<?= $urlTri('priorite') ?>">
                        Priorité<?= $fleche('priorite') ?>
                    </a>
                </th>

                <th>
                    <a href="<?= $urlTri('date') ?>">
                        Date<?= $fleche('date') ?>
                    </a>
                </th>

                <th>Action</th>
            </tr>
        </thead>

        <tbody>
            <?php foreach ($tickets as $t): ?>

                <tr>
                    <td><?= (int) $t['id_ticket'] ?></td>

                    <td><?= htmlspecialchars($t['titre']) ?></td>

                    <?php if ($estAdmin): ?>
                        <td>
                            <?= htmlspecialchars($t['nom']) ?>
                            <?= htmlspecialchars($t['prenom']) ?>
                        </td>
                    <?php endif; ?>

                    <td><?= htmlspecialchars($t['categorie']) ?></td>
                    <td><?= htmlspecialchars($t['statut']) ?></td>
                    <td><?= htmlspecialchars($t['priorite']) ?></td>
                    <td><?= htmlspecialchars($t['date_creation']) ?></td>

                    <td>
                        <a href="/tickets/<?= (int) $t['id_ticket'] ?>?<?= htmlspecialchars(http_build_query($parametres)) ?>">
                            Voir le détail
                        </a>
                    </td>
                </tr>

            <?php endforeach; ?>
        </tbody>
    </table>

    <p>
        Affichage de <?= ($page - 1) * $limite + 1 ?>
        à <?= min($page * $limite, $total) ?>
        sur <?= $total ?> tickets.
    </p>

    <?php if ($nombrePages > 1): ?>

        <nav aria-label="Pagination">

            <?php if ($page > 1): ?>
                <a href="<?= $urlListe(['page' => 1]) ?>">
                    Première
                </a>

                <a href="<?= $urlListe(['page' => $page - 1]) ?>">
                    Précédente
                </a>
            <?php endif; ?>

            <?php for (
                $i = max(1, $page - 2);
                $i <= min($nombrePages, $page + 2);
                $i++
            ): ?>

                <?php if ($i === $page): ?>
                    <strong><?= $i ?></strong>
                <?php else: ?>
                    <a href="<?= $urlListe(['page' => $i]) ?>">
                        <?= $i ?>
                    </a>
                <?php endif; ?>

            <?php endfor; ?>

            <?php if ($page < $nombrePages): ?>
                <a href="<?= $urlListe(['page' => $page + 1]) ?>">
                    Suivante
                </a>

                <a href="<?= $urlListe(['page' => $nombrePages]) ?>">
                    Dernière
                </a>
            <?php endif; ?>

        </nav>

    <?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>