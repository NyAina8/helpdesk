# Note de recherche — HelpDesk

## Présentation du projet

- Membre 1 : NyAina8 — ETU 3897
- Membre 2 : Fitahiana-good — ETU 4087
- Projet : HelpDesk
- Contexte : Gestion commerciale et assistance technique pour une entreprise de maintenance informatique.
- Dépôt Git : https://github.com/NyAina8/helpdesk

# 1. Authentification

### Comment stocker un mot de passe en sécurité ?

Un mot de passe ne doit jamais être enregistré en clair dans la base de données.
Il doit être haché avec un algorithme adapté et un sel.
Dans notre projet, nous utilisons password_hash() pour enregistrer les mots de passe
et password_verify() pour les vérifier lors de la connexion.

Source : https://www.php.net/manual/fr/function.password-hash.php
Source : https://www.php.net/manual/fr/function.password-verify.php

### Session ou jeton : quelle différence ?

Une session permet de conserver les informations de connexion côté serveur,
avec un identifiant généralement transmis par un cookie.
Un jeton peut représenter une autorisation ou permettre une action précise.
Dans notre projet, nous utilisons les sessions pour maintenir la connexion.

Source : https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html

# 2. Autorisation

### Authentification et autorisation : quelle différence ?

L'authentification permet de vérifier l'identité d'un utilisateur.
L'autorisation détermine les ressources et les actions auxquelles il a accès.
Dans HelpDesk, les permissions dépendent du rôle et parfois du propriétaire
de la ressource, notamment pour les tickets et les commandes.

Source : https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html

### Où vérifier les droits ?

Les droits doivent être vérifiés côté serveur pour chaque requête protégée.
Masquer un bouton dans l'interface ne suffit pas à empêcher une action interdite.
Nous utilisons des middlewares et des contrôles dans les contrôleurs et services
pour vérifier les permissions avant d'autoriser une action.

Source : https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html

# 3. Navigation

### Que désigne une route ?

Une route associe une adresse URL et une méthode HTTP à un traitement.
Elle permet de déterminer quelle fonction ou quel contrôleur doit être exécuté.
Dans notre projet, les routes FlightPHP sont principalement définies
dans le fichier app/config/routes.php.

Source : https://docs.flightphp.com/fr/v3/learn/routing

### Comment traiter une adresse inexistante ?

Lorsqu'une adresse demandée ne correspond à aucune ressource,
le serveur doit retourner un code HTTP 404.
Une page d'erreur compréhensible doit permettre à l'utilisateur
de revenir vers une page existante.

Source : https://docs.flightphp.com/en/v3/learn/extending

# 4. Liste

### Pagination côté client ou côté serveur ?

La pagination côté client charge les données avant de les répartir en pages.
La pagination côté serveur récupère uniquement les lignes nécessaires à une page.
Nous avons choisi la pagination côté serveur pour limiter la quantité de données
transmises et éviter de charger l'ensemble des enregistrements en mémoire.

Source : https://www.sqlite.org/lang_select.html

### Comment trier et filtrer sans tout charger ?

Le filtrage peut être réalisé directement dans la requête SQL avec WHERE.
ORDER BY permet de trier les résultats et LIMIT/OFFSET de les paginer.
Les paramètres sont validés côté serveur avant l'exécution de la requête.
Nous utilisons cette méthode dans les listes de notre application.

Source : https://www.sqlite.org/lang_select.html

# 5. Détail

### En quoi consiste le problème N+1 ?

Le problème N+1 apparaît lorsqu'une première requête récupère une liste,
puis qu'une requête supplémentaire est exécutée pour chaque élément.
Cela augmente inutilement le nombre de requêtes vers la base de données.
Les jointures SQL et le chargement groupé permettent de limiter ce problème.

Source : https://www.sqlite.org/lang_select.html

### Comment réagir à un identifiant inexistant ?

Le serveur doit vérifier que l'identifiant demandé correspond à une donnée existante.
Si aucune donnée ne correspond, il doit retourner une réponse HTTP 404.
Les permissions doivent également être vérifiées avant d'afficher la ressource.
Une erreur technique de la base ne doit pas être affichée à l'utilisateur.

Source : https://docs.flightphp.com/fr/v3/learn/routing

# 6. Formulaire

### Où valider les données ?

La validation côté client améliore l'expérience utilisateur en signalant rapidement
les erreurs de saisie, mais elle peut être contournée.
La validation côté serveur est donc obligatoire avant tout enregistrement.
Notre application vérifie également les contraintes métier et les permissions.

