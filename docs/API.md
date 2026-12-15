# API REST HelpDesk — v1 et v2

## Accès et règles communes

Les URL ci-dessous partent de la racine du site. Les exemples utilisent
`BASE=http://localhost:8000` ; adapter l'adresse au serveur utilisé.

L'authentification utilise une session. Ouvrir `GET /login`, puis envoyer le
formulaire à `POST /login` avec `email`, `mot_de_passe` et son `csrf_token`.
Conserver les cookies de session. Après connexion, le formulaire de `/profil`
permet de récupérer le jeton CSRF courant.

Dans les exemples, `$CURL_CONFIG` désigne un fichier curl privé contenant les
cookies de cette session, `X-CSRF-Token` et `Content-Type: application/json`.
Le CSRF est obligatoire pour POST, PUT et DELETE. Aucun secret réel n'est fourni.

- POST accepte `id_client` (entier positif) et éventuellement `lignes`.
  Chaque ligne contient `id_produit` et `quantite` (entiers positifs).
- POST exige `Idempotency-Key` : 1 à 128 caractères parmi lettres, chiffres,
  point, tiret et soulignement. Rejouer une clé pour le même utilisateur et la
  même version retrouve la commande, avec HTTP 201, tant qu'elle n'est pas archivée.
  La même clé utilisée en v1 et en v2 ne désigne pas la même création.
- PUT exige `id_client` et `version`. Lire `X-Commande-Version` dans la réponse
  GET détail, POST ou PUT, puis transmettre sa valeur dans le champ JSON `version`.
  Une version périmée donne 409. `lignes` absent conserve les lignes ; `[]` les vide ;
  une liste fournie les synchronise. La version n'est pas incluse dans le JSON retourné.
- Le serveur calcule le montant depuis les lignes et leurs prix enregistrés.
  Les champs inconnus, dont montant, date et statut dans le corps, sont refusés.
  La création produit un brouillon ; seuls les brouillons actifs sont modifiables.
  Les écritures passent par les transactions existantes. Un brouillon ne débite pas le stock.
- EMPLOYE peut créer, consulter ses commandes actives et modifier ses brouillons.
  ADMIN et GESTIONNAIRE peuvent consulter toutes les commandes et archiver.
- DELETE archive une commande terminée ou annulée. Il conserve les données et les
  lignes ; une répétition autorisée renvoie encore 204. Les archives disparaissent
  des listes, mais restent consultables par leur identifiant pour ADMIN/GESTIONNAIRE.
  Ces API ne proposent pas de route de changement de statut ni de restauration.

## Routes

`{id}` est un identifiant numérique. Les deux versions proposent exactement ces
cinq opérations. Les codes ci-dessous donnent les succès et les erreurs métier.
Toutes peuvent aussi renvoyer 401 (session absente), 403 (permission ou CSRF),
500 (erreur interne). Une méthode non prise en charge renvoie 405.

| Méthode | URL | Description | Codes |
|---|---|---|---|
| GET | `/api/v1/commandes` | Lister les commandes actives autorisées, sans pagination | 200 |
| GET | `/api/v1/commandes/{id}` | Lire une commande autorisée | 200, 404 |
| POST | `/api/v1/commandes` | Créer un brouillon ou rejouer sa création | 201, 400, 409 |
| PUT | `/api/v1/commandes/{id}` | Modifier un brouillon actif | 200, 400, 404, 409 |
| DELETE | `/api/v1/commandes/{id}` | Archiver une commande terminée ou annulée | 204, 404, 409 |
| GET | `/api/v2/commandes` | Lister avec pagination et filtre de statut | 200, 400 |
| GET | `/api/v2/commandes/{id}` | Lire une commande autorisée | 200, 404 |
| POST | `/api/v2/commandes` | Créer un brouillon ou rejouer sa création | 201, 400, 409 |
| PUT | `/api/v2/commandes/{id}` | Modifier un brouillon actif | 200, 400, 404, 409 |
| DELETE | `/api/v2/commandes/{id}` | Archiver une commande terminée ou annulée | 204, 404, 409 |

400 signale une entrée invalide. 409 signale notamment une version périmée,
un stock insuffisant ou une opération incompatible avec l'état de la commande.
POST 201 fournit aussi `Location` vers la commande créée. DELETE 204 a un corps vide.

## Exemples curl et réponses

