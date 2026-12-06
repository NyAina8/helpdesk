<?php
/**
 * @var list<array<string,mixed>> $utilisateurs
 */
 require __DIR__ . '/../layouts/header.php'; ?>

<h2>Liste des utilisateurs</h2>

<?php if (empty($utilisateurs)): ?>
<p role="status">Aucun utilisateur à afficher.</p>
<p><a href="/">Retour au tableau de bord</a></p>
<?php else: ?>
<table border="1">
    <thead>
        <tr>
            <th>ID</th>
            <th>Nom</th>
            <th>Prénom</th>
            <th>Email</th>
            <th>Rôle</th>
        </tr>
    </thead>

    <tbody>
        <?php foreach ($utilisateurs as $u): ?>
            <tr>
                <td><?= (int) $u['id_utilisateur'] ?></td>
                <td><?= htmlspecialchars($u['nom']) ?></td>
                <td><?= htmlspecialchars($u['prenom']) ?></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td><?= htmlspecialchars($u['role']) ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>