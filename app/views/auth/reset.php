<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text'];
/**
 * @var string $csrf_token
 * @var string $token
 */
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($translator->language()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="referrer" content="no-referrer">
    <title><?= htmlspecialchars($translate('Réinitialisation - HelpDesk')) ?></title>
</head>
<body>
    <?= $feedback_html ?? '' ?>

    <h1><?= htmlspecialchars($translate('Nouveau mot de passe')) ?></h1>

    <?php if (isset($erreur)): ?>
        <p role="alert"><strong><?= htmlspecialchars($translate('Erreur :')) ?></strong>
            <?= htmlspecialchars($translate($erreur)) ?>
        </p>
    <?php endif; ?>

    <form action="/reset-password" method="POST">
        <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">

        <input type="hidden" name="token"
               value="<?= htmlspecialchars($token) ?>">

        <label for="auth-mot-de-passe"><?= htmlspecialchars($translate('Nouveau mot de passe')) ?></label>
        <input type="password" name="mot_de_passe" id="auth-mot-de-passe"
               autocomplete="new-password" required>

        <br><br>

        <label for="auth-confirmation"><?= htmlspecialchars($translate('Confirmer le mot de passe')) ?></label>
        <input type="password" name="confirmation" id="auth-confirmation"
               autocomplete="new-password" required>

        <br><br>

        <button type="submit"><?= htmlspecialchars($translate('Modifier le mot de passe')) ?></button>

    </form>

    <p><a href="/login"><?= htmlspecialchars($translate('Retour à la connexion')) ?></a></p>

<?php if (isset($feedback_script_url)): ?>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</body>
</html>