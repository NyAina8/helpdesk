<?php
/**
 * @var string $csrf_token
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Inscription - HelpDesk</title>
</head>
<body>
    <?= $feedback_html ?? '' ?>

    <h1>HelpDesk</h1>
    <h2>Inscription</h2>

    <?php if (!empty($erreurs)): ?>
        <p><strong>Erreur : vérifiez les informations saisies.</strong></p>
        <ul role="alert">
            <?php foreach ($erreurs as $erreur): ?>
                <li><?= htmlspecialchars($erreur) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form action="/register" method="POST">
         <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($csrf_token) ?>">

        <label>Nom</label>
        <input type="text" name="nom"
               value="<?= htmlspecialchars($nom ?? '') ?>" required>

        <br><br>

        <label>Prénom</label>
        <input type="text" name="prenom"
               value="<?= htmlspecialchars($prenom ?? '') ?>" required>

        <br><br>

        <label>Adresse e-mail</label>
        <input type="email" name="email"
               value="<?= htmlspecialchars($email ?? '') ?>" required>

        <br><br>

        <label>Mot de passe</label>
        <input type="password" name="mot_de_passe" required>

        <br><br>

        <label>Confirmer le mot de passe</label>
        <input type="password" name="confirmation" required>

        <br><br>

        <button type="submit">S'inscrire</button>

    </form>

    <p>
        Déjà un compte ?
        <a href="/login">Se connecter</a>
    </p>

<?php if (isset($feedback_script_url)): ?>
<script src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
</body>
</html>