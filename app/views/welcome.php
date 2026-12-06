<?php
/**
 * @var array<string,mixed> $user
 * @var bool $estAdmin
 */
 require __DIR__ . '/layouts/header.php'; ?>

<h2>
    Bienvenue <?= htmlspecialchars($user['prenom']) ?>
    <?= htmlspecialchars($user['nom']) ?>
</h2>

<p>Bienvenue dans votre espace d'assistance informatique.</p>

<?php if ($estAdmin): ?>

    <p>Vous pouvez consulter tous les tickets et les utilisateurs.</p>

<?php else: ?>

    <p>Vous pouvez consulter vos tickets d'assistance.</p>

<?php endif; ?>

<?php require __DIR__ . '/layouts/footer.php'; ?>