# Modules natifs — parité PrestaShop 8

## Contexte

Les 9 suites de démo sur les modules natifs (lots 1 à 4, PR #179, #182, #183, #184) tournent sur PS9. Sur PS8, elles s'arrêtent dès `importPage` : la résolution des pages est stricte (`Pages\v8\…\Page` doit exister) et v8 n'a ni pages de configuration de modules, ni `FrontOffice\Wishlist`. De plus, `v8\FrontOffice\Page` hérite de `Common` et non de v9 : le bloc newsletter lui manque.

Boutique de validation : `https://8.1.7.test/` (sources `~/Documents/PrestaShop/8.1.7`). Elle est en Classic et en français par défaut (fr = langue 1, BO de l'employé en français), avec une politique de mot de passe « fort » (score 3). Les 9 modules y sont installés et actifs. Les versions sont celles de PS 9.0, à trois exceptions près :

| Module | 8.1.7 | 9.0 |
|---|---|---|
| ps_facetedsearch | 3.16.1 | 4.0.0 |
| ps_imageslider | 3.1.4 | 3.2.1 |
| blockwishlist | 3.0.1 | 3.0.2 |

## Approche retenue

Des classes v8 minces qui étendent leur homologue v9. Les exécutions réelles sur 8.1.7 décident ensuite des surcharges.

- Nouvelles classes vides :
  - `Pages/v8/BackOffice/Modules/{Blockwishlist,EmailSubscription,FacetedSearch,ProductComments,CustomText,FeaturedProducts,ImageSlider}/Page` ;
  - `Pages/v8/FrontOffice/Wishlist/Page`.
- `Pages/v8/FrontOffice/Page` étend désormais `v9\FrontOffice\Page`, ce qui lui apporte le bloc newsletter.
- On ne surcharge dans `src/Pages/v8` que ce qu'un échec réel sur 8.1.7 démontre : sélecteurs, parcours, messages FO. Chaque surcharge est commentée avec la différence PS8 qui la justifie.
- Les suites restent indépendantes de la version. On ne les modifie qu'en dernier recours, sans test de version, et a minima : la session v7 travaille sur les mêmes fichiers.

Écartées :

- Diff préalable des templates des modules : coûteux, et aveugle au comportement à l'exécution.
- Remontée des pages v9 dans `Common` : refactor large, en conflit avec la parité v7 menée en parallèle.

## Exécution

Les variables d'environnement passées en ligne de commande priment sur `.env.local` (Dotenv immuable). On ne modifie donc pas `.env.local` : on passe sur chaque commande `PRESTAFLOW_PS_VERSION=8.1.7`, `PRESTAFLOW_LOCALE=fr`, `PRESTAFLOW_FO_URL=https://8.1.7.test/` et `PRESTAFLOW_BO_URL=https://8.1.7.test/admin-dev/`.

Le mot de passe de l'administrateur de 8.1.7 a été aligné sur celui de `.env.local`, à la demande de l'utilisateur.

## Validation

- Test unitaire `tests/Unit/Pages/V8ModulePagesTest` :
  - chaque page v8 des suites se résout via `importPage` en 8.1.7 et étend sa page v9 ;
  - les surcharges v8 portent leurs sélecteurs.
- Chacune des 9 suites passe deux fois de suite sur 8.1.7 (Classic, fr).
- La boutique retrouve son état initial : un dump de la base a été pris avant les exécutions, et on le restaure à la fin.
- La suite Unit est verte.

## Différences PS8 constatées sur 8.1.7 (surcharges v8)

| Page v8 | Différence PS8 | Surcharge |
|---|---|---|
| `BackOffice\Modules` | Le script du Module Manager ne garde que 6 cartes par catégorie dans le DOM. La recherche est un widget pstagger qui masque `#module-search-bar`. | `searchModule()` remplit `.pstaggerAddTagInput` et déclenche un `keypress` Entrée en jQuery. |
| `BackOffice\ShopParameters\Search` | Les alias sont une HelperList legacy (`AdminSearchConf`), une ligne par alias, sans onglet Alias. Le formulaire prend la liste des alias du terme, séparée par des virgules. | `goTo`, `findTermOf`, `addAlias`, `removeAlias` réécrits pour la liste legacy. |
| `BackOffice\Contacts` | La classe du lien de ligne reprend le libellé traduit (`grid-supprimer-row-link`). La suppression passe par `window.confirm()`, pas par une modale. | Nouveau hook protégé `clickRowDelete()` dans v9 (comportement inchangé), surchargé en v8. |
| `FrontOffice\Listing` | Avec blockwishlist 3.0.1, le toast précédent reste `.isActive`, et la modale de choix de liste est cliquée pendant son fondu. | `addToWishList()` attend la fin du toast précédent, reclique la liste jusqu'au toast, puis attend que le cœur passe à « favorite ». |
| `FrontOffice\Home` | Le bloc ps_featuredproducts de la Classic 8 n'a pas de `data-type`. Les autres blocs ajoutent `mt-3`. | `featuredProduct` = `section.featured-products:not(.mt-3) article`. |

Les autres pages v8 (configurations de modules, Wishlist, FrontOffice) étendent v9 sans aucune surcharge.

Corrections de l'environnement 8.1.7, hors code :

- `modules/blockwishlist` était un lien symbolique cassé. Il a été remplacé par la release officielle v3.0.1, la version enregistrée en base.
- Le cache Symfony a été vidé : le routeur ne connaissait plus les routes du module.

## Hors périmètre

- Hummingbird, absent de PS8.
- La parité v7 (autre session).
- La documentation prestaflow.io.
