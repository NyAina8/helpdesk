# HelpDesk — charte graphique

Identité : un outil de travail calme, précis et lisible pour une équipe de maintenance informatique. Cette livraison modifie la présentation et l’accessibilité des vues, sans modifier les règles métier, les permissions ou les traitements SQL.

## Identité et actifs

Le logo original associe des crochets de terminal et un signe d’assistance dans un carré arrondi. Le symbole est dans `public/img/helpdesk-mark.svg` ; la signature « HelpDesk » reste du texte sélectionnable. Il sert également de favicon. Aucune image sous licence, police distante, bibliothèque d’icônes ou ressource payante.

Le bleu nuit structure la navigation ; le vert pétrole identifie les actions principales. La couleur ne remplace jamais un libellé : les états conservent leur texte, les alertes leurs messages/icônes, la page active un trait et `aria-current`.

## Valeurs et justification

Les valeurs de design ci-dessous sont des décisions propres au projet, implémentées dans `public/css/helpdesk.css`, et non des chiffres présentés comme des normes.

| Élément | Valeur | Justification et source |
|---|---|---|
| Texte / texte secondaire | `#18333d` / `#536773` | Lisibilité sur surfaces claires ; contrôlée par les calculs sRGB décrits ci-dessous. |
| Fond / surface | `#f4f7f8` / `#ffffff` | Séparer le plan de travail des cartes et formulaires sans surcharge. |
| Navigation / sélection | `#102d38` / `#214a55` | Repère stable ; texte blanc, sélection également signalée par un trait. |
| Action / survol | `#006b5f` / `#00564d` | Couleur distinctive et contraste du texte blanc vérifié. |
| Erreur / avertissement | `#b42318` / `#7a4300` | Texte explicite, fonds `#fff0ed` / `#fff5df` et bordure latérale. |
| Bordure de contrôle | `#74858d` | Identification des champs sur fond blanc ; contraste non textuel mesuré. Les séparateurs décoratifs, plus clairs, ne portent pas d’information. |
| Focus | contour `3px`, décalage `3px`, `#a85400` ; blanc dans la navigation | Choix interne assurant une indication franche, sans retirer le focus natif par défaut. Voir WCAG 2.4.7 et 2.4.11. |
| Typographie | système : Apple, Segoe UI, sans-serif ; corps `1rem`, interligne `1.6` | Base usuelle de 16px à 100%, adaptable aux préférences du navigateur ; aucun chargement réseau. Il n’existe pas de minimum universel de 16px imposé par WCAG. |
| Titres | `1.75–2.25rem` ; sous-titres `1.25rem` | Hiérarchie visible sans titres disproportionnés ; dimensions relatives et retour à la ligne. |
| Espacements | base `0.25rem` ; paliers 4, 8, 12, 16, 24, 32, 48px à 100% | Grille interne de multiples de 4 pour aligner champs, cellules, cartes et marges. |
| Contrôles | hauteur minimale `44px` | Choix de confort tactile supérieur au minimum AA de 24px ; cohérent avec la cible renforcée 44px. Les liens de texte restent des liens dans leur contexte. |
| Coins / ombres | cartes 12px, contrôles 8px ; ombre 0/4/20px à 5% | Séparation visuelle discrète, décision esthétique interne. |
| Navigation ordinateur | largeur `16rem` (256px à 100%) | Place pour les libellés FR/EN, laissant la majorité de la largeur au contenu. |
| Adaptation | navigation à 64rem ; grille du tableau de bord à 75rem ; authentification à 40rem | Seuils internes fondés sur la place nécessaire au menu, aux cartes et aux colonnes, puis vérifiés dans Chrome ; ils ne ciblent pas des modèles de téléphone particuliers. |

## Composants communs

- Une feuille CSS pour Twig et PHP, chargée hors des blocs de styles optionnels, sous la CSP existante. Scripts externes avec nonce existant.
- Navigation groupée par activité, adaptée aux autorisations déjà fournies aux vues. Sur téléphone, élément natif `details/summary` ; utilisable au clavier, sans superposition ni piège de focus. Sans JS, le menu reste ouvert et accessible.
- Formulaires : labels associés, champs lisibles, erreurs textuelles, états désactivés, validation native préservée. Les filtres gardent leurs noms, valeurs, méthodes et temporisation existants.
- Tableaux sémantiques dans des régions défilantes nommées et accessibles au clavier. Les colonnes restent disponibles sur petit écran, sans masquer des données.
- Boutons, badges avec libellé, cartes, pagination, états vides, confirmations, succès, attentes et échecs réseau partagent les mêmes variables.
- Graphiques SVG redimensionnés sans modifier les données. Les listes et tableaux de valeurs existants restent disponibles.
- Respect de `prefers-reduced-motion` et de `forced-colors`. Aucun effet indispensable ne dépend d’une animation.

## Accessibilité et méthode de mesure

Références primaires consultées :

1. [WCAG 2.2, contraste du texte 1.4.3](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html) : 4,5:1 pour le texte normal, 3:1 pour le grand texte. Le test utilise 24px, ou 18,666px en gras, pour déterminer ce dernier ; aucune valeur inférieure au seuil n’est acceptée par arrondi.
2. [Taille des cibles 2.5.8](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html) : minimum AA de 24×24px avec exceptions ; le projet choisit 44px pour les boutons/champs principaux.
3. [Redistribution 1.4.10](https://www.w3.org/WAI/WCAG22/Understanding/reflow) : contrôle à 320px ; les tableaux de données constituent le cas bidimensionnel conservé dans une zone locale.
4. [Focus non masqué 2.4.11](https://www.w3.org/WAI/WCAG22/Understanding/focus-not-obscured-minimum.html) : contrôle clavier du menu, du lien d’évitement et du défilement des tableaux ; pas de barre mobile flottante qui masque le contenu.

`tests/browser/ui.cjs` mesure les couleurs calculées dans Chrome : conversion sRGB linéaire, luminance relative `0.2126 R + 0.7152 G + 0.0722 B`, puis `(Lclair + 0.05)/(Lsombre + 0.05)`. Le fond opaque est recherché dans les ancêtres ; les éléments masqués/décoratifs et contrôles désactivés sont exclus du test textuel. Les couleurs principales sont opaques ; les ombres ne servent pas de fond au texte. Les résultats sont conservés dans `docs/maquettes/mesures.json`.

Les chiffres mesurés et les résultats finaux sont récapitulés dans `docs/maquettes/RAPPORT_UI.md`. Ces vérifications ciblées ne constituent pas une certification exhaustive WCAG avec lecteurs d’écran et tous les navigateurs.

## Maquettes et maintenance

Ouvrir `docs/maquettes/index.html`. Les maquettes sont des captures du rendu réellement intégré sur données synthétiques : principales pages en 1440×1000 et 390×844, complétées par les contrôles 768×1024 et 320×812. Elles ne contiennent pas de données de la base réelle. Les formats FR et EN et les rôles font partie des scénarios.

Le catalogue `app/Utils/translations.en.json` conserve les traductions anglaises ; les libellés sources restent français. Les nouveaux éléments de navigation, d’authentification et les textes manquants des vues concernées utilisent le mécanisme existant. `public/js/ui.js` n’envoie aucune requête et ne stocke aucune donnée : il améliore la présentation, les associations de labels et l’indication de navigation active.
