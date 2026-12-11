<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text'];
$page = (int) ($page ?? 1);
$nombrePages = (int) ($nombrePages ?? 1);
$total = (int) ($total ?? 0);
$urlListe = (string) ($urlListe ?? '/utilisateurs');
/**
 * @var list<array<string,mixed>> $utilisateurs
 */
 require __DIR__ . '/../layouts/header.php'; ?>

<h2><?= htmlspecialchars($translate('Liste des utilisateurs')) ?></h2>

<?php if (empty($utilisateurs)): ?>
<p role="status"><?= htmlspecialchars($translate('Aucun utilisateur à afficher.')) ?></p>
<p><a href="/"><?= htmlspecialchars($translate('Retour au tableau de bord')) ?></a></p>
<?php else: ?>
<div class="table-region" role="region" tabindex="0" aria-label="<?= htmlspecialchars($translate('Tableau défilant')) ?>"><table>
    <thead>
        <tr>
            <th>ID</th>
            <th><?= htmlspecialchars($translate('Nom')) ?></th>
            <th><?= htmlspecialchars($translate('Prénom')) ?></th>
            <th>Email</th>
            <th><?= htmlspecialchars($translate('Rôle')) ?></th>
            <th><?= htmlspecialchars($translate('Actions')) ?></th>
        </tr>
    </thead>

    <tbody>
        <?php foreach ($utilisateurs as $u): ?>
            <tr>
                <td><?= (int) $u['id_utilisateur'] ?></td>
                <td><?= htmlspecialchars($u['nom']) ?></td>
                <td><?= htmlspecialchars($u['prenom']) ?></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td><?= htmlspecialchars($translate($u['role'])) ?></td>
                <td><a href="<?= htmlspecialchars($urlListe) ?>/<?= (int) $u['id_utilisateur'] ?>/role?page=<?= (int) $page ?>"><?= htmlspecialchars($translate('Modifier le rôle')) ?></a></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>

<p><?= (int) $total ?> <?= htmlspecialchars($translate('utilisateur(s).')) ?></p>
<?php if ($nombrePages > 1): ?>
<nav aria-label="<?= htmlspecialchars($translate('Pagination')) ?>">
    <?php if ($page > 1): ?>
        <a href="<?= htmlspecialchars($urlListe) ?>?page=<?= (int) ($page - 1) ?>"><?= htmlspecialchars($translate('Page précédente')) ?></a>
    <?php endif; ?>
    <span><?= htmlspecialchars($translate('Page')) ?> <?= (int) $page ?> / <?= (int) $nombrePages ?></span>
    <?php if ($page < $nombrePages): ?>
        <a href="<?= htmlspecialchars($urlListe) ?>?page=<?= (int) ($page + 1) ?>"><?= htmlspecialchars($translate('Page suivante')) ?></a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>