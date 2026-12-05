<?php require __DIR__ . '/../layouts/header.php'; ?>

<h2>Erreur 404</h2>

<p>La page demandée n'existe pas.</p>

<?php if (!empty($user)): ?>

    <a href="/">Retour à l'accueil</a>

<?php else: ?>

    <a href="/login">Retour à la connexion</a>

<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>