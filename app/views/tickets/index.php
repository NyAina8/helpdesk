<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text'];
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
<p><a href="/tickets/nouveau?<?= htmlspecialchars(http_build_query($parametres)) ?>"><?= htmlspecialchars($translate('Créer un ticket')) ?></a></p>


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

<h2><?= ($vueGlobale ?? $estAdmin) ? $translate('Tous les tickets') : $translate('Mes tickets') ?></h2>

<form action="/tickets" method="GET" data-search-form>

    <input type="hidden" name="page" value="1">

    <label><?= htmlspecialchars($translate('Du')) ?> <input type="date" name="debut" value="<?= htmlspecialchars($parametres['debut'] ?? '') ?>"></label>
    <label><?= htmlspecialchars($translate('Au')) ?> <input type="date" name="fin" value="<?= htmlspecialchars($parametres['fin'] ?? '') ?>"></label>
    <label><input type="checkbox" name="attention" value="1" <?= $parametres['attention'] === '1' ? 'checked' : '' ?>> <?= htmlspecialchars($translate('Priorité haute ou critique, non résolus')) ?></label>
    <p><?= htmlspecialchars($translate('Période basée sur la date de création des tickets, bornes incluses.')) ?></p>
    <label><?= htmlspecialchars($translate('Recherche :')) ?></label>

    <input type="search"
           name="recherche"
           data-search-input
           placeholder="<?= htmlspecialchars($translate('Rechercher un ticket')) ?>"
           value="<?= htmlspecialchars($parametres['recherche']) ?>">

    <br><br>

    <label><?= htmlspecialchars($translate('Catégorie :')) ?></label>

    <select name="categorie">
        <option value="0"><?= htmlspecialchars($translate('Toutes les catégories')) ?></option>

        <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id_categorie'] ?>"
                <?= $parametres['categorie'] === (int) $c['id_categorie']
                    ? 'selected' : '' ?>>

                <?= htmlspecialchars($translate($c['libelle'])) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label><?= htmlspecialchars($translate('Statut :')) ?></label>

    <select name="statut">
        <option value="0"><?= htmlspecialchars($translate('Tous les statuts')) ?></option>

        <?php foreach ($statuts as $s): ?>
            <option value="<?= (int) $s['id_statut'] ?>"
                <?= $parametres['statut'] === (int) $s['id_statut']
                    ? 'selected' : '' ?>>

                <?= htmlspecialchars($translate($s['libelle'])) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label><?= htmlspecialchars($translate('Priorité :')) ?></label>

    <select name="priorite">
        <option value="0"><?= htmlspecialchars($translate('Toutes les priorités')) ?></option>

        <?php foreach ($priorites as $p): ?>
            <option value="<?= (int) $p['id_priorite'] ?>"
                <?= $parametres['priorite'] === (int) $p['id_priorite']
                    ? 'selected' : '' ?>>

                <?= htmlspecialchars($translate($p['libelle'])) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <input type="hidden" name="tri"
           value="<?= htmlspecialchars($parametres['tri']) ?>">

    <input type="hidden" name="ordre"
           value="<?= htmlspecialchars($parametres['ordre']) ?>">

    <button type="submit"><?= htmlspecialchars($translate('Rechercher')) ?></button>

    <a href="/tickets"><?= htmlspecialchars($translate('Réinitialiser')) ?></a>

</form>

<p><?= $total ?> <?= htmlspecialchars($translate('ticket(s) trouvé(s).')) ?></p>

<?php if (empty($tickets)): ?>

    <p role="status"><?= htmlspecialchars($translate('Aucun ticket ne correspond à votre recherche.')) ?></p>
    <p><a href="/tickets"><?= htmlspecialchars($translate('Réinitialiser les filtres')) ?></a></p>

