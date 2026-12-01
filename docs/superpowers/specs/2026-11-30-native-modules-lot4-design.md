# Modules natifs — Lot 4 : contenu de la home (PS9)

## Contexte

Suite du chantier « suites démo sur les modules natifs » (voir `2026-11-30-native-modules-lot1-design.md` et `2026-11-30-native-modules-lot2-design.md`). Chaque suite sert à la fois de **démo**, d'**exemple à copier** et de **test de non-régression** : une configuration faite en BO, vérifiée par son effet en FO.

Ce lot couvre les trois modules de contenu de la page d'accueil :

- **Texte personnalisé** (`ps_customtext` 4.2.1)
- **Produits mis en avant** (`ps_featuredproducts` 2.1.5)
- **Carrousel d'images** (`ps_imageslider` 3.2.1)

On développe en v9 d'abord. La parité v8/v7 viendra plus tard. Le lot 3 (avis, contact) avance en parallèle sur la même boutique : ce lot ne touche ni aux avis ni à la configuration du contact.

On réutilise les fondations des lots 1 et 2 :

- `BackOffice\Modules\Page` : recherche, état du module, lien « Configurer » lu sur la carte (jeton compris) ;
- le scénario `EnsureModule` ;
- le modèle des suites `FacetedSearchTest` :
  - groupes `modules` / `demo` / `<module>` ;
  - état initial mémorisé puis remis ;
  - locale du run ;
  - aucun libellé traduit codé en dur.

## Contrainte transverse : la home par défaut

D'autres suites et les démos comptent sur la home par défaut (`Home::goToAllProducts()` lit par exemple le lien « Tous les produits » du bloc des produits mis en avant). **Chaque suite remet la configuration qu'elle a changée** (texte, nombre de produits, état des diapositives) dans une dernière étape `it()` dédiée, et vérifie en FO que la home est revenue à son état initial. Les suites passent `skipWhenFailed(false)` : une étape en échec ne saute pas la remise en état, qui ne fait rien tant que l'état d'origine n'a pas été lu.

## Constats qui orientent le design

- **`ps_customtext`** : un formulaire `HelperForm` avec un champ `text_<id_lang>` par langue, édité dans TinyMCE, et le bouton `saveps_customtext`. La langue par défaut est obligatoire. En FO, les deux thèmes rendent `#custom-text`.
- **`ps_featuredproducts`** : le formulaire `submitHomeFeatured` porte `HOME_FEATURED_NBR` (nombre), `HOME_FEATURED_CAT` (catégorie) et `HOME_FEATURED_RANDOMIZE`. L'enregistrement vide le cache du bloc. En FO, une miniature `article` par produit. **Classic réutilise `section.featured-products` pour les nouveautés, les promotions et les meilleures ventes** : seul `data-type="popularproducts"` désigne ce module. Hummingbird 0.2.0 (PS 9.0) n'a qu'un `section.featured-products` ; le Hummingbird plus récent (PS 9.1+) l'enveloppe dans `.ps-featuredproducts`. Le nombre affiché vaut min(`HOME_FEATURED_NBR`, produits de la catégorie).
- **`ps_imageslider`** : la liste des diapositives (`#slides .list-group-item[data-id]`) affiche pour chaque ligne un bouton d'état, un lien `…&changeStatus&id_slide=N` avec jeton, en `btn-success` (actif) ou `btn-danger` (inactif). Un clic bascule l'état. En FO, Classic (`#carousel`) et Hummingbird 0.2.0 (`#home-slider`) rendent tous les deux un `li.carousel-item` par diapositive active, avec le titre dans `.caption h2`.
- Les sélecteurs FO du texte et du carrousel sont **communs à Classic et à Hummingbird 0.2.0**. Seul `featuredProduct` diffère selon le thème : une entrée dans le bloc `Home` de `hummingbird.json` (9.1+, non vérifiée en réel faute de boutique) et une dans `hummingbird/9.0.json`.

## Approche retenue

Une suite par module, comme aux lots 1 et 2. Chaque suite assemble :

- une page BO propre au module ;
- la page FO `Home`, enrichie.

Approches écartées :

- **Une suite unique « home ».** Plus courte, mais c'est un moins bon exemple à copier, et un échec masque les autres.
- **Carrousel : ajouter puis supprimer une diapositive.** Il faut téléverser une image fixture, et un run interrompu laisse une diapositive en trop.
- **Carrousel : modifier le titre d'une diapositive.** C'est possible, mais basculer l'état prouve l'effet BO → FO plus simplement, et un seul clic suffit à le remettre.

## Composants

### Pages BO (v9)

On arrive sur chacune par `Modules\Page::openConfiguration('<module>')`.

**`Pages/v9/BackOffice/Modules/CustomText/Page`**

- `getTexts(): array` : `[id_lang => html]`, lu par l'API `tinymce` (`tinymce.get('text_N').getContent()`). À défaut, on lit la valeur du `textarea`.
- `setTexts(array $texts): void` : écrit chaque langue par `tinymce.get(...).setContent()`, puis `triggerSave()`.
- `save(): bool` : bouton `saveps_customtext`, rechargement, puis `.alert-success`.
- Logique pure, testée unitairement :
  - `withMarker(string $html, string $marker): string` : ajoute `<p>$marker</p>` à la fin ;
  - `stripMarkers(string $html): string` : retire tout paragraphe `<p>PrestaFlow-demo-[a-z0-9]+</p>` laissé par un run interrompu ;
  - `newMarker(): string` : `PrestaFlow-demo-` suivi d'un identifiant `[a-z0-9]`.

