<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text'];
/**
 * @var bool $estAdmin
 * @var string $csrf_token
 */
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($translator->language()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(isset($ticket) ? ($titre ?? 'HelpDesk') : $translate($titre ?? 'HelpDesk')) ?></title>
</head>
<body>

    <h1>HelpDesk</h1>
    <?= $feedback_html ?? '' ?>

    <?php if (!empty($user)): ?>

        <nav>
            <a href="/"><?= htmlspecialchars($translate('Tableau de bord')) ?></a> |
            <a href="/commandes"><?= htmlspecialchars($translate('Commandes')) ?></a> |
            <a href="/clients"><?= htmlspecialchars($translate('Clients')) ?></a> |
            <a href="/categories-commerciales"><?= htmlspecialchars($translate('Catégories commerciales')) ?></a> |
            <a href="/produits"><?= htmlspecialchars($translate('Produits et services')) ?></a> |
            <a href="/profil"><?= htmlspecialchars($translate('Profil et paramètres')) ?></a> |

            <a href="<?= htmlspecialchars($urlRetour ?? '/tickets') ?>">
                <?= ($estAdmin || ($role_courant ?? null) === 'GESTIONNAIRE') ? $translate('Tous les tickets') : $translate('Mes tickets') ?>
            </a>

            | <a href="/tickets/nouveau"><?= htmlspecialchars($translate('Créer un ticket')) ?></a>
            | <a href="/notifications"><?= htmlspecialchars($translate('Notifications')) ?> (<?= (int) ($unread_notifications ?? 0) ?>)</a>
            <?php if ($estAdmin || ($role_courant ?? '') === 'GESTIONNAIRE'): ?>
                | <a href="/journal-commercial"><?= htmlspecialchars($translate('Journal commercial')) ?></a>
            <?php endif; ?>
            <?php if ($estAdmin): ?>
                | <a href="/utilisateurs"><?= htmlspecialchars($translate('Utilisateurs')) ?></a>
                | <a href="/corbeille"><?= htmlspecialchars($translate('Corbeille')) ?></a>
                | <a href="/journal-suppressions"><?= htmlspecialchars($translate('Journal des suppressions')) ?></a>
                | <a href="/admin/journal"><?= htmlspecialchars($translate('Journal des actions sensibles')) ?></a>
            <?php endif; ?>
        </nav>

        <p>
            <?= htmlspecialchars($translate('Connecté en tant que :')) ?>
            <?= htmlspecialchars($user['prenom']) ?>
            <?= htmlspecialchars($user['nom']) ?>
            (<?= $estAdmin ? $translate('Administrateur') : (($role_courant ?? null) === 'GESTIONNAIRE' ? $translate('Gestionnaire') : $translate('Employé')) ?>)
        </p>

        <form action="/logout" method="POST">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($csrf_token) ?>">

            <button type="submit"><?= htmlspecialchars($translate('Se déconnecter')) ?></button>
        </form>

    <?php else: ?>

        <nav>
            <a href="/login"><?= htmlspecialchars($translate('Connexion')) ?></a> |
            <a href="/register"><?= htmlspecialchars($translate('Inscription')) ?></a>
        </nav>

    <?php endif; ?>

    <hr>

    <?php if (!empty($filAriane)): ?>
        <nav aria-label="<?= htmlspecialchars($translate('Fil d\'Ariane')) ?>">
            <?php foreach ($filAriane as $element): ?>

                <?php if (!empty($element['url'])): ?>
                    <a href="<?= htmlspecialchars($element['url']) ?>">
                        <?= htmlspecialchars(($element['nom'] ?? '') === ($titre ?? null) && isset($ticket) ? $element['nom'] : $translate($element['nom'])) ?>
                    </a> &gt;
                <?php else: ?>
                    <?= htmlspecialchars(($element['nom'] ?? '') === ($titre ?? null) && isset($ticket) ? $element['nom'] : $translate($element['nom'])) ?>
                <?php endif; ?>

            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
