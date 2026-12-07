<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text']; require __DIR__ . '/../layouts/header.php'; ?>

<h2><?= htmlspecialchars($translate('Erreur 404')) ?></h2>

<p><?= htmlspecialchars($translate('La page demandée n\'existe pas.')) ?></p>

<?php if (!empty($user)): ?>

    <a href="/"><?= htmlspecialchars($translate('Retour à l\'accueil')) ?></a>

<?php else: ?>

    <a href="/login"><?= htmlspecialchars($translate('Retour à la connexion')) ?></a>

<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>