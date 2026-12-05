<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Accueil - HelpDesk</title>
</head>
<body>

    <h1>HelpDesk</h1>

    <h2>
        Bienvenue <?= htmlspecialchars($user['prenom']) ?>
        <?= htmlspecialchars($user['nom']) ?>
    </h2>

    <p>
        Email : <?= htmlspecialchars($user['email']) ?>
    </p>

    <form action="/logout" method="POST">
        <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">
        <button type="submit">Se déconnecter</button>
    </form>

</body>
</html>