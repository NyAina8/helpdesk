<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text'];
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

<h2><?= htmlspecialchars($translate('Détail du ticket #')) ?><?= (int) $ticket['id_ticket'] ?></h2>

<section>

    <h3><?= htmlspecialchars($translate('Informations principales')) ?></h3>

    <p>
        <strong><?= htmlspecialchars($translate('Titre :')) ?></strong>
        <?= htmlspecialchars($ticket['titre']) ?>
    </p>

    <p>
        <strong><?= htmlspecialchars($translate('Description :')) ?></strong>
    </p>

    <p>
        <?= nl2br(htmlspecialchars($ticket['description'])) ?>
    </p>

    <p>
        <strong><?= htmlspecialchars($translate('Date de création :')) ?></strong>
        <?= htmlspecialchars($ticket['date_creation']) ?>
    </p>

</section>

<hr>

<section>

    <h3><?= htmlspecialchars($translate('Informations associées')) ?></h3>

    <p>
        <strong><?= htmlspecialchars($translate('Demandeur :')) ?></strong>
        <?= htmlspecialchars($ticket['prenom']) ?>
        <?= htmlspecialchars($ticket['nom']) ?>
    </p>

    <p>
        <strong><?= htmlspecialchars($translate('Catégorie :')) ?></strong>
        <?= htmlspecialchars($translate($ticket['categorie'])) ?>
    </p>

    <p>
        <strong><?= htmlspecialchars($translate('Statut :')) ?></strong>
        <?= htmlspecialchars($translate($ticket['statut'])) ?>
    </p>

    <p>
        <strong><?= htmlspecialchars($translate('Priorité :')) ?></strong>
        <?= htmlspecialchars($translate($ticket['priorite'])) ?>
    </p>

</section>

<hr>

<section>

    <h3><?= htmlspecialchars($translate('Historique du ticket')) ?></h3>

    <?php if (empty($historique)): ?>

        <p role="status"><?= htmlspecialchars($translate('Aucun historique disponible pour ce ticket.')) ?></p>

    <?php else: ?>

        <div class="table-region" role="region" tabindex="0" aria-label="<?= htmlspecialchars($translate('Tableau défilant')) ?>"><table>

            <thead>
                <tr>
                    <th><?= htmlspecialchars($translate('Date')) ?></th>
                    <th><?= htmlspecialchars($translate('Action')) ?></th>
                    <th><?= htmlspecialchars($translate('Description')) ?></th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($historique as $h): ?>

                    <tr>
                        <td>
                            <?= htmlspecialchars($h['date_action']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($translate($h['action'])) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($translate($h['description'] ?? '')) ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table></div>

    <?php endif; ?>

</section>

<hr>

<section>

    <h3><?= htmlspecialchars($translate('Actions disponibles')) ?></h3>
    <?php if ($peutModifierTicket ?? ($estAdmin || $ticket['statut'] === 'Ouvert')): ?>
        <p><a href="/tickets/<?= (int) $ticket['id_ticket'] ?>/modifier?<?= htmlspecialchars($query) ?>"><?= htmlspecialchars($translate('Modifier le ticket')) ?></a></p>
    <?php endif; ?>

    <?php if ($estAdmin): ?>

        <p><a href="/tickets/<?= (int) $ticket['id_ticket'] ?>/suppression?<?= htmlspecialchars($query) ?>"><?= htmlspecialchars($translate('Mettre à la corbeille')) ?></a></p>

    <?php endif; ?>

    <?php if ($peutChangerStatut ?? $estAdmin): ?>
        <form
            action="/tickets/<?= (int) $ticket['id_ticket'] ?>/statut?<?= htmlspecialchars($query) ?>"
            method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($csrf_token) ?>">

            <label for="id_statut">
                <?= htmlspecialchars($translate('Changer le statut :')) ?>
            </label>

            <select name="id_statut" id="id_statut" required>

                <?php foreach ($statuts as $s): ?>

                    <option
                        value="<?= (int) $s['id_statut'] ?>"
                        <?= (int) $s['id_statut'] === (int) $ticket['id_statut']
                            ? 'selected' : '' ?>>

                        <?= htmlspecialchars($translate($s['libelle'])) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit">
                <?= htmlspecialchars($translate('Enregistrer le statut')) ?>
            </button>

        </form>

    <?php else: ?>

        <p><?= htmlspecialchars($translate('Vous pouvez consulter ce ticket et son historique.')) ?></p>

    <?php endif; ?>

    <p>
        <a href="<?= htmlspecialchars($urlDetail) ?>">
            <?= htmlspecialchars($translate('Lien direct vers ce ticket')) ?>
        </a>
    </p>

    <p>
        <a href="<?= htmlspecialchars($urlRetour) ?>">
            <?= htmlspecialchars($translate('Retour à la liste des tickets')) ?>
        </a>
    </p>

</section>



<?php if (!empty($liens_commerciaux)): ?>
<section><h2><?= htmlspecialchars($translate('Associations commerciales')) ?></h2>
<?php if (isset($liens_commerciaux['client'])): ?>
<p><a href="/clients/<?= (int) $liens_commerciaux['client']['id_client'] ?>"><?= htmlspecialchars($liens_commerciaux['client']['nom']) ?></a></p>
<?php endif; ?>
<?php if (isset($liens_commerciaux['commande'])): ?>
<p><a href="/commandes/<?= (int) $liens_commerciaux['commande']['id_commande'] ?>"><?= htmlspecialchars($liens_commerciaux['commande']['reference']) ?></a></p>
<?php endif; ?>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
