<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text'];
/**
 * @var string $csrf_token
 */
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($translator->language()) ?>">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($translate('Connexion - HelpDesk')) ?></title>
</head>
<body>
    <?= $feedback_html ?? '' ?>

    <h1>HelpDesk</h1>
    <h2><?= htmlspecialchars($translate('Connexion')) ?></h2>

    <?php if (isset($erreur)): ?>
        <p role="alert"><strong><?= htmlspecialchars($translate('Erreur :')) ?></strong>
            <?= htmlspecialchars($translate($erreur)) ?>
        </p>
    <?php endif; ?>

    <?php if (isset($succes)): ?>
        <p role="status"><strong><?= htmlspecialchars($translate('Succès :')) ?></strong>
            <?= htmlspecialchars($translate($succes)) ?>
        </p>
    <?php endif; ?>

    <form action="/login" method="POST">
        <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">
        

        <label for="auth-email"><?= htmlspecialchars($translate('Adresse e-mail')) ?></label>
        <input type="email" name="email" id="auth-email"
               autocomplete="username" required>

        <br><br>

        <label for="auth-mot-de-passe"><?= htmlspecialchars($translate('Mot de passe')) ?></label>
        <input type="password" name="mot_de_passe" id="auth-mot-de-passe"
               autocomplete="current-password" required>

        <br><br>

        <button type="submit"><?= htmlspecialchars($translate('Se connecter')) ?></button>

    </form>

    <p><a href="/forgot-password"><?= htmlspecialchars($translate('Mot de passe oublié ?')) ?></a></p>

    <?php if (!empty($afficherVerification)): ?>
        <p>
            <a href="/verify-email">
                <?= htmlspecialchars($translate('Renvoyer le lien de vérification')) ?>
            </a>
        </p>
    <?php endif; ?>

    <p><a href="/register"><?= htmlspecialchars($translate('Créer un compte')) ?></a></p>

<?php if (isset($feedback_script_url)): ?>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</body>
</html>