<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Ticket - HelpDesk</title>
</head>
<body>

    <h1>
        <?= htmlspecialchars($ticket['titre']) ?>
    </h1>

    <p>
        <?= htmlspecialchars($ticket['description']) ?>
    </p>

    <a href="/">Retour à l'accueil</a>

</body>
</html>