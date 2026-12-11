<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text'];
$ui_base_url = $base_url ?? '/';
$ui_admin = $estAdmin ?? false;
$ui_manager = $ui_admin || ($role_courant ?? '') === 'GESTIONNAIRE';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($translator->language()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(isset($ticket) ? ($titre ?? 'HelpDesk') : $translate($titre ?? 'HelpDesk')) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars($ui_base_url) ?>img/helpdesk-mark.svg">
    <link rel="stylesheet" href="<?= htmlspecialchars($ui_base_url) ?>css/helpdesk.css">
</head>
<body class="app-body">
<a class="skip-link" href="#main-content"><?= htmlspecialchars($translate('Aller au contenu')) ?></a>
<header class="app-header">
    <a class="brand" href="<?= htmlspecialchars($ui_base_url) ?>"><img src="<?= htmlspecialchars($ui_base_url) ?>img/helpdesk-mark.svg" width="42" height="42" alt=""><span><strong>HelpDesk</strong><small><?= htmlspecialchars($translate('Maintenance & services')) ?></small></span></a>
    <details class="navigation-menu" open><summary><?= htmlspecialchars($translate('Menu de navigation')) ?></summary>
    <nav class="app-nav" aria-label="<?= htmlspecialchars($translate('Navigation principale')) ?>">
    <?php if (!empty($user)): ?>
        <a href="<?= htmlspecialchars($ui_base_url) ?>"><span class="nav-icon" aria-hidden="true">▦</span><?= htmlspecialchars($translate('Tableau de bord')) ?></a>
        <p class="nav-heading"><?= htmlspecialchars($translate('Gestion commerciale')) ?></p>
        <?php foreach (['clients' => ['◎', 'Clients'], 'produits' => ['◇', 'Produits et services'], 'commandes' => ['≡', 'Commandes'], 'categories-commerciales' => ['⊞', 'Catégories commerciales']] as $route => $item): ?>
        <a href="<?= htmlspecialchars($ui_base_url . $route) ?>"><span class="nav-icon" aria-hidden="true"><?= $item[0] ?></span><?= htmlspecialchars($translate($item[1])) ?></a>
        <?php endforeach; ?>
        <p class="nav-heading"><?= htmlspecialchars($translate('Assistance')) ?></p>
        <a href="<?= htmlspecialchars($ui_base_url) ?>tickets"><span class="nav-icon" aria-hidden="true">▤</span><?= htmlspecialchars($translate('Tickets')) ?></a>
        <a href="<?= htmlspecialchars($ui_base_url) ?>tickets/nouveau"><span class="nav-icon" aria-hidden="true">＋</span><?= htmlspecialchars($translate('Créer un ticket')) ?></a>
        <a href="<?= htmlspecialchars($ui_base_url) ?>notifications"><span class="nav-icon" aria-hidden="true">◉</span><?= htmlspecialchars($translate('Notifications')) ?> (<?= (int) ($unread_notifications ?? 0) ?>)</a>
        <?php if ($ui_manager): ?>
        <p class="nav-heading"><?= htmlspecialchars($translate('Supervision')) ?></p>
        <a href="<?= htmlspecialchars($ui_base_url) ?>journal-commercial"><span class="nav-icon" aria-hidden="true">↗</span><?= htmlspecialchars($translate('Journal commercial')) ?></a>
        <?php endif; ?>
        <?php if ($ui_admin): ?>
        <p class="nav-heading"><?= htmlspecialchars($translate('Administration')) ?></p>
        <?php foreach (['utilisateurs' => 'Utilisateurs', 'corbeille' => 'Corbeille', 'journal-suppressions' => 'Journal des suppressions', 'admin/journal' => 'Journal des actions sensibles'] as $route => $label): ?>
        <a href="<?= htmlspecialchars($ui_base_url . $route) ?>"><span class="nav-icon" aria-hidden="true">▣</span><?= htmlspecialchars($translate($label)) ?></a>
        <?php endforeach; ?>
        <?php endif; ?>
        <p class="nav-heading"><?= htmlspecialchars($translate('Mon espace')) ?></p>
        <a href="<?= htmlspecialchars($ui_base_url) ?>profil"><span class="nav-icon" aria-hidden="true">○</span><?= htmlspecialchars($translate('Profil et paramètres')) ?></a>
    <?php else: ?>
        <a href="<?= htmlspecialchars($ui_base_url) ?>login"><?= htmlspecialchars($translate('Connexion')) ?></a>
        <a href="<?= htmlspecialchars($ui_base_url) ?>register"><?= htmlspecialchars($translate('Inscription')) ?></a>
    <?php endif; ?>
    </nav>
    <?php if (!empty($user)): ?>
    <form class="session-actions" action="<?= htmlspecialchars($ui_base_url) ?>logout" method="POST">
        <p><?= htmlspecialchars($user['prenom'] ?? '') ?> <?= htmlspecialchars($user['nom'] ?? '') ?><br><?= htmlspecialchars($translate($ui_admin ? 'Administrateur' : ($ui_manager ? 'Gestionnaire' : 'Employé'))) ?></p>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
        <button type="submit"><?= htmlspecialchars($translate('Se déconnecter')) ?></button>
    </form>
    <?php endif; ?>
    </details>
</header>
<main class="app-main" id="main-content" tabindex="-1">
    <div class="workspace-bar"><p>HelpDesk / <?= htmlspecialchars($translate('Espace de travail')) ?></p><a href="<?= htmlspecialchars($ui_base_url) ?>profil"><?= htmlspecialchars($translate('Mon espace')) ?> ↗</a></div>
    <?= $feedback_html ?? '' ?>
    <?php if (!empty($filAriane)): ?>
    <nav aria-label="<?= htmlspecialchars($translate('Fil d\'Ariane')) ?>">
        <?php foreach ($filAriane as $element): ?>
            <?php if (!empty($element['url'])): ?><a href="<?= htmlspecialchars($element['url']) ?>"><?php endif; ?>
            <?= htmlspecialchars(($element['nom'] ?? '') === ($titre ?? null) && isset($ticket) ? $element['nom'] : $translate($element['nom'])) ?>
            <?php if (!empty($element['url'])): ?></a> &gt;<?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <h1><?= htmlspecialchars(isset($ticket) ? ($titre ?? 'HelpDesk') : $translate($titre ?? 'HelpDesk')) ?></h1>