**`Pages/v9/BackOffice/Modules/FeaturedProducts/Page`**

- `getProductCount(): int` : lit `HOME_FEATURED_NBR`.
- `setProductCount(int $n): void`
- `save(): bool` : bouton `submitHomeFeatured`, puis `.alert-success`.
- Ni la catégorie ni l'option aléatoire ne sont modifiées.

**`Pages/v9/BackOffice/Modules/ImageSlider/Page`**

- `getSlides(): array` : `[['id' => int, 'title' => string, 'active' => bool], …]`. On lit `data-id`, le texte du `h4` (`#N - titre`, analysé par une fonction pure) et la classe du bouton d'état.
- `setSlideActive(int $id, bool $active): bool` : ne fait rien si la diapositive est déjà dans l'état voulu. Sinon, on suit le `href` du bouton d'état, qui porte le jeton ; on ne construit jamais l'URL. On relit ensuite la liste pour juger.
- Logique pure, testée unitairement :
  - `parseSlideHeading('#3 - Sample 3')` → `[3, 'Sample 3']` ;
  - `pickActiveSlide(array $slides)` : première diapositive active, sinon `null`.

### Page FO (v9, Classic et Hummingbird)

**`FrontOffice\Home`** (existante), enrichie :

- `getCustomText(): ?string` : texte de `#custom-text`, ou `null` sans le bloc.
- `countFeaturedProducts(): int` : miniatures du bloc (`featuredProduct`, selon le thème).
- `getSlideTitles(): array` : titres des `.carousel-item`. On lit le `textContent` et non le texte visible, car le carrousel masque toutes les diapositives sauf celle affichée.

Logique pure (testée unitairement) : `pickTargetCount(int $shown): ?int` vaut `$shown - 1` quand `$shown >= 2`, et `null` sinon.

### Scénarios

Aucun nouveau scénario. `EnsureModule` sert de fixture.

## Suites (`Tests/Suites/Modules/`)

**`CustomTextTest`** : groupes `modules`, `demo`, `customtext`.

1. `EnsureModule(ps_customtext)`
2. BO : configuration. On lit les textes, on retire les marqueurs restés d'un run interrompu et on mémorise le résultat comme texte d'origine.
3. BO : on ajoute un marqueur unique à chaque langue, puis on enregistre. FO : la home affiche le marqueur.
4. BO : on remet le texte d'origine. FO : la home n'affiche plus de marqueur.

**`FeaturedProductsTest`** : groupes `modules`, `demo`, `featuredproducts`.

1. `EnsureModule(ps_featuredproducts)`
2. BO : on mémorise `HOME_FEATURED_NBR`. FO : on mémorise le nombre de produits affichés (`SkipTestException` s'il y en a moins de 2).
3. BO : on règle le nombre sur « affichés − 1 ». FO : la home en affiche exactement autant.
4. BO : on remet le nombre d'origine. FO : la home affiche de nouveau le nombre mémorisé.

**`ImageSliderTest`** : groupes `modules`, `demo`, `imageslider`.

1. `EnsureModule(ps_imageslider)`
2. BO : on choisit la première diapositive active (`SkipTestException` s'il n'y en a aucune). FO : on mémorise le nombre de diapositives.
3. BO : on désactive la diapositive. FO : il y a une diapositive de moins, et son titre n'apparaît plus.
4. BO : on la réactive. FO : le nombre de diapositives est revenu.

Chaque suite porte une docblock qui explique le parcours et ce qu'il prouve, avec des libellés `it()` lisibles.

## Erreurs et limites

- Module absent ou impossible à activer : le message explicite d'`EnsureModule`.
- Lien « Configurer » introuvable : échec explicite (`openConfiguration` renvoie `false`).
- Bloc absent de la home (module non greffé, thème tiers) : `SkipTestException` qui le dit.
- **Run interrompu.**
  - `CustomTextTest` nettoie ses marqueurs au départ.
  - `FeaturedProductsTest` et `ImageSliderTest` ne peuvent pas distinguer leur propre changement d'un réglage du marchand : un run interrompu entre le changement et la remise laisse le nombre réduit ou une diapositive désactivée. C'est documenté dans la docblock des suites, sans tentative de deviner.

## Validation

- **Tests unitaires PHPUnit** :
  - `withMarker`, `stripMarkers`, `newMarker` ;
  - `parseSlideHeading`, `pickActiveSlide` ;
  - `pickTargetCount` ;
  - sélecteurs déclarés par les nouvelles pages ;
  - structure des trois suites (groupes, `EnsureModule` avec le bon module).
- **Exécution réelle** des trois suites sur `9.0.0-rc.1.test` (`PRESTAFLOW_LOCALE=fr`) :
  - deux fois en Classic, deux fois en Hummingbird ;
  - le passage en Hummingbird se fait sous le verrou `.shop-theme.lock` partagé avec le lot 3.
- La boutique finit en Classic, avec sa home d'origine.

## Hors périmètre

- Parité v7 et v8
- Ajout, suppression ou réordonnancement de diapositives ; réglages du carrousel (vitesse, boucle)
- Catégorie et option aléatoire des produits mis en avant
- Lot 3
- Documentation utilisateur sur prestaflow.io
