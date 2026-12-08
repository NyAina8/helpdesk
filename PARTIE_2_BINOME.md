> Mise à jour partie 2 : les écrans, transitions, mouvements, associations et indicateurs décrits comme restant à faire dans cette passation historique sont désormais implémentés. Consulter README.md, MODELE_DONNEES.md et rapport-adaptation-partie-2.txt pour l’état actuel et les réserves de recette. Les dictionnaires ci-dessous décrivent le point de départ de la partie 1.

# Partie 2 — Passation HelpDesk

## Ce qui est disponible

Clients, catégories commerciales et produits ou services ont des listes paginées, des recherches, des fiches, des formulaires, des archives restaurables et un journal. HelpDesk conserve ses tickets, son tableau de bord et ses notifications. Le nouveau rôle GESTIONNAIRE travaille sur le catalogue et traite les statuts des tickets actifs. La partie 1 fournit les tables de commande et de ligne, avec des liens de ticket facultatifs.

La migration `20261208000000_commerce.sql` est additive. Le [diagramme Mermaid](MODELE_DONNEES.md) donne les cardinalités. Pour les définitions SQL complètes, voir la [migration](migrations/20261208000000_commerce.sql).

## Dictionnaire des champs

Dates SQLite en UTC. Les champs `date_suppression` sont nullables et indiquent l’archivage. Pour les fiches commerciales, `version` commence à 1 et augmente sur les changements effectifs, l’archivage et la restauration.

| Table | Colonnes |
| --- | --- |
| `client` | `id_client`, `type`, `nom`, `prenom`, `email`, `telephone`, `adresse`, `date_creation`, `date_modification`, `date_suppression`, `version` |
| `categorie_commerciale` | `id_categorie_commerciale`, `nom`, `description`, `date_creation`, `date_modification`, `date_suppression`, `version` |
| `produit` | `id_produit`, `reference`, `nom`, `description`, `id_categorie_commerciale`, `type`, `prix_ariary`, `stock`, `actif`, `date_creation`, `date_modification`, `date_suppression`, `version` |
| `commande` | `id_commande`, `reference`, `id_client`, `id_createur`, `statut`, `date_creation`, `date_modification`, `date_suppression` |
| `ligne_commande` | `id_ligne_commande`, `id_commande`, `id_produit`, `quantite`, `prix_unitaire_ariary` |
| `journal_commercial` | `id_action`, `id_auteur`, `entite`, `id_entite`, `action`, `detail`, `date_action` |
| `soumission_commerciale` | `jeton`, `id_utilisateur`, `entite`, `id_entite` |
| `ticket` | Deux nouveaux champs nullables `id_client` et `id_commande`. Les colonnes historiques sont conservées. |

- Client de type `particulier` ou `entreprise`. Le nom ou la raison sociale est requis pour identifier la fiche et le téléphone est requis pour contacter le client. Le prénom est facultatif pour un particulier et vide pour une entreprise. L’e-mail et l’adresse peuvent être renseignés plus tard.
- Une catégorie commerciale a un nom unique (collation SQLite NOCASE) et une description facultative. Elle reste distincte de la catégorie d’un ticket. Une catégorie contenant un produit/service actif et non archivé ne peut être archivée. Déplacer, désactiver ou archiver les éléments concernés d’abord.
- Un produit/service a une référence unique insensible à la casse ASCII, normalisée en majuscules par le formulaire. `prix_ariary` est un entier de 0 à 1 000 000 000. `stock` est un entier de 0 à 1 000 000 pour un produit et `NULL` pour un service. La disponibilité est `actif = 1` et, pour un produit, `stock > 0`. Restaurer une fiche du catalogue exige une catégorie active.
- Les relations commerciales n’effacent pas en cascade les commandes et leurs lignes. La partie 1 archive les fiches plutôt que de les purger. Un ancien prix de ligne est donc toujours lisible. Le journal contient le type d’action et les noms des champs changés, sans recopier leurs anciennes valeurs personnelles.

## Commandes et stock à implémenter

