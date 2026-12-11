# HelpDesk

HelpDesk associe l’assistance informatique à la gestion commerciale d’une entreprise de maintenance. La première partie commerciale couvre les clients, les catégories du catalogue et les produits ou services. Les tickets, les comptes, les notifications et la corbeille restent disponibles. L’interface partage une charte responsive entre les vues PHP et Twig : voir [CHARTE_GRAPHIQUE.md](CHARTE_GRAPHIQUE.md) et les [maquettes consultables](docs/maquettes/index.html).

Les commandes disposent de listes filtrées, de brouillons versionnés, de lignes aux prix historiques, de confirmations transactionnelles, d’annulations avec restitution et d’archives restaurables. Les tickets peuvent être associés à un client et à une commande. Le tableau de bord conserve les indicateurs HelpDesk et ajoute les indicateurs commerciaux. Voir le [modèle de données](MODELE_DONNEES.md) et noter que `PARTIE_2_BINOME.md` (passation technique) est absent du dépôt.

## Les dix besoins fondamentaux

| Besoin | Fonctionnalités |
| --- | --- |
| Authentification | Inscription, vérification par e-mail, connexion, déconnexion, réinitialisation du mot de passe, limitation des tentatives |
| Autorisation | Trois rôles persistants, accès public distinct, contrôle serveur par permission et propriétaire |
| Navigation | Menu selon le rôle, fils d’Ariane, retours et contexte des listes |
| Liste | Recherche, filtres, tri SQL et pagination des tickets |
| Détail | Informations du ticket, références liées et historique |
| Formulaire | Création et modification validées côté serveur, protection CSRF et contre les créations répétées |
| Suppression | Corbeille, restauration, purge confirmée et journal conservé |
| Tableau de bord | Période, indicateurs, graphiques SVG, alertes et liens filtrés |
| Profil et paramètres | Identité, changement de mot de passe, langue et préférences persistantes |
| Retour utilisateur | Confirmations, erreurs, états vides, chargement et notifications internes |

L’objectif pédagogique est de relier ces besoins à une architecture MVC, aux transactions SQLite et aux tests de régression.

## Rôles et règles métier

Le **visiteur** peut s’inscrire, se connecter, vérifier son adresse ou demander une réinitialisation. L’inscription publique attribue toujours **EMPLOYE**. Le visiteur n’est pas enregistré dans la table des rôles.

| Action | EMPLOYE | GESTIONNAIRE | ADMIN |
| --- | --- | --- | --- |
| Consulter et créer des clients, modifier les clients actifs | Oui | Oui | Oui |
| Consulter les catégories et produits | Fiches non archivées, produits actifs | Catalogue complet | Catalogue complet |
| Créer ou éditer le catalogue | Non | Oui | Oui |
| Archiver et restaurer des fiches commerciales, consulter leur journal | Non | Oui | Oui |
| Créer un ticket | Pour lui-même | Pour lui-même | Pour lui-même |
| Consulter les tickets actifs et le tableau de bord | Son périmètre | Global | Global |
| Éditer les champs génériques d’un ticket | Ses tickets ouverts | Ses tickets ouverts | Tous les tickets actifs |
| Modifier le statut d’un ticket | Non | Oui | Oui |
| Corbeille, restauration, purge et journal des tickets | Non | Non | Oui |
| Consulter les comptes et attribuer des rôles | Non | Non | Oui |
| Créer des commandes | Oui, pour lui-même | Oui | Oui |
| Consulter les commandes | Les siennes, hors archives | Toutes, archives comprises | Toutes, archives comprises |
| Modifier les brouillons et leurs lignes, confirmer | Ses brouillons actifs | Tous les brouillons actifs | Tous les brouillons actifs |
| Annuler une commande | Ses brouillons actifs | Brouillons et confirmées | Brouillons et confirmées |
| Terminer une commande confirmée | Non | Oui | Oui |
| Archiver/restaurer une commande terminée ou annulée | Non | Oui | Oui |
| Indicateurs commerciaux | Ses commandes | Globaux | Globaux |
| Journal commercial global | Non | Oui | Oui |
| Profil et notifications | Son compte | Son compte | Son compte |

Un administrateur attribue un rôle dans **Utilisateurs → Modifier le rôle**. La confirmation est protégée par CSRF et journalisée. Seul un compte dont l’adresse e-mail est vérifiée peut recevoir le rôle ADMIN. Le dernier administrateur vérifié ne peut pas être rétrogradé. Les permissions relisent le rôle en base, y compris avec une session déjà ouverte.

