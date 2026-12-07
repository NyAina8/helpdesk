<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text'];
/**
 * @var list<array<string,mixed>> $utilisateurs
 */
 require __DIR__ . '/../layouts/header.php'; ?>

<h2><?= htmlspecialchars($translate('Liste des utilisateurs')) ?></h2>

<?php if (empty($utilisateurs)): ?>
<p role="status"><?= htmlspecialchars($translate('Aucun utilisateur à afficher.')) ?></p>
<p><a href="/"><?= htmlspecialchars($translate('Retour au tableau de bord')) ?></a></p>
<?php else: ?>
<table border="1">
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
                <td><a href="/utilisateurs/<?= (int) $u['id_utilisateur'] ?>/role"><?= htmlspecialchars($translate('Modifier le rôle')) ?></a></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>