<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>HelpDesk</title>
</head>
<body>

    <h1>HelpDesk</h1>

    <h2>
        <?= $verification
            ? 'Vérification de votre e-mail'
            : 'Mot de passe oublié' ?>
    </h2>

    <?php if (isset($message)): ?>
        <p><?= htmlspecialchars($message) ?></p>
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

</body>
</html>