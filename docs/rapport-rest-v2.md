# TP REST — Partie 7 : version 2

Les six évolutions sont réalisées : liste `{data,meta}`, `date_cmd` renommé en
`date_commande`, montant `{valeur,devise:"MGA"}`, pagination `page/limite/total`,
filtre `statut`, erreurs `{erreur:{code,message,champs}}` (champs pour la validation).
GET liste/détail, POST, PUT et DELETE sont disponibles sous `/api/v2/commandes`.

Fichiers créés :

- `app/Controller/CommandeApiController.php`, `CommandeControllerV2.php` : actions communes et contrôleur v2.
- `app/Utils/CommandePresenterV1.php`, `CommandePresenterV2.php` : présentations par version.
- `tests/v1.sh`, `tests/v2.sh`, `tests/rest/run.py`, `tests/rest/.gitignore`.
- `tests/rest/reference/01-liste.{body,status}` à `06-suppression.{body,status}` et `curl.txt` : références antérieures aux changements applicatifs.
- `tests/Unit/CommandePresenterTest.php` et ce rapport avec ses deux traces curl.

Fichiers modifiés : `app/Controller/CommandeControllerV1.php`,
`app/Utils/Commandes.php`, `app/Utils/Reponse.php`, `app/api/routes.php`,
`tests/Unit/CommandesTest.php`.
Le contrôleur commun réutilise la validation et le service existants. La requête
SQL de liste accepte une limite paramétrée ; aucun SQL métier n'est dupliqué.

Vérification réellement exécutée, dans cet ordre : `bash tests/v1.sh --record`
avant les changements applicatifs, `bash tests/v2.sh`, `bash tests/v1.sh`,
`composer check`. Les tests HTTP ont ensuite été relancés avec vérification des
en-têtes et des permissions employé. Résultats finaux :

| Non-régression v1 | HTTP | Diff du corps et du statut |
|---|---:|---|
| Liste | 200 | identique |
| Détail | 200 | identique |
| Commande absente | 404 | identique |
| Création | 201 | identique |
| Validation | 400 | identique |
| Suppression | 204 | identique, corps vide |

Les douze appels `diff -u` (six corps, six statuts) terminent avec le code 0.
Les corps sont comparés octet par octet, sans reformater le JSON. Les en-têtes
volatils de session/date ne sont pas comparés ; Content-Type, Location et
X-Commande-Version sont vérifiés séparément.

V2 : **27 cas HTTP réussis**. Outre les six évolutions : deux pages distinctes,
page vide, paramètres invalides, création rejouée sans écriture, PUT, version
périmée, suppression répétée, refus d'archiver un brouillon, rollback complet,
stock inchangé pour le brouillon, CSRF, authentification et périmètre employé.
PHPUnit : **138 tests, 1 505 assertions**. PHPStan niveau 8 : **aucune erreur**.

Commandes curl de l'API effectivement exécutées et réponses exactes (JSON brut,
échappements conservés, puis statut HTTP ; ligne vide pour le corps 204) :
[traces finales v1](rest-v1-curl.txt), [traces finales v2](rest-v2-curl.txt).
La [trace initiale v1](../tests/rest/reference/curl.txt) conserve aussi la référence
avant modification. Les chemins privés et l'origine locale sont remplacés par
`$CURL_CONFIG`, `$HEADERS`, `$BASE` ; ce sont des arguments symboliques dans les
traces, pas des scripts à exécuter directement. La connexion préalable n'est pas
reproduite : son formulaire contient un jeton. Aucun cookie, mot de passe ou
jeton CSRF n'est enregistré dans ces annexes. Les clés d'idempotence montrées
sont uniquement les chaînes publiques de test.

Isolation/reproduction : chaque script crée une nouvelle base SQLite temporaire
avec `tools/demo_commandes.php --nouvelle-base`, les migrations existantes et les
seeds de démonstration. Le jeu commercial initial est identique : quatre
commandes (une par statut), client 1, montant 160000 MGA, dates de création fixées
au 01/12/2026. Un trigger exclusivement dans la base de test fixe aussi la date
des nouvelles commandes. Comptes, mots de passe aléatoires, sessions et cache
restent temporaires. La base réelle n'est jamais sélectionnée ; aucune migration
nouvelle ni modification de schéma de production.

Limites conservées : écritures avec `id_client`, `lignes` et `version` pour PUT ;
montant et dates calculés côté serveur. DELETE archive les commandes terminées
ou annulées, sans suppression physique. Idempotency-Key reste obligatoire pour
POST, avec un espace de clés par version. Pagination par défaut 10, maximum 100,
page hors résultat vide ; statuts autorisés : brouillon, confirmee, terminee,
annulee. Les erreurs globales de corps utilisent le champ `commande`, les erreurs
de filtres `page/statut`. Validation HTTP réalisée sur SQLite ; MySQL non testé.
Aucun commit, push, audit général ou travail sur la partie 8.
