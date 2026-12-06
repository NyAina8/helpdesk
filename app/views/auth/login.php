<?php
/**
 * @var string $csrf_token
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Connexion - HelpDesk</title>
</head>
<body>
    <?= $feedback_html ?? '' ?>

    <h1>HelpDesk</h1>
    <h2>Connexion</h2>

    <?php if (isset($erreur)): ?>
        <p role="alert"><strong>Erreur :</strong>
            <?= htmlspecialchars($erreur) ?>
        </p>
    <?php endif; ?>

    <?php if (isset($succes)): ?>
        <p role="status"><strong>Succès :</strong>
            <?= htmlspecialchars($succes) ?>
        </p>
    <?php endif; ?>

    <form action="/login" method="POST">
        <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">
        

        <label>Adresse e-mail</label>
        <input type="email" name="email"
               autocomplete="username" required>

        <br><br>

        <label>Mot de passe</label>
        <input type="password" name="mot_de_passe"
               autocomplete="current-password" required>

        <br><br>

        <button type="submit">Se connecter</button>

    </form>

    <p><a href="/forgot-password">Mot de passe oublié ?</a></p>

    <?php if (!empty($afficherVerification)): ?>
        <p>
            <a href="/verify-email">
                Renvoyer le lien de vérification
            </a>
        </p>
    <?php endif; ?>

    <p><a href="/register">Créer un compte</a></p>

<?php if (isset($feedback_script_url)): ?>
<script src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</body>
</html>