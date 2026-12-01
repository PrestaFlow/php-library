# Modules natifs — parité PrestaShop 1.7

## Contexte

Les 9 suites démo sur les modules natifs (lots 1 à 4, PR #179, #182, #183, #184) tournent sur PS9. Ce document les porte sur PrestaShop 1.7, validées en réel sur la boutique locale `https://1.7.8.9.test/` (Classic, `PRESTAFLOW_LOCALE=fr`). La parité v8 avance en parallèle, sur `8.1.7.test`.

Les suites restent **indépendantes de la version** : aucune ne change. Tout passe par des pages v7 qui héritent de leur pendant v9 et ne surchargent que ce que 1.7 rend autrement.

## Boutique de validation

La boutique `1.7.8.9.test` renvoyait une erreur 500 : sa base `1789` avait perdu ses fichiers de données (dictionnaire MySQL 8 sans `.ibd`, aucune sauvegarde), et `parameters.php` pointait sur un MySQL 5.7 vide. Elle a été réinstallée (accord de l'utilisateur) :

- `install-dev/index_cli.php` (PHP 7.4), données de démo, Classic ;
- langue par défaut : français, plus l'anglais ;
- base `1789` sur le MySQL 8 (port 3306) ;
- les 9 modules installés et actifs.

Elle tourne en mode debug (`_PS_MODE_DEV_`, réglage d'origine des sources). Une boutique multilingue préfixe ses URL (`/fr/`) : les runs passent `PRESTAFLOW_PREFIX_LOCALE=true`. Sans ce préfixe, le mode debug répond 200 avec une page « [Debug] This page has moved » au lieu d'une redirection.

Commande d'un run :

```
PRESTAFLOW_PS_VERSION=1.7.8.9 PRESTAFLOW_FO_URL=https://1.7.8.9.test/ PRESTAFLOW_BO_URL=https://1.7.8.9.test/admin-dev/ \
PRESTAFLOW_LOCALE=fr PRESTAFLOW_PREFIX_LOCALE=true PRESTAFLOW_THEME=classic php bin/prestaflow run src/Tests/Suites/Modules/<Suite>.php
```

## Versions des modules

| Module | 1.7.8.9 | 9.0 |
|---|---|---|
| blockwishlist | 2.1.2 | 3.0.2 |
| ps_emailsubscription | 2.7.1 | 2.8.2 |
| ps_facetedsearch | 3.12.1 | 4.0.0 |
| productcomments | 5.0.3 | 7.0.0 |
| contactform | 4.4.1 | 4.4.3 |
| ps_customtext | 4.2.1 | 4.2.1 |
| ps_featuredproducts | 2.1.4 | 2.1.5 |
| ps_imageslider | 3.1.3 | 3.2.1 |
| ps_searchbar | 2.1.3 | 2.1.4 |

Les écrans des modules ont gardé leur balisage entre ces versions : aucune page de configuration de module ne demande de surcharge.

## Différences constatées et réponse

1. **Pages absentes en v7.** Neuf pages BO de modules, `BackOffice\Contacts`, `BackOffice\ShopParameters\Search` et `FrontOffice\Wishlist` n'existaient pas en v7. Elles sont créées et héritent de v9. `FrontOffice\Page` (v7) hérite désormais de la page v9, qui porte le bloc newsletter, au lieu de `Common`.
2. **Module Manager : recherche.** En 1.7, `#module-search-bar` est transformé en saisie d'étiquettes par `jquery.pstagger`. Le champ visible est `.pstaggerAddTagInput`, et la liste se filtre quand il est validé. Le bouton de recherche n'a pas de gestionnaire. La page v7 remplit le champ et déclenche `focusout`.
3. **Module Manager : état « installé ».** Les cartes 1.7 n'ont pas de `data-installed` : l'onglet « Modules » ne liste que les modules installés. En v7, une carte présente vaut installation.
4. **Alias de recherche.** En 1.7, c'est une liste legacy (`AdminSearchConf`, table `alias`) sur la page Rechercher, sans onglet Alias, avec **une ligne par alias** : ajouter ou retirer un alias ne touche jamais les autres.
   - Ajout par le lien « Ajouter un alias » (jeton compris), champs `alias` et `search`.
   - Suppression : le lien est un `confirm_link(...)`. On suit l'URL lue dans `onclick` (`BackOfficePage::confirmLinkUrl`).
   - 1.7 enregistre le terme tel quel : la page v7 l'enregistre normalisé (minuscules, sans accents), comme PS9, et `findTermOf()` rend la même valeur sur les deux versions.
5. **Contacts : lien de suppression.** En 1.7.8, la classe du lien vient du nom **traduit** de l'action (`grid-supprimer-row-link`). La page v9 cherche désormais `a.grid-delete-row-link, a.js-submit-row-action[data-url*="/delete"]`, comme le fait déjà `BackOffice\Products`. Le changement vaut pour toutes les versions.
6. **Produits mis en avant (FO).** Classic 1.7 n'a pas de `data-type` sur les sections produits. Nouveautés, promotions, meilleures ventes… rendent toutes `section.featured-products`, avec une classe `mt-3` que seul le bloc de `ps_featuredproducts` n'a pas. La page v7 `Home` compte `#content section.featured-products:not(.mt-3) article`.
7. **Wishlist : ajout depuis le listing.** Même composant Vue qu'en 3.x, mais l'ajout est plus lent sur la boutique 1.7 (mode debug) : le toast arrive après l'attente par défaut d'une seconde, et le cœur ne passe à `favorite` qu'après le toast. La page v7 `Listing` :
   - attend la modale, puis le toast, plus longtemps ;
   - choisit la liste par un clic JS sur l'élément (le `@click` Vue se déclenche où qu'il soit), pas par un clic souris sur une modale encore en animation ;
   - attend que le cœur soit passé à `favorite` avant de rendre la main.
8. **Wishlist : onglet Statistiques.** PS 1.7 n'affiche les onglets d'en-tête que pour une entrée de menu de niveau 3, et l'onglet parent du module est masqué : `#subtab-WishlistStatisticsAdminController` n'existe pas. La page v7 `Blockwishlist` passe de la route `blockwishlist/configuration` à sa voisine `blockwishlist/statistics`, sur l'URL de la page de configuration. En 1.7, le `_token` d'une URL Symfony du BO est celui de l'employé, le même pour toutes les routes : on réutilise celui que porte l'URL, sans jamais le calculer.

## Décisions (avec l'utilisateur)

- **Module absent sur une boutique 1.7 : on garde la limite.** Le Module Manager 1.7 ne liste que les modules installés (l'onglet « Modules non installés » vient de `ps_mbo`, optionnel). `EnsureModule` sait donc activer un module installé mais désactivé, pas installer un module absent : il échoue sur « module X présent sur la boutique ». La limite est documentée dans `EnsureModule` et dans la page v7.
- **État final de la boutique : on recharge le dump.** Les suites laissent leurs fixtures par conception (clients de test, abonnés à la newsletter, liste d'envies). À la fin de la validation, on recharge le dump de la boutique pris juste après la réinstallation.

## Validation

- Tests unitaires PHPUnit (`tests/Unit/Pages/V7NativeModulesTest.php`) :
  - chaque page des suites existe en v7 et hérite de v9 ;
  - sélecteurs surchargés (recherche du Module Manager, alias legacy, produits mis en avant), et sélecteurs hérités inchangés ;
  - logique pure (script de recherche, lecture des lignes d'alias).
- Exécution réelle des 9 suites sur `1.7.8.9.test` (Classic), deux fois de suite.
- Suite `Unit` complète au vert.

## Hors périmètre

- Hummingbird (absent de PS 1.7).
- Parité v8 (session parallèle).
- Installation d'un module absent depuis le catalogue 1.7.
