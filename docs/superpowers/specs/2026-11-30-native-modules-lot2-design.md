# Modules natifs — Lot 2 : Recherche et Facettes (PS9)

## Contexte

Suite du chantier « suites démo sur les modules natifs » (voir `2026-11-30-native-modules-lot1-design.md`). Chaque suite sert à la fois de **démo**, d'**exemple à copier** et de **test de non-régression** : une configuration faite en BO, vérifiée par son effet en FO.

Ce lot couvre :

- **Recherche** (`ps_searchbar`)
- **Navigation à facettes** (`ps_facetedsearch`)

On développe en v9 d'abord. La parité v8/v7 viendra plus tard.

On réutilise les fondations du lot 1 :

- `BackOffice\Modules\Page` : état du module, installation, activation, lien « Configurer » qui porte le jeton ;
- le scénario `EnsureModule` ;
- le modèle des suites `WishlistTest` / `NewsletterTest` :
  - groupes `modules` / `demo` / `<module>` ;
  - rejouables ;
  - locale du run ;
  - aucun test sur le thème codé en dur.

On réutilise aussi l'existant de `dev` pour la recherche :

- la page `FrontOffice\Search` : `pickSearchWord`, `searchFromHeader`, `isSearchPage`, `countResults`, `hasResultProduct` ;
- le scénario `ProductSearch` (1.9.0), dont la suite Recherche reprend la façon de choisir un produit et un mot.

## Constats qui orientent le design

- **`ps_searchbar` n'a aucune page de configuration.** Il n'expose qu'un widget. La configuration BO qui change les résultats de recherche se trouve dans **Paramètres de la boutique > Rechercher**. Dans PS9, l'onglet Alias y est une grille Symfony (routes `admin_search_alias_*`, contrôleur hérité `AdminAliases`).
- **Les alias PS9 sont regroupés par terme recherché.** On édite et on supprime une ligne par `searchTerm`, avec une collection d'alias. Supprimer la ligne entière effacerait les alias que le marchand a déjà pour ce mot ; la boutique de démo, par exemple, a `bloose` et `blues` → `blouse`. La suite ne retire donc **que son propre alias**.
- **`ps_facetedsearch` a une vraie page de configuration.** Le réglage « Afficher le nombre de produits correspondants » (`PS_LAYERED_SHOW_QTIES`, formulaire `submitLayeredSettings`) affiche `(n)` à côté de chaque valeur de facette. Classic et Hummingbird le font tous les deux, mais pas toujours dans un `span.magnitude` : on lit donc le `(n)` dans le texte du libellé. L'enregistrement du réglage invalide le cache des blocs de filtres.
- **Facettes : points communs aux deux thèmes.** Classic comme Hummingbird ont :
  - `section.facet` ;
  - des liens et cases `js-search-link` / `data-search-url` ;
  - le bouton `.js-search-filters-clear-all` ;
  - une URL qui porte `q=` quand un filtre est actif.

  Le reste passe par les sélecteurs selon le thème (`src/Themes/hummingbird/9.0.json`).

## Approche retenue

Une suite par module, comme au lot 1. Chacune assemble :

- une page BO propre au module ou au réglage ;
- les pages FO existantes ou nouvelles.

Approches écartées :

- **Une suite unique « navigation catalogue ».** Plus courte, mais c'est un moins bon exemple à copier, et un échec masque l'autre.
- **Pour la recherche, l'autocomplétion seule.** Elle ne suit pas le principe « configuration BO → effet FO ».
- **Pour les facettes, la modification d'un modèle de filtres.** Le formulaire est lourd (arbre de catégories, contrôleurs), et un run interrompu laisse la boutique modifiée.

## Composants

### Pages BO (v9)

**`Pages/v9/BackOffice/ShopParameters/Search/Page`** (nouvelle) : Paramètres de la boutique > Rechercher, onglet Alias.

- `goTo()` : navigation par le menu (`#subtab-AdminParentSearchConf` / `#subtab-AdminSearchConf`). On n'utilise jamais d'URL construite à la main. Le lien de l'onglet Alias porte le jeton.
- `hasAlias(string $alias): bool` : filtre de la grille sur l'alias.
- `addAlias(string $alias, string $searchTerm): bool` :
  - on passe par « Ajouter un alias » (le lien de la page, avec jeton) ;
  - on saisit le terme recherché et l'alias, puis on enregistre ;
  - si le terme a déjà une ligne, PS la complète.
- `removeAlias(string $alias): bool` : retire **uniquement** cet alias.
  - On ouvre l'édition de la ligne du terme concerné.
  - On supprime l'entrée de la collection qui porte cet alias, puis on enregistre.
  - Si c'était le seul alias du terme, on supprime la ligne.
  - Sans effet (et `true`) quand l'alias n'existe pas.
- La logique pure est testée unitairement :
  - validation de l'alias : `[a-z0-9]` uniquement, ce qui évite d'avoir à échapper un sélecteur ou un filtre de grille ;
  - normalisation de la valeur lue (casse, espaces).

**`Pages/v9/BackOffice/Modules/FacetedSearch/Page`** (nouvelle) : on y arrive par `Modules\Page::openConfiguration('ps_facetedsearch')`.

- `isShowQuantities(): bool` : lit l'état du réglage.
- `setShowQuantities(bool $on): void`
- `save(): bool` : bouton `submitLayeredSettings`, puis attente du message de succès (alerte `.alert-success`, sans lire son texte traduit).

