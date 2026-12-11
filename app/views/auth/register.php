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
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars($base_url ?? '/') ?>img/helpdesk-mark.svg">
    <link rel="stylesheet" href="<?= htmlspecialchars($base_url ?? '/') ?>css/helpdesk.css">
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($translate('Inscription - HelpDesk')) ?></title>
</head>
<body class="auth-body">
    <a class="skip-link" href="#main-content"><?= htmlspecialchars($translate('Aller au contenu')) ?></a>
    <aside class="auth-aside" aria-label="HelpDesk">
        <a class="brand" href="<?= htmlspecialchars($base_url ?? '/') ?>login"><img src="<?= htmlspecialchars($base_url ?? '/') ?>img/helpdesk-mark.svg" width="42" height="42" alt=""><span><strong>HelpDesk</strong><small><?= htmlspecialchars($translate('Maintenance & services')) ?></small></span></a>
        <div class="auth-visual" aria-hidden="true"><img src="<?= htmlspecialchars($base_url ?? '/') ?>img/helpdesk-mark.svg" alt=""></div>
        <div><p class="auth-lead"><?= htmlspecialchars($translate('Votre activité. Vos clients. Une équipe connectée.')) ?></p><p><?= htmlspecialchars($translate('Le point de rencontre entre assistance technique et gestion commerciale.')) ?></p></div>
    </aside>
    <main class="auth-content" id="main-content" tabindex="-1">
    <nav class="auth-languages" aria-label="<?= htmlspecialchars($translate('Langue de l’application')) ?>"><a href="?<?= htmlspecialchars(http_build_query(array_merge(isset($token) ? ['token' => $token] : [], ['lang' => 'fr']))) ?>" lang="fr">Français</a><a href="?<?= htmlspecialchars(http_build_query(array_merge(isset($token) ? ['token' => $token] : [], ['lang' => 'en']))) ?>" lang="en">English</a></nav>
    <?= $feedback_html ?? '' ?>

    <div class="auth-wordmark">HelpDesk</div>
    <h1><?= htmlspecialchars($translate('Inscription')) ?></h1>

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
</main>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($base_url ?? '/') ?>js/ui.js" defer></script>
</body>
</html>