- Statuts permis par SQL : `brouillon` (défaut), `confirmee`, `terminee`, `annulee`. Proposition métier : modifier seulement les brouillons actifs, exiger une commande non vide avant confirmation, puis gérer terminaison ou annulation avec journalisation. Les transitions et la visibilité des brouillons restent à définir dans les contrôleurs.
- La contrainte `CHECK` de `journal_commercial.entite` exclut actuellement `commande`. Prévoir une migration SQLite qui étend cette contrainte et préserve les entrées et l’index existants. Adapter aussi les actions autorisées aux transitions effectivement journalisées.
- Unité monétaire : 1 ariary entier. Copier le prix du catalogue dans `ligne_commande.prix_unitaire_ariary` lorsque la ligne est créée. Garder ce prix historique quand le catalogue évolue. `quantite` va de 1 à 1 000 000. Montant de ligne = quantité × prix historique. Total = somme des montants de lignes. Aucun total n’est stocké. Borner le total à la capacité entière de PHP/SQLite avant l’agrégation sur de grandes commandes.
- La partie 1 renseigne le stock sans effectuer de réservation. Dans la transaction de confirmation, relire la quantité disponible et décrémenter seulement les produits physiques sous condition de stock suffisant. Conserver alors les mouvements effectivement réalisés, ou figer le type de l’article et la quantité réellement débitée. À l’annulation, utiliser ces données historiques pour réintégrer le stock une seule fois. Le type actuel du catalogue peut avoir changé depuis la confirmation.
- `commande.id_client` et `commande.id_createur` sont obligatoires. Vérifier un client actif pour une nouvelle commande. Les FKs n’imposent pas l’existence d’au moins une ligne dans un brouillon.
- Lors d’une association à un ticket, vérifier les permissions et le client de la commande. Si ticket.id_client et ticket.id_commande sont tous deux présents, la cohérence du client doit être contrôlée dans le futur service. Les anciens tickets ont les deux champs à NULL.
- Créer les écrans et actions de commandes et lignes, compléter le tableau de bord commercial, puis écrire les tests du parcours de confirmation, annulation, droits, concurrence et cohérence du stock. Lier les tickets seulement après ces étapes.

## Routes, contrôle d’accès et composants

| Action | Routes et composants |
| --- | --- |
| Liste, détail et écriture commerciale | GET `/clients`, `/categories-commerciales`, `/produits`. Pour chaque module : GET `/{id}`, GET/POST `/nouveau`, `/{id}/modifier`, `/{id}/archiver`, `/{id}/restaurer`. Archives avec `?archives=1`. |
| Comptes | GET `/utilisateurs`, GET/POST `/utilisateurs/{id}/role`, ADMIN seulement |
| Tickets | `/tickets`, `/tickets/nouveau`, `/tickets/{id}`, `/tickets/{id}/modifier`, POST `/tickets/{id}/statut` pour ADMIN et GESTIONNAIRE. Corbeille et purge réservées à ADMIN. |

La matrice complète est dans le [README](README.md#rôles-et-règles-métier). Les rôles réels sont lus avec `Role::nom()`. Réserver l’administration des comptes à `estAdmin()`. Pour les commandes, définir des permissions métier dans le modèle de rôle avant d’écrire les routes. La proposition est EMPLOYE pour la saisie et GESTIONNAIRE/ADMIN pour la gestion, sans confondre les droits avec ceux du catalogue ou des tickets.

Réutiliser `TransactionSqlite::executer()` pour les écritures liées. Le helper prend un verrou avec BEGIN IMMEDIATE, retente jusqu’à trois fois et relaie l’exception initiale lors du rollback. Garder CSRF et authentification dans le groupe de routes. Vérifier les permissions dans le service au moment de la mutation. Lier les valeurs SQL et choisir les colonnes de tri dans une liste fermée. Préférer les formulaires Twig héritant de la mise en page commune, les confirmations avec POST/303 et Feedback, le nonce CSP existant et le catalogue de traduction partagé. Les contenus utilisateur sont échappés et ne passent pas par le traducteur.

## Mise à jour sans perte de données

Après récupération de la partie 1, vérifier le fichier SQLite effectif. Sur une ancienne base, faire d’abord une sauvegarde SQLite à nom unique, migrer une copie, comparer les tables métier et exécuter `PRAGMA integrity_check` et `PRAGMA foreign_key_check`. Lancer ensuite les migrations sur le fichier local choisi.

```bash
composer install
php -r 'if (!file_exists("app/config/config.php")) copy("app/config/config_sample.php", "app/config/config.php");'
php runway migrate
vendor/bin/phpunit
composer check
node --test tests/js/feedback.test.cjs
python3 tests/http/helpdesk_smoke.py
python3 tests/http/commerce_smoke.py
composer start
```

Les données facultatives sont dans `database/seed_test.sql` et `database/seed_commerce_demo.sql`. Les charger uniquement dans une base de démonstration migrée. Les tests commerciaux couvrent les droits, la concurrence de version, le rejet des formulaires invalides, l’idempotence, le journal, le rollback, l’archivage et les contraintes.
