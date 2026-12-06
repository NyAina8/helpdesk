<?php
/**
 * @var bool $estAdmin
 * @var string $query
 * @var string $csrf_token
 * @var list<array<string,mixed>> $statuts
 * @var string $urlDetail
 * @var string $urlRetour
 */

/** @var array<string,mixed> $ticket */
require __DIR__ . '/../layouts/header.php';
?>

<h2>Détail du ticket #<?= (int) $ticket['id_ticket'] ?></h2>

<section>

    <h3>Informations principales</h3>

    <p>
        <strong>Titre :</strong>
        <?= htmlspecialchars($ticket['titre']) ?>
    </p>

    <p>
        <strong>Description :</strong>
    </p>

    <p>
        <?= nl2br(htmlspecialchars($ticket['description'])) ?>
    </p>

    <p>
        <strong>Date de création :</strong>
        <?= htmlspecialchars($ticket['date_creation']) ?>
    </p>

</section>

<hr>

<section>

    <h3>Informations associées</h3>

    <p>
        <strong>Demandeur :</strong>
        <?= htmlspecialchars($ticket['prenom']) ?>
        <?= htmlspecialchars($ticket['nom']) ?>
    </p>

    <p>
        <strong>Catégorie :</strong>
        <?= htmlspecialchars($ticket['categorie']) ?>
    </p>

    <p>
        <strong>Statut :</strong>
        <?= htmlspecialchars($ticket['statut']) ?>
    </p>

    <p>
        <strong>Priorité :</strong>
        <?= htmlspecialchars($ticket['priorite']) ?>
    </p>

</section>

<hr>

<section>

    <h3>Historique du ticket</h3>

    <?php if (empty($historique)): ?>

        <p role="status">Aucun historique disponible pour ce ticket.</p>

    <?php else: ?>

        <table border="1">

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Action</th>
                    <th>Description</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($historique as $h): ?>

                    <tr>
                        <td>
                            <?= htmlspecialchars($h['date_action']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($h['action']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($h['description'] ?? '') ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    <?php endif; ?>

</section>

<hr>

<section>

    <h3>Actions disponibles</h3>

    <?php if ($estAdmin): ?>

        <p><a href="/tickets/<?= (int) $ticket['id_ticket'] ?>/suppression">Mettre à la corbeille</a></p>

        <form
            action="/tickets/<?= (int) $ticket['id_ticket'] ?>/statut?<?= htmlspecialchars($query) ?>"
            method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($csrf_token) ?>">

            <label for="id_statut">
                Changer le statut :
            </label>

            <select name="id_statut" id="id_statut" required>

                <?php foreach ($statuts as $s): ?>

                    <option
                        value="<?= (int) $s['id_statut'] ?>"
                        <?= (int) $s['id_statut'] === (int) $ticket['id_statut']
                            ? 'selected' : '' ?>>

                        <?= htmlspecialchars($s['libelle']) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit">
                Enregistrer le statut
            </button>

        </form>

    <?php else: ?>

        <p>Vous pouvez consulter ce ticket et son historique.</p>

    <?php endif; ?>

    <p>
        <a href="<?= htmlspecialchars($urlDetail) ?>">
            Lien direct vers ce ticket
        </a>
    </p>

    <p>
        <a href="<?= htmlspecialchars($urlRetour) ?>">
            Retour à la liste des tickets
        </a>
    </p>

</section>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
