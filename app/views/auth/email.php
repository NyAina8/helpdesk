<?php
/**
 * @var bool $verification
 * @var string $csrf_token
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>HelpDesk</title>
</head>
<body>
    <?= $feedback_html ?? '' ?>

    <h1>HelpDesk</h1>

    <h2>
        <?= $verification
            ? 'Vérification de votre e-mail'
            : 'Mot de passe oublié' ?>
    </h2>

    <?php if (isset($message)): ?>
        <p role="status"><strong>Information :</strong> <?= htmlspecialchars($message) ?></p>
    <?php endif; ?>

    <form method="POST"
          action="<?= $verification
              ? '/resend-verification'
              : '/forgot-password' ?>">

        <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">

        <label>Adresse e-mail</label>
        <input type="email" name="email" required>

        <button type="submit">Envoyer le lien</button>

    </form>

    <p><a href="/login">Retour à la connexion</a></p>

<?php if (isset($feedback_script_url)): ?>
<script src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</body>
</html>