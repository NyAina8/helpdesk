# HelpDesk — rapport UI/UX

## Réalisations

- Identité originale : symbole SVG crochets/assistance, bleu nuit et vert pétrole, police système, variables et composants communs.
- Même design sur les vues Twig et PHP, y compris les cinq écrans d’authentification, erreurs, confirmations, profil et journaux.
- Navigation groupée et adaptée aux rôles, état actif, menu mobile natif, lien d’évitement. Déconnexion disponible dans le menu sur téléphone.
- Tableaux dans des régions nommées et défilantes au clavier, indication de défilement lorsque nécessaire ; filtres associés à leurs labels sans modifier leurs valeurs.
- Champs, boutons, badges textuels, graphiques SVG, états vides, succès, erreurs, chargements et messages réseau harmonisés. États survol, focus, actif et désactivé, couleurs forcées et réduction de mouvement prévus.
- Traductions anglaises manquantes des libellés concernés complétées ; aucune traduction de données saisies par les utilisateurs.

Les règles métier, les contrôleurs métier, les routes, les protections CSP/CSRF et les permissions n’ont pas été modifiés. La seule modification de configuration expose aux vues PHP le préfixe d’URL déjà utilisé par Twig pour charger les mêmes ressources locales.

## Charte et maquettes

Voir [CHARTE_GRAPHIQUE.md](../../CHARTE_GRAPHIQUE.md) pour les valeurs, leurs justifications et les sources WCAG primaires. Les espacements, rayons et points de rupture sont explicitement des choix internes ; les seuils de contraste et de taille des cibles sont reliés à leurs critères sources.

Ouvrir [index.html](index.html) : **59 captures PNG, 35 familles d’écrans/états**, issues de Chrome sur données synthétiques, dont les principales pages en ordinateur et téléphone, des variantes anglaises/par rôle, et les états hors ligne, réponse perdue et succès. Les images peuvent être ouvertes en pleine résolution. Les captures ne proviennent jamais de la base réelle.

## Contrastes réellement calculés

Les couleurs calculées du rendu Chrome ont été collectées dans [mesures.json](mesures.json) ; les calculs complémentaires des variables sont dans [contrastes.json](contrastes.json). Formule de luminance sRGB et sélection du fond décrites dans la charte.

| Usage | Premier plan / fond | Rapport |
|---|---|---|
| Texte principal | `#18333d` / `#ffffff` | 13.293:1 |
| Texte secondaire | `#536773` / `#ffffff` | 5.906:1 |
| Texte secondaire / en-tête tableau | `#536773` / `#edf2f4` | 5.234:1 |
| Lien et bouton principal | `#006b5f` / `#ffffff` | 6.425:1 |
| Navigation | `#ffffff` / `#102d38` | 14.438:1 |
| Navigation secondaire | `#bdd1d8` / `#102d38` | 9.127:1 |
| Navigation active | `#ffffff` / `#214a55` | 9.654:1 |
| Erreur | `#b42318` / `#fff0ed` | 5.929:1 |
| Avertissement | `#7a4300` / `#fff5df` | 7.367:1 |
| Focus | `#a85400` / `#ffffff` | 5.339:1 |
| Bordure des champs | `#74858d` / `#ffffff` | 3.831:1 |

Le plus petit rapport textuel observé dans les scénarios UI est **5,234:1**, au-dessus de 4,5:1 pour le texte normal et de 3:1 pour le grand texte. Les contrôles désactivés et les séparateurs purement décoratifs sont distingués des éléments soumis aux seuils. Le focus est également signalé par un contour et les statuts par leur texte.

## Vérifications réellement exécutées

| Vérification | Résultat final |
|---|---|
| Chrome UI, données synthétiques, base/profil temporaires | **316 vérifications réussies**, aucun échec enregistré dans `mesures.json` |
| Formats de fenêtre Chrome | **1440×1000, 768×1024, 390×844, 320×812 CSS px** |
| Pages principales | Authentification, tableau de bord, clients/produits/commandes/tickets (listes, détails et formulaires), profil, corbeilles, confirmation, journaux, utilisateurs, notifications vides et erreur 404 |
| FR/EN et rôles | Langue provenant de la préférence en base ; administrateur, gestionnaire et employé, avec contrôle de navigation Twig et PHP |
| Clavier Chrome | Ouverture native du menu avec Entrée, focus visible, lien d’évitement vers `main`, déplacement horizontal du tableau avec la flèche droite |
| Filtres et graphiques | Filtre stock bas sélectionné, recherche temporisée avec résultat vide côté serveur ; graphiques présents dans les parcours et redimensionnés, détails chiffrés conservés |
| Erreurs JavaScript / CSP pendant le parcours UI | **0** |
| Chrome réseau avec le design, à 390×844 | **22 vérifications réussies** : simulation hors ligne via CDP, réponse interrompue après commit pour tickets, fiches et commandes, reprise sans doublon, champs conservés, contrôle CSRF et permissions |
| JavaScript ciblé | **19 tests réussis**, 0 échec : feedback/réseau et recherche temporisée |
| PHPUnit ciblé | **59 tests réussis, 523 assertions** : rendu partagé, profil/traduction, tableau de bord, alertes, corbeilles, filtres et nonce/CSP |
| PHPStan niveau 8 | Analyse sans erreur ; mode `--debug` pour ne pas utiliser de serveur de calcul local interdit par le sandbox |

