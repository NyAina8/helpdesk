<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="referrer" content="no-referrer">
    <title>Réinitialisation - HelpDesk</title>
</head>
<body>

    <h1>Nouveau mot de passe</h1>

    <?php if (isset($erreur)): ?>
        <p style="color: red;">
            <?= htmlspecialchars($erreur) ?>
        </p>
    <?php endif; ?>

    <form action="/reset-password" method="POST">
        <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">

        <input type="hidden" name="token"
               value="<?= htmlspecialchars($token) ?>">

        <label>Nouveau mot de passe</label>
        <input type="password" name="mot_de_passe"
               autocomplete="new-password" required>

        <br><br>

        <label>Confirmer le mot de passe</label>
        <input type="password" name="confirmation"
               autocomplete="new-password" required>

        <br><br>

        <button type="submit">Modifier le mot de passe</button>

    </form>

    <p><a href="/login">Retour à la connexion</a></p>

</body>
</html>