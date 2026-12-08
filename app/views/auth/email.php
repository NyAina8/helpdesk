<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text'];
/**
 * @var bool $verification
 * @var string $csrf_token
 */
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($translator->language()) ?>">
<head>
    <meta charset="UTF-8">
    <title>HelpDesk</title>
</head>
<body>
    <?= $feedback_html ?? '' ?>

    <h1>HelpDesk</h1>

    <h2>
        <?= $verification
            ? $translate('Vérification de votre e-mail')
            : $translate('Mot de passe oublié') ?>
    </h2>

    <?php if (isset($message)): ?>
        <p role="status"><strong><?= htmlspecialchars($translate('Information :')) ?></strong> <?= htmlspecialchars($translate($message)) ?></p>
    <?php endif; ?>

    <form method="POST"
          action="<?= $verification
              ? '/resend-verification'
              : '/forgot-password' ?>">

        <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">

        <label for="auth-email"><?= htmlspecialchars($translate('Adresse e-mail')) ?></label>
        <input type="email" name="email" id="auth-email" required>

        <button type="submit"><?= htmlspecialchars($translate('Envoyer le lien')) ?></button>

    </form>

    <p><a href="/login"><?= htmlspecialchars($translate('Retour à la connexion')) ?></a></p>

<?php if (isset($feedback_script_url)): ?>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</body>
</html>