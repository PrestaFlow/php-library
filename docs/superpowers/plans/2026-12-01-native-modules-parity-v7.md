# Plan — Modules natifs, parité PrestaShop 1.7

Spec : `docs/superpowers/specs/2026-12-01-native-modules-parity-v7-design.md`.

Boutique : `https://1.7.8.9.test/` (Classic, fr + en, mode debug). Chaque run passe la version et l'URL par l'environnement, sans toucher au `.env.local` :

```
PRESTAFLOW_PS_VERSION=1.7.8.9 PRESTAFLOW_FO_URL=https://1.7.8.9.test/ PRESTAFLOW_BO_URL=https://1.7.8.9.test/admin-dev/ \
PRESTAFLOW_LOCALE=fr PRESTAFLOW_PREFIX_LOCALE=true PRESTAFLOW_THEME=classic php bin/prestaflow run src/Tests/Suites/Modules/<Suite>.php
```

## Étape 0 — Boutique

- [x] Diagnostic du 500 : base `1789` sans fichiers de données, aucune sauvegarde.
- [x] Réinstallation (accord de l'utilisateur), ajout de l'anglais, dump de référence pris juste après.
- [x] Cache vidé après l'ajout de l'anglais (le menu gardait des liens sans `/fr/`).

## Étape 1 — Pages v7 manquantes

- [x] Créer en v7, en héritant de v9 :
  - `BackOffice\Modules\{Blockwishlist, EmailSubscription, FacetedSearch, ProductComments, CustomText, FeaturedProducts, ImageSlider}` ;
  - `BackOffice\Contacts` et `BackOffice\ShopParameters\Search` ;
  - `FrontOffice\Wishlist`.
- [x] `v7\FrontOffice\Page` hérite de `v9\FrontOffice\Page` (bloc newsletter).
- [x] Run de découverte des 9 suites : Newsletter, ProductComments, CustomText et ImageSlider passent telles quelles.

## Étape 2 — Surcharges v7

- [x] `v7\BackOffice\Modules\Page` : recherche par `.pstaggerAddTagInput` + `focusout`, et `isInstalled()` = carte listée.
- [x] `v7\BackOffice\ShopParameters\Search\Page` : liste legacy des alias (ajout, filtre, suppression par `confirm_link`, terme normalisé).
- [x] `v9\BackOffice\Contacts\Page` : sélecteur `rowDeleteLink` indépendant du nom traduit de l'action.
- [x] `v7\FrontOffice\Home\Page` : `featuredProduct` = section sans `mt-3`.
- [x] `v7\FrontOffice\Listing\Page` : ajout à la wishlist avec attentes plus longues, clic JS sur la liste, attente du cœur `favorite`.
- [x] `v7\BackOffice\Modules\Blockwishlist\Page` : Statistiques par la route voisine de la configuration, avec le même `_token`.

## Étape 3 — Tests unitaires

- [x] `tests/Unit/Pages/V7NativeModulesTest.php` : existence et héritage des pages, sélecteurs surchargés et hérités, logique pure.
- [x] Suite `Unit` complète (966 tests ; 1 avertissement préexistant dans `CheckoutRobustnessTest`, 1 test sauté à cause du `.env` local).

## Étape 4 — Validation réelle

- [x] Les 9 suites passent sur `1.7.8.9.test`, deux fois de suite.
- [x] Boutique remise dans son état de référence (dump rechargé, données identiques).

## Étape 5 — Livraison

- [ ] Commit et PR vers `dev`, seulement sur l'accord de l'utilisateur.
