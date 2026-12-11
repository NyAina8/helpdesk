# Jalon final — guide des huit scénarios

**Statut : démonstration préparée, non réalisée par un humain dans cette intervention.** Les validations ci-dessous sont les résultats automatisés déjà obtenus aux étapes précédentes ; aucun test n’a été relancé pour écrire ce guide.

## Préparer une démonstration isolée

Depuis la racine du dépôt, avec PHP/Composer, les dépendances déjà installées et Mailpit disponible. Les commandes suivantes sont **à exécuter par le binôme**, pas attestées comme exécutées ici :

```sh
HELPDESK_DEMO_DIR=$(mktemp -d /tmp/helpdesk-demo-final.XXXXXX)
mkdir "$HELPDESK_DEMO_DIR/sessions" "$HELPDESK_DEMO_DIR/twig"
php tools/demo_commandes.php --nouvelle-base "$HELPDESK_DEMO_DIR/demo.sqlite"
DB_DRIVER=sqlite DB_SQLITE_PATH="$HELPDESK_DEMO_DIR/demo.sqlite" \
APP_URL=http://127.0.0.1:18080 FLIGHT_BASE_URL=/ APP_DEBUG=false \
SESSION_SAVE_PATH="$HELPDESK_DEMO_DIR/sessions" SESSION_PREFIX=demo_final_ \
TWIG_CACHE_PATH="$HELPDESK_DEMO_DIR/twig" \
php -S 127.0.0.1:18080 -t public public/router.php
```

Le générateur refuse un fichier existant. Il crée les données fictives et les quatre statuts de commande, et affiche un **mot de passe temporaire** commun aux trois comptes ; ne pas le copier dans le dépôt. Le chemin explicite isole la base, les sessions et le cache de l’installation réelle. Vérifier que le serveur vient bien de démarrer : si le port est occupé, ne pas utiliser ni arrêter le serveur existant ; choisir un autre port et adapter `APP_URL`, la commande et les liens ci-dessous. Garder le terminal ouvert.

Dans un autre terminal, démarrer Mailpit si aucune instance de test n’est déjà disponible :

```sh
mailpit --listen 127.0.0.1:8025 --smtp 127.0.0.1:1025
```

Ouvrir l’application sur `http://127.0.0.1:18080` et la boîte de test sur `http://127.0.0.1:8025`. La configuration locale doit bien utiliser ce SMTP de test. Les liens des mails doivent pointer vers le serveur de démonstration ; ne pas suivre un lien qui pointe vers l’installation réelle. Les adresses ci-dessous sont fictives et interceptées par Mailpit.

| Compte | Rôle | Usage |
|---|---|---|
| `jean@example.com` | EMPLOYE | Réinitialisation, création de ticket, langue, réseau |
| `gestionnaire@example.test` | GESTIONNAIRE | Traitement de commande |
| `admin@example.com` | ADMIN | Corbeille, alertes globales et journal sensible |
| `demo-inscription-<suffixe-unique>@example.test` | Nouveau compte, EMPLOYE | Inscription et vérification d’adresse |

Utiliser des fenêtres/profils de navigateur distincts pour les trois rôles, ou se déconnecter avant chaque changement de compte. Après le scénario 1, seul Jean utilise son nouveau mot de passe ; les deux autres gardent le mot de passe temporaire. Noter en privé les références de commande et numéros de ticket utilisés, jamais les mots de passe ou jetons. Sur téléphone, ouvrir « Menu de navigation » pour accéder aux rubriques et à la déconnexion.

## 1. Demander une réinitialisation et suivre le lien reçu

**Compte :** visiteur puis `jean@example.com`.

1. Depuis `/login`, cliquer « Mot de passe oublié ? », saisir `jean@example.com`, puis « Envoyer le lien ».
2. Dans Mailpit, ouvrir le nouveau message destiné à Jean, puis son lien `/reset-password?token=…`.
3. Saisir deux fois un nouveau mot de passe personnel de démonstration (8 à 72 octets), puis « Modifier le mot de passe ».
4. Revenir à `/login` et se connecter avec ce nouveau mot de passe. Ouvrir à nouveau le lien déjà consommé : il ne doit plus permettre de réinitialiser.

