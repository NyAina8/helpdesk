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
    <title><?= htmlspecialchars($translate('Connexion - HelpDesk')) ?></title>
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
    <h1><?= htmlspecialchars($translate('Connexion')) ?></h1>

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
</main>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($base_url ?? '/') ?>js/ui.js" defer></script>
</body>
</html>