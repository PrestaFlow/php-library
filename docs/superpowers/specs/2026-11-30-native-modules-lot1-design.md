# Modules natifs — Lot 1 : fondations, Wishlist, Newsletter (PS9)

## Contexte

Les suites sur les modules natifs de PrestaShop doivent servir à trois choses à la fois :

- **démo** : des parcours lisibles qui passent au vert sur une boutique vierge ;
- **exemples à copier** : un code et des conventions que les utilisateurs reprennent tels quels ;
- **non-régression** : vérifier pour de vrai qu'une configuration faite en BO produit son effet en FO.

Aujourd'hui, seule une page générique `BackOffice\Modules\Page` existe (v7/v8/v9). Elle se limite à la navigation vers le Module Manager. La seule suite, `Tests/Suites/Modules/WishlistTest`, laisse sa partie BO en `todo` et l'ajout à la wishlist en `skip`.

Le chantier complet couvre 9 modules, découpés en 4 lots, chacun avec sa spec, son plan et sa PR :

1. **Fondations + Wishlist (`blockwishlist`) + Newsletter (`ps_emailsubscription`)** ← ce document
2. Recherche (`ps_searchbar`) + Facettes (`ps_facetedsearch`)
3. Avis produits (`productcomments`) + Contact (`contactform`)
4. Contenu de la home (`ps_imageslider`, `ps_customtext`, `ps_featuredproducts`)

On développe d'abord en v9. La parité v8 et v7 viendra ensuite, comme pour les migrations précédentes.

## Architecture retenue

On combine trois éléments :

- un **Module Manager générique** pour le parcours visible ;
- **une page de configuration BO par module** ;
- un **scénario-fixture `EnsureModule`** qui va droit au but : Module Manager → filtre sur le nom technique → installation et activation si besoin.

**Correction après exploration du code (URL directe).** PrestaShop rejette une URL d'administration construite à la main (`controller=AdminModules&configure=…` sans jeton) avec une page « Invalid security token » ; la page `CheckoutLayout` documente déjà ce piège. On ne construit donc jamais l'URL : on lit le lien « Configurer » de la carte du module (`.module-item[data-tech-name="…"] a[href*="configure="]`), qui porte le jeton, et on y navigue. L'esprit de la fixture par URL directe est conservé : aucun clic dans les menus déroulants, un seul aller-retour par le Module Manager.

Les suites assemblent ces briques.

Approches écartées :

- Fixture passant aussi par l'interface du Module Manager : plus lente, et le Module Manager est déjà montré dans les suites.
- Une page de configuration générique pilotée par des données : les suites deviennent abstraites, ce qui donne un mauvais exemple et une mauvaise démo.

## Composants

### Pages BO (v9)

**`Pages/v9/BackOffice/Modules/Page`** (existante, enrichie)

Méthodes utilisées par les suites et par la fixture :

- `searchModule(string $name): void` : saisit le nom technique dans la recherche du Module Manager.
- `isInstalled(string $name): bool`
- `isEnabled(string $name): bool`
- `enable(string $name): void`
- `install(string $name): void`
- `getConfigurationUrl(string $name): ?string` : lien « Configurer » de la carte, jeton compris.
- `openConfiguration(string $name): void` : navigue vers ce lien.

**`Pages/v9/BackOffice/Modules/Blockwishlist/Page`**

- On y arrive par `Modules\Page::openConfiguration('blockwishlist')` ; le module redirige vers sa route Symfony `blockwishlist/configuration`.
- `openStatisticsTab()` : suit l'onglet d'en-tête `#subtab-WishlistStatisticsAdminController` (lien avec jeton).
- `refreshStatistics()` : bouton de rafraîchissement de l'onglet Statistiques.
- `getStatisticsProducts(): array` : noms des produits listés dans le tableau des statistiques.

**`Pages/v9/BackOffice/Modules/EmailSubscription/Page`**

- On y arrive par `Modules\Page::openConfiguration('ps_emailsubscription')`.
- `setVerificationEmail(bool)`, `setConfirmationEmail(bool)`, `save()`
- `isSubscribed(string $email): bool` : lecture de la liste des inscrits.

