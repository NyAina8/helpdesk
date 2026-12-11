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
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars($base_url ?? '/') ?>img/helpdesk-mark.svg">
    <link rel="stylesheet" href="<?= htmlspecialchars($base_url ?? '/') ?>css/helpdesk.css">
    <meta charset="UTF-8">
    <meta name="referrer" content="no-referrer">
    <title><?= htmlspecialchars($translate('Vérification - HelpDesk')) ?></title>
</head>
<body class="auth-body">
    <a class="skip-link" href="#main-content"><?= htmlspecialchars($translate('Aller au contenu')) ?></a>
    <aside class="auth-aside" aria-label="HelpDesk">
        <a class="brand" href="<?= htmlspecialchars($base_url ?? '/') ?>login"><img src="<?= htmlspecialchars($base_url ?? '/') ?>img/helpdesk-mark.svg" width="42" height="42" alt=""><span><strong>HelpDesk</strong><small><?= htmlspecialchars($translate('Maintenance & services')) ?></small></span></a>
        <div class="auth-visual" aria-hidden="true"><img src="<?= htmlspecialchars($base_url ?? '/') ?>img/helpdesk-mark.svg" alt=""></div>
        <div><p class="auth-lead"><?= htmlspecialchars($translate('Votre activité. Vos clients. Une équipe connectée.')) ?></p><p><?= htmlspecialchars($translate('Le point de rencontre entre assistance technique et gestion commerciale.')) ?></p></div>
    </aside>
    <main class="auth-content" id="main-content" tabindex="-1">
    <nav class="auth-languages" aria-label="<?= htmlspecialchars($translate('Langue de l’application')) ?>"><a href="?<?= htmlspecialchars(http_build_query(array_merge(['token' => $token], ['lang' => 'fr']))) ?>" lang="fr">Français</a><a href="?<?= htmlspecialchars(http_build_query(array_merge(['token' => $token], ['lang' => 'en']))) ?>" lang="en">English</a></nav>
    <?= $feedback_html ?? '' ?>

    <h1><?= htmlspecialchars($translate('Vérification de votre adresse e-mail')) ?></h1>

    <form action="/verify-email" method="POST">
        <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">

        <input type="hidden" name="token"
               value="<?= htmlspecialchars($token) ?>">

        <button type="submit"><?= htmlspecialchars($translate('Confirmer mon adresse')) ?></button>

    </form>

<?php if (isset($feedback_script_url)): ?>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</main>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($base_url ?? '/') ?>js/ui.js" defer></script>
</body>
</html>