Source : https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html

### Comment éviter le double envoi ?

Le bouton de validation peut être temporairement désactivé après la soumission.
Un jeton unique enregistré côté serveur permet aussi de reconnaître un envoi répété.
Une redirection après une requête POST évite de renvoyer le formulaire
lors du rafraîchissement de la page.

Source : https://developer.mozilla.org/fr/docs/Web/HTTP/Reference/Status/303

# 7. Suppression

### Suppression logique ou définitive ?

La suppression logique marque une donnée comme supprimée sans effacer sa ligne.
Elle permet de conserver l'historique et de restaurer les données.
La suppression définitive retire réellement la donnée de la base.
Dans notre projet, nous privilégions l'archivage des données commerciales.

Source : https://www.sqlite.org/lang_update.html
Source : https://www.sqlite.org/lang_delete.html

### Que devient une donnée liée ?

Les clés étrangères permettent de contrôler les relations entre les tables.
Une suppression peut être bloquée, propagée ou entraîner la mise à NULL
d'une référence, selon les contraintes définies.
Nous privilégions la conservation des relations commerciales et de leur historique.

Source : https://www.sqlite.org/foreignkeys.html

# 8. Tableau de bord

### Quels indicateurs pour ce métier ?

Pour une entreprise de maintenance informatique, les indicateurs doivent
permettre de suivre les ventes, les stocks et les demandes d'assistance.
Nous avons retenu les commandes du jour, les commandes en attente,
le montant des commandes terminées, les ruptures de stock et les statuts des tickets.
Ces informations facilitent le suivi de l'activité de l'entreprise.

Source : https://service-manual.ons.gov.uk/data-visualisation/chart-types/choosing-a-chart-type

### Quel graphique pour quelle donnée ?

Un graphique en barres permet de comparer des quantités entre plusieurs catégories.
Un graphique en courbe permet de visualiser une évolution dans le temps.
Dans HelpDesk, nous utilisons les barres pour comparer les statuts des commandes
et une courbe pour représenter l'évolution du nombre de commandes.

Source : https://service-manual.ons.gov.uk/data-visualisation/chart-types/bar-charts
Source : https://service-manual.ons.gov.uk/data-visualisation/chart-types/line-chart

# 9. Profil et paramètres

### Quelles modifications demandent une vérification supplémentaire ?

Les modifications sensibles, comme le changement de mot de passe ou d'adresse
e-mail, nécessitent une nouvelle vérification de l'identité de l'utilisateur.
Nous demandons le mot de passe actuel pour ces opérations sensibles.
Le changement d'adresse e-mail nécessite également la confirmation de la nouvelle adresse.
La modification des rôles reste réservée à l'administrateur.

Source : https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html

# 10. Retour utilisateur

### Quels états prévoir pour chaque écran ?

Une interface doit prévoir les états normal, chargement, succès, erreur et vide,
selon les opérations disponibles sur chaque écran.
Ces états permettent à l'utilisateur de comprendre le résultat de ses actions.
Dans notre projet, nous utilisons des messages et des indicateurs de chargement.

Source : https://www.w3.org/TR/WCAG22/#status-messages

### Comment présenter une erreur sans détail technique ?

Un message d'erreur doit être clair et expliquer comment résoudre le problème.
Les informations techniques, comme les exceptions et les requêtes SQL,
doivent être conservées dans les journaux plutôt qu'affichées à l'utilisateur.
Nous utilisons des messages adaptés aux erreurs de validation et aux accès interdits.

Source : https://cheatsheetseries.owasp.org/cheatsheets/Error_Handling_Cheat_Sheet.html
Source : https://design-system.service.gov.uk/components/error-summary/

# 11. Design d'interface

## Comprendre l'utilisateur

### Que désigne un persona ?

Un persona est une représentation fictive d'un groupe d'utilisateurs,
construite à partir de leurs besoins, objectifs et comportements.
Dans notre projet, un persona pourrait être un employé chargé de saisir
les commandes et recherchant une interface simple et rapide.

Source : https://www.nngroup.com/articles/persona/

### Que désigne un parcours utilisateur ?

Un parcours utilisateur représente les étapes suivies par une personne
pour atteindre un objectif dans une application.
Dans HelpDesk, un exemple est la connexion, la sélection d'un client,
la création d'une commande, l'ajout des produits et la confirmation.

Source : https://www.nngroup.com/articles/journey-mapping-101/