### Pages FO (v9, Classic et Hummingbird)

**`FrontOffice\Search`** (existante) : utilisée telle quelle. On ajoute au besoin un helper qui attend la page de résultats vide, pour l'étape « l'alias ne trouve rien ».

**`FrontOffice\Category`** (existante), enrichie d'un bloc facettes. Les facettes vivent sur la page catégorie ; on évite ainsi une page « fantôme » :

- `hasFacets(): bool`
- `getFacetValues(): array` : liste de `['facet' => libellé, 'label' => libellé sans compteur, 'count' => ?int, 'url' => data-search-url|href]`. On ne lit que les cases à cocher et les liens, pas les curseurs de prix.
- `hasQuantities(): bool` : au moins une valeur affiche `(n)`.
- `applyFacetValue(array $value): void` : clic sur la valeur, puis attente de `q=` dans l'URL et du rafraîchissement de la liste.
- `getActiveFilters(): array` : libellés des filtres actifs.
- `clearAllFilters(): void` : bouton « Tout effacer », puis attente d'une URL sans `q=`.
- `getTotalProducts(): int` : nombre de produits de toute la liste, pagination comprise. On prend le premier nombre du compteur `.total-products` (« Il y a 7 produits. »), sans dépendre de la phrase traduite. À défaut, on compte les miniatures.

La logique pure est testée unitairement :

- `parseCount('Blanc (3)')` → 3, et `parseCount('Blanc')` → `null` ;
- `pickFacetValue(array $values, int $total)` : première valeur telle que 0 < `count` < total, sinon `null`.

### Scénarios

Aucun nouveau scénario. `EnsureModule` suffit comme fixture.

## Suites (`Tests/Suites/Modules/`)

**`SearchTest`** : groupes `modules`, `demo`, `search`.

1. `EnsureModule(ps_searchbar)`
2. FO : choix d'un produit achetable et d'un mot de son nom (`pickSearchWord`, paramètre `searchWord` possible).
3. BO : retrait de l'alias `pfdemoalias` s'il reste d'un run interrompu. FO : la recherche par l'en-tête sur `pfdemoalias` ne trouve pas le produit.
4. BO : Paramètres de la boutique > Rechercher > ajout de l'alias `pfdemoalias` → le mot choisi.
5. FO : la recherche par l'en-tête sur `pfdemoalias` trouve le produit.
6. BO : retrait de l'alias. FO : `pfdemoalias` ne trouve plus le produit.

**`FacetedSearchTest`** : groupes `modules`, `demo`, `facetedsearch`.

1. `EnsureModule(ps_facetedsearch)`
2. BO : Module Manager → configuration. On mémorise l'état initial de « Afficher le nombre de produits », puis on l'active et on enregistre.
3. FO : ouverture d'une catégorie à facettes (paramètre `category`, sinon la catégorie découverte de la boutique). Si elle n'a pas de facettes, `SkipTestException` explicite. Chaque valeur affiche `(n)`.
4. FO : on applique une valeur de facette dont 0 < n < total. La liste compte n produits, le filtre actif s'affiche et l'URL porte `q=`.
5. FO : « Tout effacer » rend le total initial.
6. BO : on désactive le réglage. FO : les compteurs disparaissent. BO : si le réglage était actif au départ, on le remet.

Chaque suite porte une docblock qui explique le parcours et ce qu'il prouve, avec des libellés `it()` lisibles.

## État de la boutique et données

- Chaque suite fixe elle-même l'état dont elle a besoin et ne compte jamais sur une autre suite.
- `SearchTest` utilise un alias fixe, `pfdemoalias`. Il est nettoyé au début et à la fin ; les autres alias du marchand ne sont jamais touchés.
- `FacetedSearchTest` remet le réglage dans son état initial.

## Erreurs

- Module absent ou impossible à activer : le message explicite d'`EnsureModule`.
- Aucun mot de 4 lettres ou plus dans le nom du produit : `SkipTestException` existante de `pickSearchWord`.
- Pas de champ de recherche dans l'en-tête : `requireHeaderSearch()` existant.
- Catégorie sans facettes, ou aucune valeur telle que 0 < n < total : `SkipTestException` avec un message qui dit quoi passer en paramètre (`category`).
- Alias introuvable dans la grille après l'ajout : échec explicite (`alias pfdemoalias absent de la grille`).

## Validation

- **Tests unitaires PHPUnit** :
  - `parseCount` ;
  - `pickFacetValue` ;
  - validation de l'alias ;
  - sélecteurs déclarés par les nouvelles pages ;
  - tests de structure des deux suites (groupes, `EnsureModule` avec le bon module).
- **Exécution réelle** de `SearchTest` et `FacetedSearchTest` sur `9.0.0-rc.1.test` (`PRESTAFLOW_LOCALE=fr`) :
  - en Classic, puis en Hummingbird ;
  - deux fois de suite à chaque fois.
- Travail sur la branche `feat/native-modules-lot2` issue de `dev`, dans un worktree séparé.

## Hors périmètre

- Parité v7 et v8
- Autocomplétion de `ps_searchbar`
- Édition des modèles de filtres, curseurs de prix
- Lots 3 et 4
- Documentation utilisateur sur prestaflow.io
