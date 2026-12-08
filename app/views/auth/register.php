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
    <title><?= htmlspecialchars($translate('Inscription - HelpDesk')) ?></title>
</head>
<body>
    <?= $feedback_html ?? '' ?>

    <h1>HelpDesk</h1>
    <h2><?= htmlspecialchars($translate('Inscription')) ?></h2>

    <?php if (!empty($erreurs)): ?>
        <p><strong><?= htmlspecialchars($translate('Erreur : vérifiez les informations saisies.')) ?></strong></p>
        <ul role="alert">
            <?php foreach ($erreurs as $erreur): ?>
                <li><?= htmlspecialchars($translate($erreur)) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form action="/register" method="POST">
         <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">

        <label for="auth-nom"><?= htmlspecialchars($translate('Nom')) ?></label>
        <input type="text" name="nom" id="auth-nom"
               value="<?= htmlspecialchars($nom ?? '') ?>" required>

        <br><br>

        <label for="auth-prenom"><?= htmlspecialchars($translate('Prénom')) ?></label>
        <input type="text" name="prenom" id="auth-prenom"
               value="<?= htmlspecialchars($prenom ?? '') ?>" required>

        <br><br>

        <label for="auth-email"><?= htmlspecialchars($translate('Adresse e-mail')) ?></label>
        <input type="email" name="email" id="auth-email"
               value="<?= htmlspecialchars($email ?? '') ?>" required>

        <br><br>

        <label for="auth-mot-de-passe"><?= htmlspecialchars($translate('Mot de passe')) ?></label>
        <input type="password" name="mot_de_passe" id="auth-mot-de-passe" required>

        <br><br>

        <label for="auth-confirmation"><?= htmlspecialchars($translate('Confirmer le mot de passe')) ?></label>
        <input type="password" name="confirmation" id="auth-confirmation" required>

        <br><br>

        <button type="submit"><?= htmlspecialchars($translate('S\'inscrire')) ?></button>

    </form>

    <p>
        <?= htmlspecialchars($translate('Déjà un compte ?')) ?>
        <a href="/login"><?= htmlspecialchars($translate('Se connecter')) ?></a>
    </p>

<?php if (isset($feedback_script_url)): ?>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</body>
</html>