## Structurer l'information

### Comment organiser un menu ?

Un menu doit regrouper les fonctionnalités de manière logique,
avec des intitulés courts et compréhensibles.
Les fonctionnalités importantes doivent être facilement accessibles.
Dans HelpDesk, les éléments du menu sont également adaptés aux rôles.

Source : https://www.nngroup.com/articles/menu-design/

### Que montre un tri par cartes ?

Le tri par cartes consiste à demander aux utilisateurs de regrouper
des fonctionnalités ou des informations selon leur propre logique.
Cette méthode permet de comprendre comment ils organisent mentalement
les contenus et aide à construire une navigation intuitive.

Source : https://www.nngroup.com/articles/card-sorting-definition/

## Identité visuelle

### Que contient une charte graphique ?

Une charte graphique définit les règles de l'identité visuelle d'un projet.
Elle contient notamment le logo, les couleurs, les polices, les icônes
et les règles d'utilisation des éléments graphiques.
Elle garantit une apparence cohérente entre les différents écrans.

Source : https://www.figma.com/using-the-figma-brand/
Source : https://design-system.service.gov.uk/styles/

## Mise en forme

### Grille, échelle d'espacement, hiérarchie typographique : quelles pratiques courantes ?

Une grille permet d'aligner les éléments et de structurer les écrans.
Une échelle d'espacement commune assure une séparation cohérente
entre les composants.
La hiérarchie typographique distingue les titres, sous-titres et textes
afin de faciliter la lecture et la compréhension des informations.

Source : https://design-system.service.gov.uk/styles/layout/
Source : https://design-system.service.gov.uk/styles/spacing/
Source : https://design-system.service.gov.uk/styles/type-scale/

## Couleur et accessibilité

### Quel contraste minimal recommandé ?

Les recommandations WCAG 2.2 de niveau AA imposent un rapport de contraste
minimal de 4,5:1 pour le texte normal et de 3:1 pour les grands textes.
Un contraste suffisant améliore la lisibilité des informations.
Ces valeurs serviront de référence pour la charte graphique de HelpDesk.

Source : https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html

### Quelle taille pour une zone tactile ?

Selon WCAG 2.2, le critère 2.5.8 de niveau AA recommande une zone interactive
d'au moins 24 × 24 pixels CSS, sous réserve des exceptions prévues.
Une taille de 44 × 44 pixels CSS correspond au critère renforcé de niveau AAA.
Nous privilégierons des zones suffisamment grandes pour faciliter
l'utilisation des boutons sur téléphone.

Source : https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html
Source : https://www.w3.org/WAI/WCAG22/Understanding/target-size-enhanced.html

## Composants cohérents

### Que désigne un design system ?

Un design system est un ensemble de règles, de composants réutilisables
et de recommandations permettant de construire une interface cohérente.
Il comprend notamment les boutons, formulaires, tableaux et couleurs.
Il facilite la maintenance et évite les différences visuelles entre les pages.

Source : https://design-system.service.gov.uk/

## Retour visuel et états

### Quels états faut-il dessiner pour un composant ?

Un composant interactif doit prévoir les états normal, survolé, actif,
focus et désactivé, selon son utilisation.
Les composants concernés doivent aussi prévoir les états de chargement,
de succès et d'erreur.
Ces états permettent à l'utilisateur de comprendre les actions disponibles.

Source : https://design-system.service.gov.uk/components/button/
Source : https://www.w3.org/TR/WCAG22/

## Prototyper et tester

### Quels outils de maquette existent ?

Des outils comme Figma, Penpot et Balsamiq permettent de concevoir
des maquettes d'interfaces avant leur développement.
Figma permet également de créer des prototypes interactifs
et de travailler à plusieurs sur une même interface.

Source : https://www.figma.com/prototyping/
Source : https://penpot.app/
Source : https://balsamiq.com/

### Comment mener un test avec peu d'utilisateurs ?

Il faut sélectionner des personnes représentatives des futurs utilisateurs
et leur demander de réaliser des tâches précises sans les guider.
On observe leurs difficultés, leurs erreurs et leurs remarques.
Selon Nielsen Norman Group, cinq participants peuvent suffire pour
identifier de nombreux problèmes lors d'un test qualitatif.

Source : https://www.nngroup.com/articles/why-you-only-need-to-test-with-5-users/

# 12. Justification des choix techniques

## FlightPHP