Les fiches commerciales sont archivées et restaurées. Une catégorie avec des produits ou services actifs doit être libérée avant son archivage. Un produit restauré doit avoir une catégorie active. Un service a un stock nul au sens SQL (`NULL`). Les prix sont des entiers en ariary. Les références et les prix historiques des lignes de commande sont conservés. La corbeille commerciale est réservée à l’administrateur : les fiches sans dépendances peuvent être purgées après confirmation, avec conservation du journal. Les commandes, leurs lignes et leurs mouvements de stock sont conservés.

Le propriétaire, la date de création et le statut initial **Ouvert** sont déterminés côté serveur. Un ticket en corbeille ne peut pas être modifié. La création ou modification et son historique sont atomiques ; un enregistrement sans changement n’ajoute aucun événement. Une version du formulaire protège contre l’écrasement d’une modification concurrente. Un identifiant de soumission empêche de créer deux tickets avec le même formulaire.

Le changement réel de statut produit une notification interne pour le propriétaire si ses notifications facultatives sont activées. Les notifications sont consultables et marquables comme lues uniquement par leur destinataire. Désactiver cette préférence masque aussi les alertes de tickets prioritaires, de stock bas et de commandes en retard du tableau de bord ; les confirmations et erreurs indispensables restent affichées. Aucun e-mail métier de changement de statut n’est envoyé.

Le français est la langue par défaut. Le français et l’anglais s’appliquent aux écrans et messages système. Les contenus saisis par les utilisateurs ne sont pas traduits. La préférence est enregistrée en base par compte et survit à la déconnexion. Les visiteurs peuvent choisir la langue de l’authentification avec `/login?lang=fr` ou `/login?lang=en`.

## Technologies et architecture

- PHP, Flight PHP, Composer et injection de dépendances Dice.
- SQLite avec `flight\database\SimplePdo`, requêtes préparées et migrations Runway.
- Vues PHP historiques pour l’authentification, les listes et le détail ; Twig pour les nouveaux écrans. Les deux moteurs partagent les traductions, le nonce CSP et les retours utilisateur.
- JavaScript natif facultatif pour le chargement, les doubles clics et la fermeture des confirmations.
- PHPMailer et Mailpit pour les e-mails locaux de vérification et de réinitialisation.
- PHPUnit, PHPStan niveau 8, tests Node et parcours HTTP Python sans dépendance externe.

```text
app/Controller/     Actions HTTP
app/Model/          Accès aux entités et requêtes existantes
app/Middleware/     Session, authentification, autorisation, CSRF, en-têtes
app/Utils/          Configuration et services métier transactionnels
app/commands/       Commandes Runway
app/config/         Bootstrap, routes, services et configuration
app/views/          Vues PHP et Twig
migrations/         Migrations SQL versionnées
database/           Schéma de référence et données facultatives de démonstration
public/             Seule racine web : index, routeur, CSS, SVG et JavaScript
tests/              Tests PHP, JavaScript et HTTP
output/             Anciens rapports d’audit conservés
```

Les conventions de contribution sont dans [AGENTS.md](AGENTS.md) et la politique de sécurité dans [SECURITY.md](SECURITY.md).

## Prérequis

- PHP **8.2 ou ultérieur** pour les dépendances actuelles, avec PDO SQLite, JSON et mbstring.
- Composer.
- Mailpit pour tester les e-mails locaux.
- Node.js pour les tests JavaScript ; Python 3 pour les tests HTTP.
- L’utilitaire `sqlite3` pour les commandes facultatives de sauvegarde et de démonstration ci-dessous.

Vérifier les dépendances PHP installées avec :

```bash
php --version
composer check-platform-reqs
```

## Installation depuis Git

```bash
git clone https://github.com/NyAina8/helpdesk.git
cd helpdesk
composer install
php -r 'if (!file_exists("app/config/config.php")) { copy("app/config/config_sample.php", "app/config/config.php"); }'
php -r 'if (!file_exists(".env")) { copy(".env.example", ".env"); }'
```

Les commandes PHP ne remplacent aucun fichier existant. Sur Windows, il est également possible de copier manuellement `config_sample.php` vers `config.php` et `.env.example` vers `.env` uniquement si les fichiers de destination sont absents.

`config.php` contient les valeurs locales. `.env` et la configuration locale sont exclus de Git. Ne pas y déposer de secrets dans un fichier suivi par Git.

## Configuration de l’environnement