**Attendu :** message de demande neutre ; lien valable 30 minutes et à usage unique ; nouveau mot de passe accepté. Ne pas multiplier les demandes : limite de trois par adresse sur 15 minutes. Les autres sessions déjà ouvertes ne sont pas révoquées.

**Validations disponibles :** PHPUnit sur la génération/consommation des jetons et la mise à jour du mot de passe ; HTTP sur les protections et les formulaires. Le parcours optionnel SMTP/Mailpit n’a pas été exécuté au contrôle final : **réception réelle et suivi humain du mail à valider**.

## 2. Vérifier l’adresse à l’inscription

**Compte :** visiteur, nouvelle adresse `demo-inscription-<suffixe-unique>@example.test`.

1. Depuis `/register`, saisir nom, prénom, adresse unique et deux fois un mot de passe de démonstration ; cliquer « S’inscrire ».
2. Avant vérification, tenter une connexion : l’application doit demander la vérification de l’adresse.
3. Dans Mailpit, ouvrir le message de cette nouvelle adresse et suivre `/verify-email?token=…` ; cliquer « Confirmer mon adresse ».
4. Se connecter avec ce compte ; vérifier qu’il dispose du périmètre employé, sans liens d’administration. Une nouvelle utilisation du lien doit être refusée.

**Attendu :** compte EMPLOYE imposé par le serveur ; lien valable 24 heures et à usage unique ; connexion autorisée après confirmation. Aucun rôle privilégié n’est attribué par l’inscription publique.

**Validations disponibles :** tests de jetons et d’inscription, refus des comptes non vérifiés et protections HTTP. **La réception SMTP et cette démonstration humaine restent à effectuer.**

## 3. Changer le statut d’une commande et consulter son historique

**Compte :** `gestionnaire@example.test`.

1. Dans `/commandes`, sélectionner le statut `confirmee` et cliquer « Filtrer » ; ouvrir la commande confirmée créée par le générateur, puis noter sa référence.
2. Dans ses actions, cliquer `terminer` et vérifier la référence sur l’écran de confirmation ; cliquer « Confirmer ».
3. Rouvrir la commande si nécessaire. Dans « Historique », retrouver l’événement de terminaison, la transition Confirmée → Terminée, la date UTC et l’auteur.
4. Montrer que la commande conserve ses lignes et leurs prix historiques ; la terminaison ne débite pas le stock une deuxième fois.

**Attendu :** statut `terminee`, historique conservé et un seul événement de terminaison. La commande terminée n’est plus annulable.

**Validations disponibles :** suite HTTP commandes (112 vérifications), PHPUnit sur transitions, version/concurrence, prix et mouvements ; vues liste/détail/confirmation couvertes par les parcours UI. **La manipulation par le binôme n’est pas attestée.**

## 4. Supprimer, retrouver dans la corbeille et restaurer

**Comptes :** Jean pour créer ; administrateur pour supprimer/restaurer.

1. Avec Jean, créer depuis `/tickets/nouveau` un ticket « Démonstration restauration », avec une description d’au moins 10 octets, une catégorie et une priorité. Laisser les associations commerciales vides ; noter son numéro et son historique.
2. Avec l’administrateur, ouvrir ce même ticket, cliquer « Mettre à la corbeille », puis confirmer.
3. Ouvrir `/corbeille`, retrouver le numéro/titre, cliquer « Restaurer », puis confirmer.
4. Vérifier que le ticket retrouve le même numéro et son historique. Avec Jean, vérifier sa réapparition dans ses tickets.

**Attendu :** suppression logique réversible, ticket masqué pendant son passage en corbeille, historique préservé. Il n’est pas nécessaire de faire une purge irréversible pour cette démonstration.

**Validations disponibles :** PHPUnit corbeille/contrôleur, HTTP HelpDesk sur suppression/restauration/purge et journal ; maquettes ordinateur/téléphone de corbeille et confirmation.