L’inspection visuelle des captures a notamment couvert connexion, tableau de bord, profil anglais mobile, produits mobile et les principaux tableaux. Les régressions de cadre/grille identifiées pendant cette inspection ont été corrigées avant le parcours final.

Commandes reproductibles (les tests navigateur nécessitent Chrome installé, Node avec WebSocket natif et l’autorisation d’un serveur local) :

```sh
node tests/browser/ui.cjs
UI_MOBILE=1 UI_CAPTURE=1 node tests/browser/network.cjs
node --test tests/js/feedback.test.cjs tests/js/search.test.cjs
composer test -- --filter 'HomeControllerTest|ProfileTest|TranslatorTest|TicketDashboardFiltersTest|FeedbackTest|SecurityHeadersMiddlewareTest|TicketTrashControllerTest|AlertesCommercialesTest|CorbeilleCommercialeTest'
composer analyse -- --debug
```

La suite navigateur UI recrée les captures et mesures UI. Le scénario réseau produit les trois captures d’état supplémentaires avec `UI_CAPTURE=1`. Les bases et profils temporaires sont détruits en fin de scénario. Aucun test ne nécessite ni ne modifie la base réelle.

## Fichiers

Créés :

- `CHARTE_GRAPHIQUE.md`
- `public/css/helpdesk.css`
- `public/img/helpdesk-mark.svg`
- `public/js/ui.js`
- `tests/browser/ui.cjs`
- `docs/maquettes/index.html`
- `docs/maquettes/gallery.css`
- `docs/maquettes/mesures.json`
- `docs/maquettes/contrastes.json`
- `docs/maquettes/RAPPORT_UI.md`
- `docs/maquettes/*.png` : 59 captures.

Modifiés :

- `app/Utils/translations.en.json`
- `app/config/services.php`
- `app/views/admin/journal.twig`
- `app/views/auth/email.php`
- `app/views/auth/login.php`
- `app/views/auth/register.php`
- `app/views/auth/reset.php`
- `app/views/auth/verify.php`
- `app/views/commandes/detail.twig`
- `app/views/commandes/liste.twig`
- `app/views/commerce/corbeille.twig`
- `app/views/commerce/liste.twig`
- `app/views/commerce/purge.twig`
- `app/views/errors/feedback.twig`
- `app/views/layout.twig`
- `app/views/layouts/footer.php`
- `app/views/layouts/header.php`
- `app/views/partials/courbe_commandes.twig`
- `app/views/partials/navigation.twig`
- `app/views/tickets/deletion_journal.twig`
- `app/views/tickets/index.php`
- `app/views/tickets/show.php`
- `app/views/tickets/trash.twig`
- `app/views/utilisateurs/index.php`
- `tests/Unit/FeedbackTest.php`
- `tests/browser/network.cjs`

## Limites et travaux restants

- Aucun blocage détecté dans les parcours ciblés. Aucune migration, aucun framework ou service payant ajouté ; aucune modification de logique métier, aucun commit/push automatique, aucune mise en œuvre des étapes 5 ou 6.
- Vérifications sur Chrome avec dimensions émulées, sans test sur téléphone physique, Safari/Firefox ni lecteur d’écran. Une validation manuelle complète des critères WCAG applicables avec technologies d’assistance reste à prévoir avant toute affirmation de conformité globale AA.
- Les tableaux larges se parcourent horizontalement dans leur région ; toutes les colonnes sont conservées. Ce choix est documenté, il ne s’agit pas d’un débordement global de la page.
- La conservation réseau demeure celle de l’existant : DOM/mémoire de la page, sans persistance des mots de passe/jetons. Un rechargement volontaire peut perdre la saisie ; le design ne change pas ce périmètre.