Le sélecteur de carte d'un module (`moduleCardSelector($name)`) est la seule logique pure de la page ; il est testé unitairement.

### Pages / blocs FO (v9, Classic et Hummingbird)

**Wishlist**

- `FrontOffice\Listing` : `addToWishList()` et `isAddedToWishlist()` existent déjà. On les rend fonctionnels (sélecteurs selon le thème, modale de choix de liste) pour lever le `skip`.
- Nouvelle page `FrontOffice\Wishlist` (« Mes listes » du compte client) :
  - `goTo()` ;
  - `getListProducts(): array` ;
  - `clearDefaultList()`, pour rendre la suite rejouable.

**Newsletter**

- Bloc du pied de page, porté par `FrontOffice\Page` (commun à toutes les pages FO) :
  - `subscribeNewsletter(string $email): string` renvoie le message affiché (succès ou erreur) ;
  - les messages attendus sont déclarés dans `messages` (traductions).

Les sélecteurs qui diffèrent entre Classic et Hummingbird passent par le mécanisme existant de sélecteurs selon le thème.

### Scénario

**`Scenarios/EnsureModule`** (et son wrapper `Tests/Suites/Scenarios/EnsureModule`, groupe `modules`)

- Paramètres :
  - `module` : nom technique, obligatoire ;
  - `locale` ;
  - `shopId`.
- Garantit un **état final** : le module est installé et actif. Si la boutique est déjà dans cet état, c'est un succès légitime, obtenu en un chargement de page (même philosophie que `SwitchTheme` et `EnsureTestAccount`).
- Passe par le Module Manager filtré sur le nom technique : installation si `data-installed="0"`, activation si `data-active="0"`.

### Suites (`Tests/Suites/Modules/`)

**`WishlistTest`** (réécrite)

Groupes : `modules`, `demo`, `wishlist`. Parcours :

1. `EnsureModule(blockwishlist)`
2. Connexion BO → Module Manager → recherche → ouverture de la configuration (parcours visible)
3. Client de test via `EnsureTestAccount`, connexion FO, vidage de la liste par défaut
4. Ajout de 3 produits depuis le listing, chacun avec son message de confirmation
5. « Mes listes » : les 3 produits sont présents
6. BO Statistiques → rafraîchissement → les produits ajoutés apparaissent
7. Déconnexion FO

**`NewsletterTest`** (nouvelle)

Groupes : `modules`, `demo`, `newsletter`. Parcours :

1. `EnsureModule(ps_emailsubscription)`
2. Configuration BO : email de vérification désactivé, pour que l'inscription soit immédiate
3. FO : inscription avec un email unique → message de succès
4. BO : l'email figure dans la liste des inscrits
5. FO : réinscription du même email → message « déjà inscrit »

Chaque suite porte une docblock qui explique le parcours et ce qu'il prouve, et des libellés `it()` lisibles dans les rapports.

## État de la boutique et données

- Chaque suite fixe elle-même l'état dont elle a besoin (module actif, options utilisées). Elle ne compte jamais sur une autre suite.
- L'email Newsletter est unique à chaque exécution : `newsletter+<timestamp>@prestaflow.test`.
- Wishlist vide sa liste par défaut au début, ce qui permet de rejouer la suite.

## Erreurs

- Un module absent ou impossible à activer : `EnsureModule` échoue avec un message explicite (`module blockwishlist non installé`). On évite ainsi un clic silencieux sur un sélecteur introuvable (même principe que `isThemeAvailable`).
- Cache Symfony en 500 après une activation : on réutilise le principe de `reopenUntilReady` de la page `Theme`.

## Validation

- **Tests unitaires PHPUnit** sur la logique pure :
  - sélecteur de carte d'un module ;
  - génération de l'email unique ;
  - normalisation des noms de produits lus dans les statistiques.
- **Exécution réelle** de `WishlistTest` et `NewsletterTest` sur la boutique PS9 locale (`9.0.0-rc.1.test`) :
  - en Classic, puis en Hummingbird ;
  - deux fois de suite, pour prouver qu'elles peuvent être rejouées.

## Hors périmètre

- Parité v7 et v8 (lot ultérieur)
- Les modules des lots 2 à 4
- Documentation utilisateur sur prestaflow.io (après les 4 lots)