Les réponses sont issues des [traces v1](rest-v1-curl.txt) et
[traces v2](rest-v2-curl.txt), sur des bases de test séparées : quatre commandes
initiales, puis création de la commande 5 et archivage de la commande 4.
Les identifiants et montants dépendent des données. Les commandes ci-dessous
reprennent les requêtes utiles ; `-i` permet aussi de voir les en-têtes.
Le PUT v1, absent des anciennes traces, a été vérifié séparément par curl sur
une nouvelle base temporaire avec les mêmes données. Les réponses JSON sont
recopiées sans modification. Les exemples d'écriture sont à utiliser sur une base de test.

### v1

**Liste**

```sh
curl -sS --config "$CURL_CONFIG" -X GET "$BASE/api/v1/commandes"
```

HTTP 200

```json
[{"id":4,"client":"Client fictif 01","montant":160000,"statut":"annulee","date_cmd":"2026-12-01"},{"id":3,"client":"Client fictif 01","montant":160000,"statut":"terminee","date_cmd":"2026-12-01"},{"id":2,"client":"Client fictif 01","montant":160000,"statut":"confirmee","date_cmd":"2026-12-01"},{"id":1,"client":"Client fictif 01","montant":160000,"statut":"brouillon","date_cmd":"2026-12-01"}]
```

**Détail**

```sh
curl -sS --config "$CURL_CONFIG" -X GET "$BASE/api/v1/commandes/1"
```

HTTP 200

```json
{"id":1,"client":"Client fictif 01","montant":160000,"statut":"brouillon","date_cmd":"2026-12-01"}
```

**Création**

```sh
curl -sS --config "$CURL_CONFIG" -X POST "$BASE/api/v1/commandes" -H 'Idempotency-Key: test-creation' --data-raw '{"id_client":1,"lignes":[]}'
```

HTTP 201

```json
{"id":5,"client":"Client fictif 01","montant":0,"statut":"brouillon","date_cmd":"2026-12-01"}
```

**Modification**

```sh
curl -sS --config "$CURL_CONFIG" -X PUT "$BASE/api/v1/commandes/5" --data-raw '{"id_client":1,"version":1,"lignes":[{"id_produit":11,"quantite":2}]}'
```

HTTP 200

```json
{"id":5,"client":"Client fictif 01","montant":90000,"statut":"brouillon","date_cmd":"2026-12-01"}
```

**Archivage**

```sh
curl -sS --config "$CURL_CONFIG" -X DELETE "$BASE/api/v1/commandes/4"
```

HTTP 204, corps vide (aucun JSON).

### v2

**Liste**

```sh
curl -sS --config "$CURL_CONFIG" -X GET "$BASE/api/v2/commandes"
```

HTTP 200

```json
{"data":[{"id":4,"client":"Client fictif 01","montant":{"valeur":160000,"devise":"MGA"},"statut":"annulee","date_commande":"2026-12-01"},{"id":3,"client":"Client fictif 01","montant":{"valeur":160000,"devise":"MGA"},"statut":"terminee","date_commande":"2026-12-01"},{"id":2,"client":"Client fictif 01","montant":{"valeur":160000,"devise":"MGA"},"statut":"confirmee","date_commande":"2026-12-01"},{"id":1,"client":"Client fictif 01","montant":{"valeur":160000,"devise":"MGA"},"statut":"brouillon","date_commande":"2026-12-01"}],"meta":{"page":1,"limite":10,"total":4}}
```

**Détail**

```sh
curl -sS --config "$CURL_CONFIG" -X GET "$BASE/api/v2/commandes/1"
```

HTTP 200

```json
{"id":1,"client":"Client fictif 01","montant":{"valeur":160000,"devise":"MGA"},"statut":"brouillon","date_commande":"2026-12-01"}
```

**Création**

```sh
curl -sS --config "$CURL_CONFIG" -X POST "$BASE/api/v2/commandes" -H 'Idempotency-Key: test-creation' --data-raw '{"id_client":1,"lignes":[]}'
```

HTTP 201

```json
{"id":5,"client":"Client fictif 01","montant":{"valeur":0,"devise":"MGA"},"statut":"brouillon","date_commande":"2026-12-01"}
```

**Modification**

```sh
curl -sS --config "$CURL_CONFIG" -X PUT "$BASE/api/v2/commandes/5" --data-raw '{"id_client":1,"version":1,"lignes":[{"id_produit":11,"quantite":2}]}'
```

HTTP 200

```json
{"id":5,"client":"Client fictif 01","montant":{"valeur":90000,"devise":"MGA"},"statut":"brouillon","date_commande":"2026-12-01"}
```

**Archivage**

```sh
curl -sS --config "$CURL_CONFIG" -X DELETE "$BASE/api/v2/commandes/4"
```

