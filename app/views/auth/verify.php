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
    <title>Vérification - HelpDesk</title>
</head>
<body>
    <?= $feedback_html ?? '' ?>

    <h1>Vérification de votre adresse e-mail</h1>

    <form action="/verify-email" method="POST">
        <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">

        <input type="hidden" name="token"
               value="<?= htmlspecialchars($token) ?>">

        <button type="submit">Confirmer mon adresse</button>

    </form>

<?php if (isset($feedback_script_url)): ?>
<script src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</body>
</html>