## 5. Montrer l’alerte de stock bas et son lien filtré

**Compte :** administrateur ; vérifier dans `/profil` que les notifications sont cochées.

1. Ouvrir `/` et la section « Alertes ». Repérer « produit(s) en stock bas », son texte et son icône.
2. Cliquer « Consulter les produits concernés » : la liste doit porter `disponibilite=stock_bas`, avec l’option « Stock bas (0 à 5 unités) » sélectionnée.
3. Montrer par exemple `P-SSD-512` (4 unités dans le catalogue initial) et, via sa fiche, le stock. Montrer que les services ne figurent pas dans ce filtre et que les ruptures (0) sont incluses.

**Attendu :** seuls les produits physiques actifs, non archivés et de catégorie non archivée, avec stock ≤ 5, sont comptés. À données inchangées, le compteur du tableau de bord et le total filtré concordent. Le lien n’hérite pas de la période statistique.

**Validations disponibles :** PHPUnit `AlertesCommercialesTest` (bornes, exclusions, permissions, concordance SQL/liste), Chrome UI sur sélection du filtre et les dimensions ordinateur/téléphone. Aucun ajustement SQL du stock n’est nécessaire pour préparer ce cas.

## 6. Changer la langue et vérifier après reconnexion

**Compte :** Jean, avec son mot de passe modifié au scénario 1.

1. Dans `/profil`, sélectionner English, laisser les notifications activées, puis « Enregistrer le profil et les préférences ».
2. Vérifier les libellés « Dashboard » et « Profile and settings », puis se déconnecter.
3. Dans un autre profil de navigateur ou une fenêtre privée indépendante, ouvrir `/login`, se connecter avec Jean et vérifier que l’anglais est restauré sans choisir `?lang=en`.
4. Montrer que le profil de l’administrateur est resté en français. Remettre Jean en français dans le profil pour suivre les libellés français de la suite du guide.

**Attendu :** préférence lue en base par compte, conservée indépendamment du navigateur et sans changer la langue des autres utilisateurs. Les contenus rédigés par les utilisateurs ne sont pas traduits.

**Validations disponibles :** test intégré `ProfileTest::testPreferencesSurviveLogoutAndIndependentLoginAndControlAllDashboardAlerts`, tests Translator, variantes UI anglaises. La reconnexion entre sessions indépendantes est automatisée ; aucun essai humain multi-navigateur n’est déclaré réussi.

## 7. Consulter le journal administrateur

**Compte :** `admin@example.com`.

1. Ouvrir `/admin/journal` et sélectionner « Mise à la corbeille » dans le filtre Action ; cliquer « Filtrer » et retrouver le numéro du ticket utilisé au scénario 4.
2. Sélectionner « Restauration » et vérifier le même numéro, l’auteur administrateur et les dates UTC. Laisser la date vide si la démonstration traverse minuit UTC.
3. Pour la commande du scénario 3, ouvrir sa fiche → « Historique », ou `/journal-commercial`, et retrouver la terminaison.
4. Facultatif : provoquer une seule connexion avec un mot de passe volontairement erroné sur un compte fictif, puis retrouver « Connexion échouée » dans le journal administrateur.

**Attendu :** les événements sensibles de suppression/restauration sont conservés et filtrables. **Le journal administrateur n’est pas un journal de toutes les actions** : les transitions de commande relèvent du journal commercial ; consultation de stock, changement de langue, inscription et réinitialisation réussies n’y sont pas nécessairement enregistrés. Ne pas les annoncer comme événements attendus. Le gestionnaire et l’employé sont refusés sur `/admin/journal` (403).

**Validations disponibles :** HTTP HelpDesk (filtres, contenu, refus des trois périmètres et absence de secrets dans le journal), tests corbeille/journal ; maquette administrateur. Cette séparation réutilise le comportement existant.

## 8. Simuler une perte de connexion pendant un envoi

**Compte :** Jean ; Chrome, avec JavaScript activé et DevTools ouvert.

