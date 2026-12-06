<?php
/**
 * @var bool $estAdmin
 * @var string $csrf_token
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($titre ?? 'HelpDesk') ?></title>
</head>
<body>

    <h1>HelpDesk</h1>
    <?= $feedback_html ?? '' ?>

    <?php if (!empty($user)): ?>

        <nav>
            <a href="/">Tableau de bord</a> |
            <a href="/profil">Profil et paramètres</a> |

            <a href="<?= htmlspecialchars($urlRetour ?? '/tickets') ?>">
                <?= $estAdmin ? 'Tous les tickets' : 'Mes tickets' ?>
            </a>

            <?php if ($estAdmin): ?>
                | <a href="/utilisateurs">Utilisateurs</a>
                | <a href="/corbeille">Corbeille</a>
                | <a href="/journal-suppressions">Journal des suppressions</a>
            <?php endif; ?>
        </nav>

        <p>
            Connecté en tant que :
            <?= htmlspecialchars($user['prenom']) ?>
            <?= htmlspecialchars($user['nom']) ?>
            (<?= $estAdmin ? 'Administrateur' : 'Employé' ?>)
        </p>

        <form action="/logout" method="POST">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($csrf_token) ?>">

            <button type="submit">Se déconnecter</button>
        </form>

    <?php else: ?>

        <nav>
            <a href="/login">Connexion</a> |
            <a href="/register">Inscription</a>
        </nav>

    <?php endif; ?>

    <hr>

    <?php if (!empty($filAriane)): ?>
        <nav aria-label="Fil d'Ariane">
            <?php foreach ($filAriane as $element): ?>

                <?php if (!empty($element['url'])): ?>
                    <a href="<?= htmlspecialchars($element['url']) ?>">
                        <?= htmlspecialchars($element['nom']) ?>
                    </a> &gt;
                <?php else: ?>
                    <?= htmlspecialchars($element['nom']) ?>
                <?php endif; ?>

            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