Exemple local à adapter dans `.env` :

```dotenv
APP_URL=http://localhost:8000
APP_ENV=development
APP_DEBUG=true
FLIGHT_BASE_URL=/
APP_TIMEZONE=Indian/Antananarivo
DB_DRIVER=sqlite
DB_SQLITE_PATH=database/helpdesk.sqlite
```

`APP_URL` est l’adresse complète utilisée dans les liens des e-mails. `FLIGHT_BASE_URL` est le préfixe de déploiement de Flight ; l’installation locale décrite utilise `/`. La publication dans un sous-répertoire nécessite aussi de vérifier les liens des vues historiques.

Les variables d’environnement reconnues et non vides ont priorité sur `config.php`, y compris lorsque PHP ne remplit pas `$_ENV`. Les variables non reconnues sont ignorées. Les clés de connexion MySQL du skeleton sont conservées, mais le périmètre HelpDesk et ses nouvelles migrations est **SQLite**.

`SESSION_SAVE_PATH` et `SESSION_PREFIX` permettent d’isoler les sessions de test. `TWIG_CACHE_PATH` accepte un répertoire absolu facultatif pour le cache des vues ; les tests HTTP HelpDesk utilisent un cache temporaire, supprimé à leur arrêt. Sans cette surcharge, le cache reste dans `app/cache/twig`. Par défaut, les sessions utilisent le répertoire temporaire du système et le préfixe `flight_sess_`.

### Chemin SQLite

Le modèle de configuration utilise par défaut **`database/helpdesk.sqlite`**. Les chemins relatifs sont résolus depuis la racine du projet, pour le web comme pour Runway ; les chemins absolus et `:memory:` pour les tests sont acceptés. Les séparateurs des chemins relatifs sont adaptés au système.

Un fichier local `config.php` existant reste une configuration explicite. S’il indique `database.sqlite`, cette base reste utilisée tant que `DB_SQLITE_PATH` ne la remplace pas. Ne pas changer le chemin sans identifier la base qui contient vos données.

```bash
php runway config:get database.file_path
```

Cette commande affiche la configuration **du fichier**, pas la surcharge effective de `.env`. Examiner aussi `DB_SQLITE_PATH` avant toute migration. Aucun déplacement, remplacement, effacement ou fusion de base n’est automatique.

## Mailpit et démarrage