HTTP 204, corps vide (aucun JSON).

### Pagination et filtre v2

`page` commence à 1 (défaut : 1). `limite` vaut de 1 à 100 (défaut : 10).
`meta.total` compte les commandes actives autorisées après filtrage, avant
pagination. Une page au-delà des résultats donne `data: []`.
Le filtre `statut` accepte `brouillon`, `confirmee`, `terminee`, `annulee`.
La v1 ne prend pas ces paramètres en compte. La v2 lit uniquement `page`,
`limite` et `statut` : les filtres des pages Web ne sont pas tous disponibles dans l'API.

```sh
curl -sS --config "$CURL_CONFIG" "$BASE/api/v2/commandes?statut=confirmee&limite=1"
```

HTTP 200

```json
{"data":[{"id":2,"client":"Client fictif 01","montant":{"valeur":160000,"devise":"MGA"},"statut":"confirmee","date_commande":"2026-12-01"}],"meta":{"page":1,"limite":1,"total":1}}
```

### Erreurs observées

Commande absente (HTTP 404) :

```sh
curl -sS --config "$CURL_CONFIG" "$BASE/api/v1/commandes/999999"
curl -sS --config "$CURL_CONFIG" "$BASE/api/v2/commandes/999999"
```

v1 :

```json
{"erreur":"Commande introuvable."}
```

v2 :

```json
{"erreur":{"code":"INTROUVABLE","message":"Commande introuvable."}}
```

Client invalide (HTTP 400) :

```sh
curl -sS --config "$CURL_CONFIG" -X POST "$BASE/api/v1/commandes" -H 'Idempotency-Key: test-validation' --data-raw '{"id_client":999999}'
curl -sS --config "$CURL_CONFIG" -X POST "$BASE/api/v2/commandes" -H 'Idempotency-Key: test-validation' --data-raw '{"id_client":999999}'
```

v1 :

```json
{"erreur":"Choisissez un client actif."}
```

v2 :

```json
{"erreur":{"code":"VALIDATION_ERREUR","message":"Choisissez un client actif.","champs":{"id_client":"Choisissez un client actif."}}}
```

En v2, `champs` est présent pour la validation. Certaines erreurs portent sur
`commande` (corps global) ou `page/statut` (filtres), sans détail par champ individuel.
Une version inconnue, par exemple `/api/v9/commandes`, renvoie HTTP 404 en JSON :
`{"erreur":"Route introuvable."}`, comme le montre la [trace de dépréciation](rest-deprecation-curl.txt).

## Différences entre v1 et v2

| Élément | v1 | v2 |
|---|---|---|
| Liste | Tableau JSON direct | Objet avec `data` et `meta` |
| Date de création | `date_cmd` | `date_commande` |
| Montant | Entier en ariary, par exemple `160000` | `{"valeur":160000,"devise":"MGA"}` |
| Pagination | Aucune | `page`, `limite`, `meta.total` |
| Filtre de statut | Aucun | `statut` |
| Erreur | `{"erreur":"message"}` | `erreur` contient `code`, `message` et `champs` pour la validation |
| Dépréciation | Trois en-têtes annoncés ci-dessous | Aucun en-tête de dépréciation |

Session, CSRF, permissions, règles d'écriture, version de commande et archivage
logique suivent les mêmes règles dans les deux versions.

## Calendrier de dépréciation

| Échéance | Situation |
|---|---|
| Au 15 décembre 2026 | v1 dépréciée et encore disponible ; migration vers v2 recommandée |
| 30 juin 2027 à 23:59:59 GMT | Date de Sunset annoncée pour v1 |

Le groupe v1 ajoute ces en-têtes, y compris aux erreurs testées :

```http
Deprecation: true
Sunset: Wed, 30 Jun 2027 23:59:59 GMT
Link: </api/v2/commandes>; rel="successor-version"
```

Ils sont absents de v2 et des pages Web testées. Le code annonce cette échéance ;
il ne désactive pas automatiquement v1 après cette date.

## Migrer vers v2 en cinq étapes

1. Remplacer `/api/v1` par `/api/v2`, en conservant session, CSRF et permissions.
2. Lire les listes dans `data`, puis gérer `meta`, `page`, `limite` et le filtre `statut`.
3. Remplacer `date_cmd` par `date_commande` et lire `montant.valeur` avec `montant.devise`.
4. Lire `erreur.code`, `erreur.message` et `erreur.champs` pour la validation.
5. Conserver `version` et l'archivage ; éviter de rejouer un POST v1 en v2, car les clés sont séparées.