Nous avons choisi FlightPHP car il s'agit d'un micro-framework PHP léger
permettant de gérer les routes et les requêtes HTTP simplement.
Il nous laisse organiser librement notre architecture et nous permet
de mieux comprendre les fondamentaux du développement web.

Source : https://docs.flightphp.com/

## SQLite

Nous avons choisi SQLite car notre application est destinée à une petite
structure et ne nécessite pas de serveur de base de données séparé.
La base est stockée dans un fichier, ce qui facilite son installation,
sa sauvegarde et son utilisation sur Ubuntu et macOS.

Source : https://www.sqlite.org/whentouse.html

## Architecture MVC

Nous utilisons une architecture MVC pour séparer les données,
les traitements et la présentation.
Cette séparation facilite la maintenance, les tests et la répartition
du travail entre les deux membres du binôme.

Source : https://developer.mozilla.org/en-US/docs/Glossary/MVC

## PDO et requêtes préparées

Nous utilisons PDO pour communiquer avec la base de données.
Les requêtes préparées permettent de séparer les instructions SQL
des valeurs transmises par les utilisateurs.
Cette méthode contribue à prévenir les injections SQL.

Source : https://www.php.net/manual/fr/pdo.prepare.php

## Transactions SQL

Nous utilisons les transactions pour garantir la cohérence des opérations
impliquant plusieurs modifications de la base.
Par exemple, la confirmation d'une commande et la diminution du stock
doivent réussir ensemble ou être annulées ensemble en cas d'erreur.

Source : https://www.sqlite.org/lang_transaction.html

## Clés étrangères

Les clés étrangères permettent de garantir la cohérence des relations
entre les clients, les commandes, les lignes et les produits.
Elles évitent notamment la création d'enregistrements faisant référence
à des données inexistantes.

Source : https://www.sqlite.org/foreignkeys.html

## Twig

Nous utilisons Twig pour faciliter la création et la réutilisation
des modèles de présentation HTML.
L'héritage des templates permet de partager les menus et la structure
générale des pages. L'échappement automatique contribue à limiter les XSS.

Source : https://twig.symfony.com/doc/3.x/

## JavaScript natif

Nous utilisons JavaScript natif pour améliorer les interactions,
notamment la recherche automatique et les retours visuels.
Ce choix évite d'ajouter un framework frontend inutile pour notre projet.
Les fonctionnalités essentielles restent accessibles sans JavaScript.

Source : https://developer.mozilla.org/fr/docs/Web/JavaScript

## Mailpit

Nous utilisons Mailpit pour intercepter et consulter les e-mails
envoyés par l'application pendant le développement.
Cela permet de tester la vérification des adresses et la réinitialisation
des mots de passe sans envoyer de véritables courriels.

Source : https://mailpit.axllent.org/

## PHPUnit

Nous utilisons PHPUnit pour automatiser les tests du code PHP.
Ces tests permettent de vérifier les règles métier, les permissions
et les comportements attendus après chaque modification.
Ils contribuent à limiter les régressions.

Source : https://docs.phpunit.de/

## PHPStan

Nous utilisons PHPStan pour analyser le code PHP sans devoir l'exécuter.
Il permet notamment de détecter des problèmes de types, des variables
incorrectes et certaines erreurs de programmation.
Cette analyse complète les tests automatisés.

Source : https://phpstan.org/user-guide/getting-started

## Git et GitHub

Nous utilisons Git pour conserver l'historique des modifications du projet.
GitHub permet de partager le dépôt entre les membres du binôme.
Cette organisation facilite l'intégration du travail et la récupération
des différentes versions du code.

Source : https://git-scm.com/book/fr/v2
Source : https://docs.github.com/

## SVG

Nous utilisons SVG pour représenter les graphiques du tableau de bord.
Ce format vectoriel permet de conserver une bonne qualité d'affichage
et de générer des graphiques sans bibliothèque supplémentaire.
Il peut également être personnalisé avec du CSS.

Source : https://developer.mozilla.org/fr/docs/Web/SVG

# 13. Points restant à finaliser

- Validation complète de l'accessibilité avec un lecteur d'écran.
- Vérification sur différents navigateurs et téléphones physiques.
- Test utilisateur auprès d'une personne extérieure au binôme.

# Conclusion

Cette recherche nous a permis de mieux comprendre les fondamentaux
du développement web, la sécurité, la gestion des données et la conception
d'interfaces utilisateur.

Les choix techniques retenus visent à obtenir une application simple,
sécurisée, maintenable et adaptée aux besoins d'une entreprise
de maintenance informatique.