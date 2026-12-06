<?php
/**
 * @var string $csrf_token
 * @var string $token
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="referrer" content="no-referrer">
    <title>Réinitialisation - HelpDesk</title>
</head>
<body>
    <?= $feedback_html ?? '' ?>

    <h1>Nouveau mot de passe</h1>

    <?php if (isset($erreur)): ?>
        <p role="alert"><strong>Erreur :</strong>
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

<?php if (isset($feedback_script_url)): ?>
<script src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</body>
</html>