<?php else: ?>

    <div class="table-region" role="region" tabindex="0" aria-label="<?= htmlspecialchars($translate('Tableau défilant')) ?>"><table>
        <thead>
            <tr>
                <th>
                    <a href="<?= $urlTri('id') ?>">
                        ID<?= $fleche('id') ?>
                    </a>
                </th>

                <th>
                    <a href="<?= $urlTri('titre') ?>">
                        <?= htmlspecialchars($translate('Titre')) ?><?= $fleche('titre') ?>
                    </a>
                </th>

                <?php if ($vueGlobale ?? $estAdmin): ?>
                    <th>
                        <a href="<?= $urlTri('demandeur') ?>">
                            <?= htmlspecialchars($translate('Demandeur')) ?><?= $fleche('demandeur') ?>
                        </a>
                    </th>
                <?php endif; ?>

                <th>
                    <a href="<?= $urlTri('categorie') ?>">
                        <?= htmlspecialchars($translate('Catégorie')) ?><?= $fleche('categorie') ?>
                    </a>
                </th>

                <th>
                    <a href="<?= $urlTri('statut') ?>">
                        <?= htmlspecialchars($translate('Statut')) ?><?= $fleche('statut') ?>
                    </a>
                </th>

                <th>
                    <a href="<?= $urlTri('priorite') ?>">
                        <?= htmlspecialchars($translate('Priorité')) ?><?= $fleche('priorite') ?>
                    </a>
                </th>

                <th>
                    <a href="<?= $urlTri('date') ?>">
                        <?= htmlspecialchars($translate('Date')) ?><?= $fleche('date') ?>
                    </a>
                </th>

                <th><?= htmlspecialchars($translate('Action')) ?></th>
            </tr>
        </thead>

        <tbody>
            <?php foreach ($tickets as $t): ?>

                <tr>
                    <td><?= (int) $t['id_ticket'] ?></td>

                    <td><?= htmlspecialchars($t['titre']) ?></td>

                    <?php if ($vueGlobale ?? $estAdmin): ?>
                        <td>
                            <?= htmlspecialchars($t['nom']) ?>
                            <?= htmlspecialchars($t['prenom']) ?>
                        </td>
                    <?php endif; ?>

                    <td><?= htmlspecialchars($translate($t['categorie'])) ?></td>
                    <td><?= htmlspecialchars($translate($t['statut'])) ?></td>
                    <td><?= htmlspecialchars($translate($t['priorite'])) ?></td>
                    <td><?= htmlspecialchars($t['date_creation']) ?></td>

                    <td>
                        <a href="/tickets/<?= (int) $t['id_ticket'] ?>?<?= htmlspecialchars(http_build_query($parametres)) ?>">
                            <?= htmlspecialchars($translate('Voir le détail')) ?>
                        </a>
                    </td>
                </tr>

            <?php endforeach; ?>
        </tbody>
    </table></div>

    <p>
        <?= htmlspecialchars($translate('Affichage de')) ?> <?= ($page - 1) * $limite + 1 ?>
        <?= htmlspecialchars($translate('à')) ?> <?= min($page * $limite, $total) ?>
        <?= htmlspecialchars($translate('sur')) ?> <?= $total ?> <?= htmlspecialchars($translate('tickets.')) ?>
    </p>

    <?php if ($nombrePages > 1): ?>

        <nav aria-label="Pagination">

            <?php if ($page > 1): ?>
                <a href="<?= $urlListe(['page' => 1]) ?>">
                    <?= htmlspecialchars($translate('Première')) ?>
                </a>

                <a href="<?= $urlListe(['page' => $page - 1]) ?>">
                    <?= htmlspecialchars($translate('Précédente')) ?>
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
                    <?= htmlspecialchars($translate('Suivante')) ?>
                </a>

                <a href="<?= $urlListe(['page' => $nombrePages]) ?>">
                    <?= htmlspecialchars($translate('Dernière')) ?>
                </a>
            <?php endif; ?>

        </nav>

    <?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
