# TP REST — Partie 8 : dépréciation v1

Créés : `app/Middleware/DeprecationMiddleware.php`,
`tests/Unit/DeprecationMiddlewareTest.php`, `tests/deprecation.sh`,
ce rapport et `docs/rest-deprecation-curl.txt`.
Modifiés : `app/api/routes.php`, `tests/rest/run.py`.

Le middleware est placé uniquement sur le groupe `/api/v1`, avant
l'authentification, pour ajouter également les en-têtes aux erreurs v1.
En-têtes exacts obtenus :

```http
Deprecation: true
Sunset: Wed, 30 Jun 2027 23:59:59 GMT
Link: </api/v2/commandes>; rel="successor-version"
```

Les [commandes curl exécutées et en-têtes observés](rest-deprecation-curl.txt)
couvrent les six opérations v1, la v2, `/commandes`, `/login`, les réponses
401 v1/v2 et `/api/v9/commandes`. L'annexe conserve les lignes HTTP pertinentes ;
les chemins privés et l'origine locale sont remplacés par `$CURL_CONFIG`,
`$HEADERS`, `$BASE`. La connexion préalable et les corps HTML contenant des
jetons sont omis. Aucun cookie, mot de passe ou jeton réel n'est divulgué.

Résultats :

- `bash tests/deprecation.sh` : 12 cas HTTP réussis ; les trois en-têtes sont
  présents sur la v1 testée (200, 201, 400, 401, 404, 204), absents sur les réponses
  v2 testées (200, 401) et les pages Web testées (200).
- `/api/v9/commandes` : `HTTP/1.1 404 Not Found`,
  `Content-Type: application/json`, corps exact `{"erreur":"Route introuvable."}`.
- `bash tests/v1.sh` : liste 200, détail 200, 404, création 201, validation 400,
  suppression 204 : **6/6 réussis**. Les douze comparaisons `diff -u` des corps et
  statuts réussissent, sans changement d'un octet. Les 13 fichiers de référence
  ont aussi leurs sommes SHA-256 inchangées.
- `bash tests/v2.sh` : **27/27 cas HTTP réussis**, sans en-têtes de dépréciation.
- `composer check` : PHPUnit **139 tests, 1 508 assertions** réussis ; l'analyse
  initiale est bloquée par l'interdiction d'ouvrir un port local dans le bac à sable.
  `composer analyse`, relancé avec cet accès, réussit : **aucune erreur**, niveau 8.

Aucun problème fonctionnel restant. Chaque exécution HTTP utilise une nouvelle
base SQLite temporaire et ses sessions privées. Base réelle préservée, aucune
migration, aucun commit/push, aucun audit général ni travail sur la partie 9.
