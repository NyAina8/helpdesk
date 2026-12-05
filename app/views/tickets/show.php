<?php require __DIR__ . '/../layouts/header.php'; ?>

<h2><?= htmlspecialchars($ticket['titre']) ?></h2>

<p><?= htmlspecialchars($ticket['description']) ?></p>

<a href="<?= htmlspecialchars($urlRetour) ?>">
    Retour à la liste des tickets
</a>

<?php require __DIR__ . '/../layouts/footer.php'; ?>