Installer le binaire correspondant au système depuis la [documentation officielle Mailpit](https://mailpit.axllent.org/docs/install/), puis lancer dans un terminal séparé :

```bash
mailpit --listen 127.0.0.1:8025 --smtp 127.0.0.1:1025
```

Ouvrir [Mailpit](http://127.0.0.1:8025) pour consulter les messages. PHPMailer utilise `127.0.0.1:1025`, sans authentification SMTP, pour ce développement local. Laisser ce terminal ouvert. Il n’est pas nécessaire d’utiliser un service externe.

Initialiser ensuite une **nouvelle installation** par les migrations :

```bash
php runway migrate
composer start
```

Ouvrir [HelpDesk](http://localhost:8000). Pour arrêter le serveur que vous avez lancé, utiliser `Ctrl+C` dans son terminal. Ne pas interrompre le serveur d’un autre développeur.

Les migrations installent le schéma et les valeurs de référence, sans créer de compte. S’inscrire puis ouvrir le lien reçu dans Mailpit. Un administrateur de démonstration peut être chargé par l’étape facultative ci-dessous.

Pour créer une base SQLite neuve à partir de l’instantané SQL, choisir un chemin encore inutilisé et charger les deux fichiers dans cet ordre.

```bash
test ! -e database/installation-sql.sqlite &&
    sqlite3 -bail database/installation-sql.sqlite < database/schema.sql &&
    sqlite3 -bail database/installation-sql.sqlite < database/seed.sql
```

L’instantané inscrit les migrations qu’il contient dans `_migrations`. Utiliser `DB_SQLITE_PATH=database/installation-sql.sqlite composer start` pour démarrer avec cette base et `DB_SQLITE_PATH=database/installation-sql.sqlite php runway migrate` pour y appliquer les futures migrations.

## Reprendre une ancienne base sans perdre les données

1. Identifier la base contenant réellement les utilisateurs, tickets et historiques. L’ancien chemin des besoins 1 à 5 est `database/helpdesk.sqlite` ; certaines installations ont ensuite utilisé `database.sqlite`.
2. Garder les deux bases si elles existent. Comparer leur contenu et choisir explicitement celle à utiliser ; ne pas les fusionner.
3. Vérifier que le fichier source existe, puis créer une sauvegarde SQLite avec **un nom neuf**. La commande `.backup` prend en compte les transactions SQLite ; une simple copie de fichier pendant des écritures peut être incomplète.
4. Tester les migrations sur cette sauvegarde ou une autre copie isolée, puis vérifier utilisateurs, tickets, historiques et clés étrangères.
5. Après vérification, définir `DB_SQLITE_PATH` vers la base choisie et appliquer les mêmes migrations. Ne jamais exécuter `database/schema.sql` comme procédure de mise à jour.

Exemple, depuis la racine du dépôt, avec un nom de sauvegarde à rendre unique avant exécution :

```bash
sqlite3 database/helpdesk.sqlite ".backup 'database/helpdesk-avant-maj-AAAAMMJJ-HHMM.sqlite'"
```

Pour tester cette copie, définir temporairement `DB_SQLITE_PATH` vers son chemin. Sur macOS/Linux :

```bash
DB_SQLITE_PATH=database/helpdesk-avant-maj-AAAAMMJJ-HHMM.sqlite php runway migrate
sqlite3 database/helpdesk-avant-maj-AAAAMMJJ-HHMM.sqlite "PRAGMA integrity_check; PRAGMA foreign_key_check; SELECT COUNT(*) FROM utilisateur; SELECT COUNT(*) FROM ticket; SELECT COUNT(*) FROM historique_ticket;"
```

Sur Windows PowerShell, définir la variable pour le processus avant la commande, puis la retirer après le contrôle :

```powershell
$env:DB_SQLITE_PATH = 'database/helpdesk-avant-maj-AAAAMMJJ-HHMM.sqlite'
php runway migrate
Remove-Item Env:DB_SQLITE_PATH
```

Comparer les nombres **et les enregistrements** avec la source. `integrity_check` doit retourner `ok` et `foreign_key_check` aucune ligne. Les nouvelles tables sont notamment `ticket_corbeille`, `journal_suppression`, `utilisateur_preferences`, `ticket_soumission` et `notification`.

Pour la base sélectionnée, vérifier à nouveau le chemin effectif dans `.env` et l’environnement du terminal, puis lancer :

```bash
php runway migrate
```

Un second passage ignore les migrations déjà appliquées. Garder la sauvegarde jusqu’à la validation complète. En cas d’échec, conserver l’erreur et la sauvegarde ; ne pas supprimer ou réinitialiser la base pour contourner le problème.

## Données et comptes de démonstration facultatifs

Utiliser une base de démonstration séparée. Ne charger aucun seed dans la base historique.

```bash
DB_SQLITE_PATH=database/demo-commerce.sqlite php runway migrate
sqlite3 database/demo-commerce.sqlite < database/seed_test.sql
sqlite3 database/demo-commerce.sqlite < database/seed_commerce_demo.sql
DB_SQLITE_PATH=database/demo-commerce.sqlite composer start
```

Les adresses de développement réservées sont :

| Rôle | Adresse |
| --- | --- |
| Administrateur | `admin@example.com` |
| Employé | `jean@example.com` |
| Gestionnaire | `gestionnaire@example.test` |

Les seeds installent des hachages de démonstration pour une base dédiée. Utiliser **Mot de passe oublié** avec Mailpit pour définir un mot de passe local unique. Le test HTTP commercial génère un mot de passe à chaque exécution et remplace les hachages des trois comptes de test uniquement dans sa base temporaire. Les seeds préservent les comptes existants portant ces adresses.

Le premier seed ajoute les tickets et leurs événements. Le second ajoute les fiches commerciales fictives et un compte gestionnaire utilisant le hash du compte employé de démonstration. Ces scripts fonctionnent aussi sur une base neuve initialisée avec `schema.sql` et `seed.sql`. La commande `php tools/demo_commandes.php --nouvelle-base /chemin/demo-commandes.sqlite` crée une base séparée avec des exemples de commandes.

## Tests et vérifications

```bash
vendor/bin/phpunit
composer analyse
composer check
node --test tests/js/*.test.cjs
python3 tests/http/helpdesk_smoke.py
python3 tests/http/commerce_smoke.py
python3 tests/http/commandes_smoke.py
python3 tests/http/search_smoke.py
```

`composer check` regroupe PHPUnit et PHPStan niveau 8. Le script HTTP crée ses propres bases SQLite, comptes, sessions et serveur sur un port libre, puis nettoie ses ressources. Il teste aussi une copie de `database/before-ticket-trash-20261205.sqlite` si cette sauvegarde locale est disponible. Il ne migre jamais la base réelle.

Pour garder le serveur isolé ouvert pendant une vérification manuelle :

```bash
python3 tests/http/helpdesk_smoke.py --serve
```

Pour inclure les parcours d’inscription, vérification et réinitialisation par e-mail, lancer une instance Mailpit de test puis :

```bash
python3 tests/http/helpdesk_smoke.py --mailpit-url http://127.0.0.1:8025
```

Le script supprime uniquement ses messages, repérés par une adresse de test unique.

Le script affiche l’adresse du serveur. Ses identifiants temporaires sont enregistrés dans `helpdesk-http-session.json` dans le répertoire temporaire Python du système. Arrêter ce script avec `Ctrl+C` après les essais pour supprimer ses données et arrêter son serveur.

Dans Chrome, vérifier les pages publiques et privées : absence de refus CSP pour `feedback.js`, chargement lors d’une soumission, refus du double clic, fermeture manuelle d’une confirmation, puis retour arrière. Refaire création et modification avec JavaScript désactivé : validation serveur et redirection doivent fonctionner. Ne pas tester ces opérations avec de vraies données.

## Collaboration et mises à jour

Avant une mise à jour, conserver les changements locaux et sauvegarder la base choisie. Sur une branche propre :

```bash
git pull --ff-only
composer install
```

Ne pas recopier `config_sample.php` sur une configuration existante. Comparer les nouvelles clés, renseigner `.env`, tester les migrations sur une copie, puis migrer la base sélectionnée et lancer les contrôles ci-dessus. Ne pas suivre les bases, sauvegardes, `.env`, caches, sessions ou logs dans Git.

## Limites connues

- SMTP est configuré pour Mailpit local ; un déploiement public demande sa propre configuration et HTTPS.
- Le renvoi du lien de vérification d’adresse n’a pas de quota dédié. Les demandes de réinitialisation sont limitées à trois par adresse sur 15 minutes glissantes. Les sessions déjà ouvertes restent actives après une réinitialisation.
- La recherche couvre les variantes courantes du français, sans garantir toutes les variantes Unicode.
- L’historique d’un ticket n’est pas paginé ; les listes de tickets, utilisateurs (20 comptes par page), corbeille, journal et notifications le sont. Le changement de rôle conserve la page de la liste des utilisateurs.
- Les parcours natifs sont couverts en HTTP ; le rendu et la récupération réseau ont été testés dans Chrome avec des dimensions émulées. Aucun essai sur téléphone physique, lecteur d’écran ou autre navigateur n’est attesté. Voir le [rapport UI](docs/maquettes/RAPPORT_UI.md).
- Le projet vise SQLite et une installation universitaire locale à la racine du serveur. Il ne fournit ni API métier publique ni service de notification externe.

Le guide `PARTIE_2_BINOME.md`, précédemment cité pour la passation, est absent du dépôt ; le [modèle de données](MODELE_DONNEES.md) est disponible. Les audits historiques restent disponibles dans le dépôt.

## Commandes et mouvements de stock

Une commande est créée en brouillon avec une référence aléatoire unique et un créateur imposés par le serveur. Le même formulaire de création retourne la même commande. Les écritures suivantes exigent la version relue sous verrou `BEGIN IMMEDIATE` ; un formulaire dépassé retourne 409. Les lignes restent distinctes, même lorsque le même article est ajouté plusieurs fois, afin de conserver chaque prix historique. Modifier une quantité conserve ce prix. Retirer une ligne exige une confirmation ; aucun stock n’est réservé dans un brouillon.

Les transitions sont `brouillon → confirmee`, `brouillon → annulee`, `confirmee → terminee` et `confirmee → annulee`. Un employé confirme ses propres brouillons mais ne termine ni n’annule une commande confirmée. La confirmation exige un client actif, au moins une ligne, des articles actifs dans des catégories actives et un stock suffisant pour les quantités cumulées de chaque produit. Débits, mouvements, statut et journal sont atomiques. Un service ne débite rien. La terminaison ne débite rien de plus. Les commandes terminées ne peuvent pas être annulées ; les retours commerciaux restent hors périmètre.

L’annulation d’une confirmée restitue les débits historiques, indépendamment du catalogue actuel. Si le produit est devenu un service, `stock_restitue` conserve les quantités physiques rendues et apparaît sur sa fiche. Lorsque la fiche redevient un produit, ce reliquat s’ajoute au stock saisi une seule fois. La limite de stock reste 1 000 000 ; une restitution qui la dépasserait est refusée atomiquement et demande un ajustement du catalogue. Le type et le stock du catalogue ne doivent pas être modifiés directement en SQL en exploitation.

Les prix sont des entiers de 0 à 1 000 000 000 Ar ; les quantités vont de 1 à 1 000 000. Le total calculé est borné à 1 000 000 000 000 000 Ar par commande avant chaque écriture de ligne. Aucun total redondant n’est stocké. Les agrégats du tableau de bord évitent les flottants : au-delà de la borne sûre de nombre de commandes terminées (9 223 sur PHP 64 bits), le montant est remplacé par une invitation à réduire la période.

Seules les commandes terminées ou annulées sont archivables. Archivage et restauration ne changent pas le stock ; les commandes ne sont jamais purgées. Les autres fiches commerciales archivées ne sont purgeables par l’administrateur que si aucune dépendance ne les protège. La fiche commande affiche les tickets accessibles et son historique. La fiche client donne un lien vers ses commandes filtrées dans le périmètre de l’utilisateur et ses vingt derniers tickets accessibles.

Une commande choisie dans un ticket impose son client ; si le champ client est vide, le serveur le déduit. Un client différent est refusé. Les associations restent facultatives. Une association archivée déjà présente peut être conservée ; une nouvelle association vers une archive est refusée. Une commande liée à un ticket ne change pas de client avant retrait de ses associations. Un ticket ne révèle pas la référence d’une commande inaccessible.

Le tableau de bord compte les commandes non archivées selon leur date de création UTC et leur statut actuel. Le montant des terminées utilise leur date de terminaison UTC, avec les mêmes bornes inclusives de période. Il ne représente pas des paiements encaissés. Clients et catalogue actifs ainsi que ruptures sont des compteurs actuels globaux réservés aux gestionnaires et administrateurs. Les employés voient les indicateurs de leurs propres commandes. Le journal commercial global est disponible dans le menu de gestion ; chaque commande expose son historique aux utilisateurs autorisés à la consulter.

## Migration vérifiée de la partie 2

La nouvelle migration est `20261209000000_commandes.sql`. Elle ajoute versions, date de terminaison, mouvements, reçus et stock différé. Pour élargir les contraintes SQLite du journal sans supprimer l’ancienne table, elle conserve celle-ci sous `journal_commercial_partie1`, copie toutes les lignes dans `journal_commercial`, puis ajoute son nouvel index. La table conservée est un instantané technique ; seul le nouveau journal reçoit les événements. Les anciennes migrations restent inchangées. Les anciens reçus de tickets sont conservés et marqués indisponibles lors d’une purge, afin d’empêcher leur rejeu même si un identifiant est réutilisé.

Suspendre les écritures de l’application pendant la mise à jour. Le script ci-dessous utilise la configuration locale et son overlay d’environnement, refuse une base absente, crée une sauvegarde SQLite unique, migre une copie temporaire avec Runway, compare chaque ancienne colonne de chaque ancienne ligne, contrôle les clés étrangères, l’intégrité et le second passage. Il ne charge aucun seed. La simulation seule laisse la base d’origine intacte :

```bash
python3 tools/migrer_sans_perte.py
```

Après cette simulation, appliquer avec les mêmes contrôles et une nouvelle sauvegarde intacte :

```bash
python3 tools/migrer_sans_perte.py --appliquer
composer check
node --test tests/js/*.test.cjs
python3 tests/http/helpdesk_smoke.py
python3 tests/http/commerce_smoke.py
python3 tests/http/commandes_smoke.py
```

Le script accepte aussi une sélection explicite par `DB_SQLITE_PATH=/chemin/absolu/helpdesk.sqlite`. Conserver toutes les sauvegardes hors Git. Une erreur arrête la procédure ; ne pas effacer ou recréer une base pour la contourner.

## Démonstration complète isolée

Ce générateur exige un **nouveau fichier**, applique les migrations et données fictives, puis utilise le service métier pour créer les quatre statuts, plusieurs lignes, produits, services, mouvements, journaux et un ticket lié. Il génère un mot de passe temporaire commun aux seuls comptes fictifs de cette nouvelle base et l’affiche dans le terminal. Une seconde exécution sur le même fichier est refusée sans modification.

```bash
php tools/demo_commandes.php --nouvelle-base /tmp/helpdesk-demo-unique.sqlite
DB_SQLITE_PATH=/tmp/helpdesk-demo-unique.sqlite composer start
```

Pour le parcours enseignant, se connecter avec le compte employé fictif, créer un client, une commande et ses lignes, filtrer la liste, puis tenter `/utilisateurs` (403). Confirmer la commande. Le gestionnaire peut la terminer, l’archiver avec confirmation ou annuler l’écran sans mutation, puis consulter les indicateurs et le journal. L’inscription reste testable sur cette base ; la vérification du mail exige Mailpit.

Pour présenter la sécurité du compte, démarrer Mailpit comme indiqué plus haut et vérifier que `APP_URL` correspond à l’adresse ouverte dans le navigateur.

1. **Vérification de l’adresse.** Inscrire un compte fictif, puis ouvrir le lien reçu dans l’interface Mailpit et confirmer l’adresse.
2. **Mot de passe oublié.** Faire une demande pour ce compte, ouvrir le lien Mailpit et changer le mot de passe. Le lien est valable 30 minutes et ne sert qu’une fois. Une adresse inconnue reçoit le même message à l’écran.
3. **Journal des actions sensibles.** Provoquer un échec de connexion sur un compte fictif, puis ouvrir `/admin/journal` avec le compte administrateur de démonstration. Filtrer par action, identifiant utilisateur ou date UTC. Le journal regroupe aussi les changements de rôle, les mises à la corbeille et les suppressions définitives.

Les [maquettes UI/UX](docs/maquettes/index.html) et la [charte sourcée](CHARTE_GRAPHIQUE.md) sont disponibles. La note de recherche académique, la justification technique et le suivi du binôme sont des livrables distincts ; leur validation humaine n’est pas attestée par les tests fonctionnels. Le document `rapport-adaptation-partie-2.txt`, précédemment cité, est absent du dépôt ; les résultats disponibles figurent dans le contrôle qualité ci-dessous et le [rapport UI](docs/maquettes/RAPPORT_UI.md).


## Contrôle qualité final — niveau 3, partie 2, étape 5

Contrôle exécuté sur cette version, sans modifier la base réelle ni réécrire l’historique Git. Seules les informations périmées et les limites ci-dessous ont été corrigées dans le README ; aucune anomalie applicative bloquante n’a été détectée.

| Vérification | Résultat effectivement obtenu |
| --- | --- |
| Secrets dans Git | 256 fichiers suivis et 568 blobs uniques de 69 commits locaux accessibles par références/reflogs examinés par signatures, affectations sensibles et heuristique d’entropie. Aucun secret réel identifié ; candidats reclassés comme métadonnées HTML, chemins de configuration et extractions de jetons de test. `.env` et `app/config/config.php` sont ignorés. Les hachages des seeds sont des données de démonstration, pas des identifiants de production. |
| Ancienne base dans l’historique | `database-before-helpdesk-20261205.sqlite`, examinée sur une copie temporaire en lecture seule : uniquement `_migrations` (1 ligne) et `posts` (2 lignes), sans colonne d’identifiants/secrets. Aucune réécriture de Git effectuée. |
| Permissions | Routes privées sous authentification et POST sous CSRF. Corbeilles, purges et journaux des suppressions/actions sensibles sous contrôle ADMIN ; journal commercial ADMIN/GESTIONNAIRE. Les préférences ciblent l’identifiant de session, pas un identifiant soumis. Les tests complets incluent refus visiteur/employé/gestionnaire, faux identifiant, CSRF et réévaluation des rôles en base. |
| Installation SQL isolée | Nouvelle base temporaire créée depuis `database/schema.sql`, puis `database/seed.sql` exécuté deux fois. `integrity_check = ok`, aucune clé étrangère orpheline, 13 migrations enregistrées, 3 rôles, 5 catégories, 3 statuts, 4 priorités et aucun compte utilisateur. Base temporaire supprimée. |
| PHPUnit complet | **134 tests, 1 483 assertions réussis**. |
| JavaScript complet | **19 tests réussis**, aucun échec. |
| HTTP HelpDesk | **108 vérifications réussies**. |
| HTTP commerce | **69 vérifications réussies**. |
| HTTP commandes | **112 vérifications réussies**, concurrence et stock compris. |
| HTTP recherche | **9 scénarios de listes réussis**, plus chargement du script. |
| PHPStan | Niveau 8 : aucune erreur, via `composer analyse -- --debug` pour éviter le serveur de calcul interdit par le sandbox. |
| Chrome réutilisé | Résultats de la livraison UI, non relancés pour ce contrôle : **316 vérifications UI** en 1440×1000, 768×1024, 390×844 et 320×812 ; **22 vérifications réseau** en 390×844. FR/EN, trois rôles, clavier, contrastes et réponse perdue après enregistrement. Sources : [rapport](docs/maquettes/RAPPORT_UI.md), [mesures](docs/maquettes/mesures.json), galerie et scénarios `tests/browser/`. |

Le contrôle des secrets repose sur des heuristiques locales, pas sur une garantie mathématique ou sur la validation des identifiants auprès de fournisseurs. Il ne couvre pas un historique distant non récupéré. Aucun secret candidat n’a été affiché. Les suites HTTP utilisent leurs propres bases, sessions, caches et serveurs temporaires ; elles ne sont pas des essais humains. Les parcours d’e-mail réels optionnels avec `--mailpit-url` n’ont pas été exécutés lors de ce contrôle.

### Fonctionnalités non terminées et limites de livraison

- Le contrôle de l’étape 5 n’atteste pas une démonstration humaine ; la préparation de l’étape 6 est désormais disponible dans le guide ci-dessous. Aucun blocage n’est identifié dans les parcours automatisés du périmètre livré.
- La reprise réseau avec le même reçu est limitée aux formulaires de tickets, fiches commerciales et commandes. Les autres envois restent natifs, avec prévention hors ligne ; les saisies en mémoire peuvent être perdues lors d’un rechargement ou d’une fermeture volontaire.
- Le seuil de stock bas de 5 unités et le retard de plus de 7 jours depuis la création d’une commande confirmée sont des repères fixes, pas des seuils personnalisables ni une échéance contractuelle de livraison.
- Le renvoi de vérification d’adresse n’a pas de quota dédié et une réinitialisation de mot de passe ne révoque pas les autres sessions déjà ouvertes. Les limites SMTP, Unicode, historique non paginé et déploiement en sous-répertoire décrites plus haut restent applicables.
- Les seeds de démonstration ne conviennent pas à un déploiement public. Ne pas les utiliser pour des comptes réels ; configurer les secrets et HTTPS hors Git.
- Les retours commerciaux, paiements et notifications métier externes sont hors périmètre. L’absence de purge des commandes et de vidage automatique de corbeille est volontaire.

### Validation humaine restant au binôme

Sur une base de démonstration isolée : essayer les principaux parcours avec les trois rôles, vérifier la lisibilité et les menus sur un **téléphone physique**, puis les formulaires longs et tableaux sur les navigateurs ciblés. Faire une validation avec lecteur d’écran, zoom/espacement du texte et navigation clavier avant toute affirmation de conformité WCAG AA globale. Tester avec Mailpit l’inscription, la réception, l’expiration et l’usage unique des liens de vérification/réinitialisation/changement d’adresse, ainsi que le parcours sans JavaScript dans un navigateur. Vérifier la configuration et la procédure de sauvegarde/restauration avant un éventuel déploiement. Aucune de ces validations humaines n’est déclarée réussie ici.


## Jalon final et démonstration — étape 6

Le [guide des huit scénarios](docs/DEMONSTRATION_FINALE.md) fournit les comptes fictifs, les prérequis d’isolation, les clics et chemins exacts, les résultats attendus et les preuves automatisées déjà disponibles. Il distingue le journal commercial du journal administrateur et la coupure avant envoi de la réponse perdue après enregistrement.

Vérification documentaire : les 13 migrations SQLite correspondent aux 13 noms de l’instantané `database/schema.sql` ; `database/seed.sql` installe les références, pas les comptes de démonstration. La cohérence structurelle, l’idempotence du seed et l’intégrité ont été validées au contrôle précédent, dont les résultats sont réutilisés sans nouvelle exécution. La [charte](CHARTE_GRAPHIQUE.md), la [galerie de 59 captures](docs/maquettes/index.html) et les mesures UI sont présentes. La **note de recherche académique est absente** et n’a pas été recréée ; la charte ne s’y substitue pas. Les documents historiques `PARTIE_2_BINOME.md` et `rapport-adaptation-partie-2.txt` sont également absents.

Le jalon est **préparé pour présentation**, sans attestation de démonstration humaine réussie. La réception Mailpit, les manipulations du binôme, le téléphone physique et les autres validations manuelles restent à consigner. Aucun test, migration ou générateur de données n’a été relancé pour cette préparation ; aucune base réelle n’a été modifiée.