1. Ouvrir `/tickets/nouveau`, remplir un titre unique (« Démo réseau HHMM »), une description valide et les listes obligatoires. Garder la page ouverte.
2. Dans DevTools → Network, activer une limitation forte (Slow 3G) ; cliquer « Enregistrer », puis choisir Offline pendant que l’envoi est en attente. Attendre le message d’échec (au plus environ 15 secondes pour le délai de la requête).
3. Montrer les champs toujours présents et « Réessayer l’envoi ». Si l’état était incertain, les contrôles restent verrouillés pour renvoyer exactement la même requête.
4. Repasser Online/No throttling : constater qu’aucun renvoi automatique n’a lieu. Cliquer explicitement « Réessayer l’envoi », puis vérifier qu’un seul ticket portant ce titre apparaît dans sa liste et qu’il n’a qu’un événement de création.
5. Variante déterministe, si la réponse est arrivée trop vite à l’étape 2 : utiliser un nouveau formulaire/titre et sélectionner Offline **avant** le clic. Montrer le blocage, la saisie conservée, puis réessayer après reconnexion. Cette variante ne prouve pas un commit avant coupure.

**Attendu :** message clair, aucune perte des champs sur cette page, reprise explicite avec le même jeton d’idempotence et absence de doublon. Ne pas recharger la page ni changer de formulaire au milieu d’un réessai incertain. Aucun mot de passe/jeton n’est écrit dans localStorage ou sessionStorage.

**Validations disponibles :** 19 tests JavaScript et **22 vérifications Chrome réseau réelles déjà exécutées**, notamment interruption CDP de la réponse après commit serveur pour ticket, fiche commerciale et commande. Voir `tests/browser/network.cjs` et les captures `docs/maquettes/etat-hors-ligne-390.png`, `etat-reponse-perdue-390.png`, `etat-succes-390.png`. Le basculement humain Slow 3G/Offline est sensible au timing : ne pas affirmer que le serveur avait enregistré sans preuve. Le cas « enregistré mais réponse perdue » est attesté par l’automatisation précédente, pas par une nouvelle démonstration humaine.

## Dossier et preuves du jalon

- `schema.sql` et `seed.sql` sont dans `database/`. Les 13 migrations SQLite correspondent, dans l’ordre, aux 13 noms enregistrés dans l’instantané ; les migrations MySQL du skeleton sont exclues de cette liste.
- Le contrôle qualité précédent a reconstruit une base isolée depuis l’instantané et appliqué le seed deux fois : intégrité OK, aucune clé étrangère orpheline. `HelpdeskMigrationTest::testSqlSnapshotMatchesMigrationsAndAcceptsDemoSeeds` fait également partie de la suite complète précédemment réussie. Aucun SQL n’a été modifié pour ce jalon.
- Charte : [CHARTE_GRAPHIQUE.md](../CHARTE_GRAPHIQUE.md). Maquettes : [galerie](maquettes/index.html), **59 captures**, et [rapport UI](maquettes/RAPPORT_UI.md).
- **Note de recherche académique absente du dépôt** : la charte sourcée ne la remplace pas. `PARTIE_2_BINOME.md` et `rapport-adaptation-partie-2.txt`, cités dans l’ancienne documentation, sont également absents ; ils n’ont pas été recréés.
- Résultats antérieurs réutilisés : PHPUnit **134 tests / 1 483 assertions**, Node **19 tests**, HTTP HelpDesk **108**, commerce **69**, commandes **112**, recherche **9 scénarios** ; PHPStan niveau 8 sans erreur ; Chrome **316 vérifications UI** et **22 réseau**. Les parcours e-mail optionnels avec Mailpit n’étaient pas inclus au contrôle final.

**Reste au binôme :** fournir la note de recherche, exécuter les huit manipulations et la réception réelle des e-mails, vérifier la démonstration sur téléphone physique, puis consigner les observations. Les validations lecteur d’écran, autres navigateurs et accessibilité complète mentionnées au README restent à faire. Après la séance, arrêter uniquement ses propres processus ; conserver ou supprimer exclusivement le dossier temporaire identifié, jamais la base réelle.
