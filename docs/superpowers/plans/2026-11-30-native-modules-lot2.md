# Modules natifs — Lot 2 (Recherche, Facettes) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers-extended-cc:subagent-driven-development (recommended) or superpowers-extended-cc:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deux suites démo / exemple / non-régression sur PS9 :
- `SearchTest` : un alias de recherche créé en BO trouve le produit en FO ;
- `FacetedSearchTest` : le réglage « nombre de produits » de `ps_facetedsearch` s'affiche sur les facettes, et un filtre réduit la liste à son compte.

**Architecture :**
- Deux pages BO nouvelles :
  - les alias de Paramètres de la boutique > Rechercher (grille Symfony) ;
  - la configuration de `ps_facetedsearch`.
- Un bloc facettes ajouté à la page FO `Category`.
- Les suites assemblent ces briques avec `EnsureModule` et la page FO `Search` existante.
- Le DOM des facettes est commun à Classic et Hummingbird. Aucune entrée de thème n'est donc prévue d'avance : on n'en ajoute que si l'exécution réelle le montre.

**Tech Stack :**
- PHP 8.2+, chrome-php ;
- PHPUnit 11 (`vendor/bin/phpunit`) ;
- boutique PS9 locale `https://9.0.0-rc.1.test/` (en français : `PRESTAFLOW_LOCALE=fr`) ;
- sources PS dans `/Users/jonathan/Documents/PrestaShop/9.0.0-rc.1`.

**Spec :** `docs/superpowers/specs/2026-11-30-native-modules-lot2-design.md`

**Règles du dépôt :**
- Travail dans le worktree `/Users/jonathan/Documents/GitHub/PrestaFlow/php-library-lot2`, branche `feat/native-modules-lot2` (issue de `origin/dev`). Toutes les commandes se lancent depuis ce dossier.
- **Aucun commit sans instruction explicite de l'utilisateur.** Les étapes « Commit » préparent seulement le `git add` et le message.
- Les sélecteurs ci-dessous viennent du DOM réel de la boutique, relevé le 2026-11-30 par une sonde. Si l'exécution réelle montre un écart, on corrige d'après le DOM observé et on le note dans le rapport de tâche.
- Lancer une suite réelle :
  ```bash
  PRESTAFLOW_LOCALE=fr php bin/prestaflow run <chemin>
  ```
  Le thème se choisit avec `PRESTAFLOW_THEME` (`classic` par défaut).

## DOM relevé (PS 9.0.0-rc.1)

**Alias** (Paramètres de la boutique > Rechercher > onglet « Alias »)
- Navigation :
  - menu `#subtab-ShopParameters` > `#subtab-AdminParentSearchConf` (page héritée `AdminSearchConf`) ;
  - puis onglet `#subtab-AdminAliases` → `/admin-dev/configure/shop/search/`.
- Grille `#alias_grid_table` :
  - lignes `tbody tr` ;
  - terme dans `td.column-search` ;
  - alias dans `td.column-aliases span` ;
  - lien d'édition `a.grid-edit-row-link` (`…/search/{terme}/edit`) ;
  - suppression `a.grid-delete-row-link` (`data-url=…/{terme}/delete`, POST avec modale de confirmation) ;
  - filtres `#alias_search` et `#alias_alias`, bouton `.grid-search-button`.
- Bouton d'ajout : `#page-header-desc-configuration-add` → `…/search/new`.
- Formulaire (`form[name="search_term"]`) :
  - terme : `#search_term_search` ;
  - alias : `input[name="search_term[aliases][N][alias]"]` ;
  - actif : radios `#search_term_aliases_N_active_1` / `_0` ;
  - `.js-btn-add-alias` et `.js-btn-delete-alias` ;
  - enregistrement : `#save-button`.
- **Le formulaire d'un terme renvoie sa collection complète.** Ajouter un alias passe donc par l'édition du terme existant, s'il existe, sinon les alias du marchand seraient perdus. Supprimer le dernier alias d'un terme passe par la suppression de la ligne.

**`ps_facetedsearch`** : configuration atteinte par `Modules\Page::openConfiguration('ps_facetedsearch')`.
- Radios `#ps_layered_show_qties_on` / `#ps_layered_show_qties_off`.
- Bouton `button[name="submitLayeredSettings"]`.
- Message `.alert-success`.

**FO catégorie** : relevé en Classic, puis vérifié dans les gabarits Hummingbird.
- `section.facet input[data-search-url]` dans les deux thèmes.
- Libellé `.facet-label` (`label` en Classic, `div` en Hummingbird), terminé par `(n)` quand les compteurs sont actifs.
- Filtres actifs `#js-active-search-filters a.js-search-link`.
- Bouton « Tout effacer » `.js-search-filters-clear-all`.
- Total `#js-product-list-top .total-products` (« Il y a 7 produits. »).

---

## File Structure

| Fichier | Rôle |
|---|---|
| `src/Pages/v9/BackOffice/ShopParameters/Search/Page.php` (nouveau) | Alias de recherche : lecture de la grille, ajout, retrait d'un seul alias |
| `src/Pages/v9/BackOffice/Modules/FacetedSearch/Page.php` (nouveau) | Configuration `ps_facetedsearch` : réglage « nombre de produits » |
| `src/Pages/v9/FrontOffice/Category/Page.php` (modifié) | Bloc facettes : lecture, application, effacement, compteurs, total |
| `src/Tests/Suites/Modules/SearchTest.php` (nouveau) | Suite Recherche |
| `src/Tests/Suites/Modules/FacetedSearchTest.php` (nouveau) | Suite Facettes |
| `tests/Unit/Pages/BackOfficeSearchAliasesTest.php` (nouveau) | Tests unitaires de la page alias |
| `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` (modifié) | + page FacetedSearch |
| `tests/Unit/Pages/FrontOfficeFacetsTest.php` (nouveau) | Tests unitaires du bloc facettes |
| `tests/Unit/Suites/ModuleSuitesTest.php` (modifié) | + les deux suites |
| `src/Tests/Suites/Probe/DomProbe.php` (temporaire, **à supprimer**) | Sonde DOM de préparation, hors livraison |

Fabrique commune des tests unitaires de pages, reprise de `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` : on instancie la page avec des globals factices, sans navigateur.

---

### Task 1: Page BO des alias de recherche

**Goal:** `BackOffice\ShopParameters\Search\Page` sait trouver le terme d'un alias, ajouter un alias à un terme sans perdre les autres, et retirer un seul alias.

**Files:**
- Create: `src/Pages/v9/BackOffice/ShopParameters/Search/Page.php`
- Test: `tests/Unit/Pages/BackOfficeSearchAliasesTest.php`

**Acceptance Criteria:**
- [ ] `validateAlias('pfdemoalias')` renvoie `'pfdemoalias'`, et `validateAlias('Pf demo"')` lève `\InvalidArgumentException`
- [ ] `splitAliases("bloose,   blues")` renvoie `['bloose', 'blues']` (minuscules, sans vides)
- [ ] `sameTerm(' Blouse ', 'blouse')` est vrai, `sameTerm('blouse', 'blouses')` est faux
- [ ] Les méthodes `goTo`, `findTermOf`, `hasAlias`, `addAlias`, `removeAlias` existent
- [ ] Les sélecteurs déclarés correspondent au DOM relevé (`#alias_grid_table`, `#search_term_search`, `#save-button`)

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/BackOfficeSearchAliasesTest.php` → OK

**Steps:**

- [ ] **Step 1: Écrire le test qui échoue**

```php
<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class BackOfficeSearchAliasesTest extends TestCase
{
    private const PAGE = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\ShopParameters\\Search\\Page';

    private function make(): object
    {
        $class = self::PAGE;
        $globals = [
            'PS_VERSION' => '9.0.0',
            'LOCALE' => 'en',
            'PREFIX_LOCALE' => false,
            'BO' => ['URL' => 'http://localhost/admin/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'DEBUG' => false,
            'VERBOSE' => false,
        ];

        return new $class(locale: 'en', patchVersion: '9.0.0', globals: $globals, customs: []);
    }

    public function testAnAliasIsLowercaseLettersAndDigitsOnly(): void
    {
        $class = self::PAGE;
        $this->assertSame('pfdemoalias', $class::validateAlias('pfdemoalias'));
        $this->assertSame('pfdemoalias', $class::validateAlias(' PfDemoAlias '));

        $this->expectException(\InvalidArgumentException::class);
        $class::validateAlias('Pf demo"');
    }

    public function testTheAliasesCellIsSplitAndNormalized(): void
    {
        $class = self::PAGE;
        $this->assertSame(['bloose', 'blues'], $class::splitAliases("bloose,   Blues\n"));
        $this->assertSame([], $class::splitAliases('  '));
    }

    public function testTermsCompareWithoutCaseOrSpaces(): void
    {
        $class = self::PAGE;
        $this->assertTrue($class::sameTerm(' Blouse ', 'blouse'));
        $this->assertTrue($class::sameTerm('Imprimé', 'imprimé'));
        $this->assertFalse($class::sameTerm('blouse', 'blouses'));
    }

    public function testDeclaresTheGridAndFormSelectors(): void
    {
        $selectors = $this->make()->selectors;
        $this->assertSame('#subtab-AdminAliases', $selectors['aliasesTab']);
        $this->assertSame('#alias_grid_table tbody tr', $selectors['gridRow']);
        $this->assertSame('#alias_${column}', $selectors['gridFilter']);
        $this->assertSame('#page-header-desc-configuration-add', $selectors['addLink']);
        $this->assertSame('#search_term_search', $selectors['formSearchTerm']);
        $this->assertSame('#save-button', $selectors['formSaveButton']);
    }

    public function testHasTheAliasActions(): void
    {
        $page = $this->make();
        foreach (['goTo', 'findTermOf', 'hasAlias', 'addAlias', 'removeAlias'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
    }
}
```

- [ ] **Step 2: Lancer le test, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeSearchAliasesTest.php`
Expected: FAIL (classe `…\ShopParameters\Search\Page` introuvable).

- [ ] **Step 3: Implémenter la page**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\ShopParameters\Search;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Shop Parameters > Search > Aliases.
 *
 * PrestaShop 9 groups aliases by search term: one grid row per term, and a
 * form that posts the term's WHOLE collection of aliases. Hence:
 * - adding an alias to a term that already has some goes through that term's
 *   edit form, so the merchant's other aliases are posted back untouched;
 * - removing an alias removes that entry only, and the row itself only when
 *   it was the term's last alias.
 *
 * The grid is filtered on the alias to find its row, then the filter is reset:
 * grid filters are stored for the employee, and must not stay behind.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Search';
    public string $menuSelector = '#subtab-AdminParentSearchConf';
    public string $parentMenuSelector = '#subtab-ShopParameters';

    public function defineSelectors()
    {
        return [
            'aliasesTab' => '#subtab-AdminAliases',
            'grid' => '#alias_grid_table',
            'gridRow' => '#alias_grid_table tbody tr',
            'gridFilter' => '#alias_${column}',
            'gridFilterButton' => '#alias_grid_table .grid-search-button',
            'gridResetButton' => '#alias_grid_table .js-reset-search',
            'addLink' => '#page-header-desc-configuration-add',
            'formSearchTerm' => '#search_term_search',
            'formAliasInput' => 'input[name^="search_term[aliases]"][name$="[alias]"]',
            'formAddAliasButton' => '.js-btn-add-alias',
            'formSaveButton' => '#save-button',
            'confirmModalSubmit' => '.modal.show .btn-confirm-submit',
        ];
    }

    public static function validateAlias(string $alias): string
    {
        $alias = strtolower(trim($alias));
        if (!preg_match('/^[a-z0-9]+$/', $alias)) {
            throw new \InvalidArgumentException(sprintf('Alias de recherche invalide (lettres et chiffres seulement) : %s', $alias));
        }

        return $alias;
    }

    /** @return list<string> */
    public static function splitAliases(string $cell): array
    {
        $aliases = array_map(
            static fn (string $alias): string => mb_strtolower(trim($alias)),
            explode(',', $cell)
        );

        return array_values(array_filter($aliases, static fn (string $alias): bool => $alias !== ''));
    }

    public static function sameTerm(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    public function goTo(): void
    {
        $this->goToSubMenu($this->parentMenuSelector, $this->menuSelector);
        $this->waitForPageLoaded();
        $this->clickAndWaitReload($this->getSelector('aliasesTab'));
        $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des alias introuvable');
    }

    /** The search term the alias points to, null when no row carries it. */
    public function findTermOf(string $alias): ?string
    {
        $row = $this->rowOfAlias(self::validateAlias($alias), keepFilter: false);

        return $row['search'] ?? null;
    }

    public function hasAlias(string $alias): bool
    {
        return $this->findTermOf($alias) !== null;
    }

    /**
     * Make $alias an active alias of $searchTerm, keeping the term's other
     * aliases. True when the grid then lists it.
     */
    public function addAlias(string $alias, string $searchTerm): bool
    {
        $alias = self::validateAlias($alias);

        $row = $this->rowOfTerm($searchTerm);
        if ($row !== null) {
            $this->goToUrl($row['edit']);
            $this->waitVisible($this->getSelector('formSearchTerm'), 10000, 'Formulaire d\'alias introuvable');
            $this->click($this->getSelector('formAddAliasButton'));
        } else {
            $this->goToUrl($this->readHref($this->getSelector('addLink')));
            $this->waitVisible($this->getSelector('formSearchTerm'), 10000, 'Formulaire d\'alias introuvable');
            $this->setValue($this->getSelector('formSearchTerm'), $searchTerm);
        }

        $this->fillLastAlias($alias);
        $this->clickAndWaitReload($this->getSelector('formSaveButton'));

        $this->goTo();

        return $this->hasAlias($alias);
    }

    /**
     * Remove $alias only. A no-op (true) when no term carries it. True when
     * the grid no longer lists it.
     */
    public function removeAlias(string $alias): bool
    {
        $alias = self::validateAlias($alias);

        $row = $this->rowOfAlias($alias, keepFilter: true);
        if ($row === null) {
            return true;
        }

        if (count($row['aliases']) <= 1) {
            // The term's last alias: the form cannot post an empty
            // collection, the row is deleted from the (still filtered) grid.
            $this->getPage()->evaluate(sprintf(
                '(function(sel){var r=[].slice.call(document.querySelectorAll(sel)).find(function(tr){'
                . 'var c=tr.querySelector("td.column-search");return c&&c.textContent.trim()===%s;});'
                . 'var a=r&&r.querySelector("a.grid-delete-row-link");if(a){a.click();}})(%s)',
                json_encode($row['search']),
                json_encode($this->getSelector('gridRow'))
            ));
            $this->waitVisible($this->getSelector('confirmModalSubmit'), 5000, 'Confirmation de suppression introuvable');
            $this->clickAndWaitReload($this->getSelector('confirmModalSubmit'));
        } else {
            $this->resetGridFilters();
            $this->goToUrl($row['edit']);
            $this->waitVisible($this->getSelector('formSearchTerm'), 10000, 'Formulaire d\'alias introuvable');
            $this->getPage()->evaluate(sprintf(
                '(function(sel,alias){var i=[].slice.call(document.querySelectorAll(sel)).find(function(e){'
                . 'return e.value.trim().toLowerCase()===alias;});if(!i)return;var n=i;'
                . 'while(n&&!(n.querySelector&&n.querySelector(".js-btn-delete-alias"))){n=n.parentElement;}'
                . 'var b=n&&n.querySelector(".js-btn-delete-alias");if(b){b.click();}})(%s,%s)',
                json_encode($this->getSelector('formAliasInput')),
                json_encode($alias)
            ));
            $this->clickAndWaitReload($this->getSelector('formSaveButton'));
        }

        $this->goTo();
        $this->resetGridFilters();

        return !$this->hasAlias($alias);
    }

    /** @return array{search: string, aliases: list<string>, edit: string}|null */
    private function rowOfAlias(string $alias, bool $keepFilter): ?array
    {
        $this->filterGrid('alias', $alias);
        $row = null;
        foreach ($this->readRows() as $candidate) {
            if (in_array($alias, $candidate['aliases'], true)) {
                $row = $candidate;
                break;
            }
        }
        if (!$keepFilter || $row === null) {
            $this->resetGridFilters();
        }

        return $row;
    }

    /** @return array{search: string, aliases: list<string>, edit: string}|null */
    private function rowOfTerm(string $searchTerm): ?array
    {
        $this->filterGrid('search', $searchTerm);
        $row = null;
        foreach ($this->readRows() as $candidate) {
            if (self::sameTerm($candidate['search'], $searchTerm)) {
                $row = $candidate;
                break;
            }
        }
        $this->resetGridFilters();

        return $row;
    }

    private function filterGrid(string $column, string $value): void
    {
        $this->setValue($this->getSelector('gridFilter', ['column' => $column]), $value);
        $this->clickAndWaitReload($this->getSelector('gridFilterButton'));
        $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des alias introuvable');
    }

    private function resetGridFilters(): void
    {
        if ($this->elementIsVisible($this->getSelector('gridResetButton'), 500)) {
            $this->clickAndWaitReload($this->getSelector('gridResetButton'));
            $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des alias introuvable');
        }
    }

    /** @return list<array{search: string, aliases: list<string>, edit: string}> */
    private function readRows(): array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(tr){'
            . 'var s=tr.querySelector("td.column-search"),e=tr.querySelector("a.grid-edit-row-link");'
            . 'if(!s||!e)return null;'
            . 'return {search:s.textContent.trim(),'
            . 'aliases:[].slice.call(tr.querySelectorAll("td.column-aliases span")).map(function(x){return x.textContent;}).join(","),'
            . 'edit:e.href};}).filter(Boolean));})(%s)',
            json_encode($this->getSelector('gridRow'))
        ))->getReturnValue();

        $rows = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($rows)) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'search' => (string) $row['search'],
            'aliases' => self::splitAliases((string) $row['aliases']),
            'edit' => (string) $row['edit'],
        ], $rows);
    }

    private function readHref(string $selector): string
    {
        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.href:null;})()',
            json_encode($selector)
        ))->getReturnValue();
        if (!is_string($href) || $href === '') {
            throw new \RuntimeException(sprintf('Lien introuvable : %s', $selector));
        }

        return $href;
    }

    /** Fill the last alias entry of the form, and make it active. */
    private function fillLastAlias(string $alias): void
    {
        $this->getPage()->evaluate(sprintf(
            '(function(sel,alias){var all=document.querySelectorAll(sel);var i=all[all.length-1];if(!i)return;'
            . 'i.value=alias;i.dispatchEvent(new Event("input",{bubbles:true}));i.dispatchEvent(new Event("change",{bubbles:true}));'
            . 'var on=document.getElementById(i.id.replace(/_alias$/,"_active_1"));'
            . 'if(on){on.checked=true;on.dispatchEvent(new Event("change",{bubbles:true}));}})(%s,%s)',
            json_encode($this->getSelector('formAliasInput')),
            json_encode($alias)
        ));
    }
}
```

- [ ] **Step 4: Lancer le test, vérifier qu'il passe**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeSearchAliasesTest.php`
Expected: OK (5 tests).

- [ ] **Step 5: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Pages/v9/BackOffice/ShopParameters/Search/Page.php tests/Unit/Pages/BackOfficeSearchAliasesTest.php
git commit -m "feat(search): page BO des alias de recherche (PS9)"
```

---

### Task 2: Page BO de configuration de `ps_facetedsearch`

**Goal:** lire et changer le réglage « Afficher le nombre de produits correspondants », puis l'enregistrer.

**Files:**
- Create: `src/Pages/v9/BackOffice/Modules/FacetedSearch/Page.php`
- Modify: `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`

**Acceptance Criteria:**
- [ ] Les sélecteurs `showQuantitiesOn` (`#ps_layered_show_qties_on`), `showQuantitiesOff` et `saveSettingsButton` (`button[name="submitLayeredSettings"]`) sont déclarés
- [ ] Les méthodes `isShowQuantities`, `setShowQuantities`, `save` existent
- [ ] `save()` renvoie un booléen, d'après l'alerte de succès et non d'après son texte

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` → OK

**Steps:**

- [ ] **Step 1: Ajouter le test qui échoue**, à la fin de la classe `BackOfficeModuleConfigPagesTest` :

```php
    public function testFacetedSearchPageExposesTheQuantitiesSetting(): void
    {
        $page = $this->make('FacetedSearch');
        foreach (['isShowQuantities', 'setShowQuantities', 'save'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#ps_layered_show_qties_on', $page->selectors['showQuantitiesOn']);
        $this->assertSame('#ps_layered_show_qties_off', $page->selectors['showQuantitiesOff']);
        $this->assertSame('button[name="submitLayeredSettings"]', $page->selectors['saveSettingsButton']);
        $this->assertSame('bool', (string) (new \ReflectionMethod($page, 'save'))->getReturnType());
    }
```

- [ ] **Step 2: Lancer le test, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`
Expected: FAIL sur `testFacetedSearchPageExposesTheQuantitiesSetting` (classe introuvable).

- [ ] **Step 3: Implémenter la page**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\FacetedSearch;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * ps_facetedsearch configuration, reached through
 * Modules\Page::openConfiguration('ps_facetedsearch').
 *
 * "Show the number of matching products" (PS_LAYERED_SHOW_QTIES) prints
 * "(n)" next to every filter value in the front office. Saving the settings
 * form also invalidates the module's filter block cache, so the front office
 * shows the change on the next page load.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Faceted search';

    public function defineSelectors()
    {
        return [
            'showQuantitiesOn' => '#ps_layered_show_qties_on',
            'showQuantitiesOff' => '#ps_layered_show_qties_off',
            'saveSettingsButton' => 'button[name="submitLayeredSettings"]',
            'successAlert' => '.alert-success',
        ];
    }

    public function isShowQuantities(): bool
    {
        $checked = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.checked:false;})()',
            json_encode($this->getSelector('showQuantitiesOn'))
        ))->getReturnValue();

        return $checked === true;
    }

    public function setShowQuantities(bool $on): void
    {
        $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);if(!e)return;e.checked=true;e.dispatchEvent(new Event("change",{bubbles:true}));})()',
            json_encode($this->getSelector($on ? 'showQuantitiesOn' : 'showQuantitiesOff'))
        ));
    }

    public function save(): bool
    {
        $this->clickAndWaitReload($this->getSelector('saveSettingsButton'));

        return $this->elementIsVisible($this->getSelector('successAlert'), 5000);
    }
}
```

- [ ] **Step 4: Lancer le test, vérifier qu'il passe**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`
Expected: OK.

- [ ] **Step 5: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Pages/v9/BackOffice/Modules/FacetedSearch/Page.php tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php
git commit -m "feat(facets): page BO de configuration de ps_facetedsearch (PS9)"
```

---

### Task 3: Bloc facettes de la page FO `Category`

**Goal:** sur une page catégorie, lire les valeurs de facettes et leurs compteurs, appliquer une valeur, lire les filtres actifs, tout effacer et lire le total. Le même code sert à Classic et à Hummingbird.

**Files:**
- Modify: `src/Pages/v9/FrontOffice/Category/Page.php`
- Test: `tests/Unit/Pages/FrontOfficeFacetsTest.php`

**Acceptance Criteria:**
- [ ] `parseCount('Blanc (3)')` → `3`, `parseCount('Blanc')` → `null`, `parseCount("Taille L\n (12) ")` → `12`
- [ ] `stripCount('Blanc (3)')` → `'Blanc'`
- [ ] `parseTotal('Il y a 7 produits.')` → `7`, `parseTotal('')` → `null`
- [ ] `pickFacetValue()` renvoie la première valeur non active telle que 0 < count < total, sinon `null`
- [ ] Les méthodes `goToFacetedCategory`, `hasFacets`, `getFacetValues`, `hasQuantities`, `pickNarrowingFacetValue`, `applyFacetValue`, `getActiveFilters`, `clearAllFilters`, `getTotalProducts`, `currentUrl` existent
- [ ] Les sélecteurs sont les mêmes pour `THEME=classic` et `THEME=hummingbird`, et les sélecteurs hérités de `Listing` sont conservés

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/FrontOfficeFacetsTest.php` → OK

**Steps:**

- [ ] **Step 1: Écrire le test qui échoue**

```php
<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class FrontOfficeFacetsTest extends TestCase
{
    private const PAGE = 'PrestaFlow\\Library\\Pages\\v9\\FrontOffice\\Category\\Page';

    private function make(string $theme = 'classic'): object
    {
        $class = self::PAGE;
        $globals = [
            'PS_VERSION' => '9.0.0',
            'LOCALE' => 'en',
            'PREFIX_LOCALE' => false,
            'THEME' => $theme,
            'BO' => ['URL' => 'http://localhost/admin/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'DEBUG' => false,
            'VERBOSE' => false,
        ];

        return new $class(locale: 'en', patchVersion: '9.0.0', globals: $globals, customs: []);
    }

    public function testCountIsReadAtTheEndOfTheLabel(): void
    {
        $class = self::PAGE;
        $this->assertSame(3, $class::parseCount('Blanc (3)'));
        $this->assertSame(12, $class::parseCount("Taille L\n (12) "));
        $this->assertNull($class::parseCount('Blanc'));
        $this->assertNull($class::parseCount('Lot (3) pièces'));
        $this->assertSame('Blanc', $class::stripCount('Blanc (3)'));
        $this->assertSame('Blanc', $class::stripCount('  Blanc '));
    }

    public function testTotalIsTheFirstNumberOfTheCounter(): void
    {
        $class = self::PAGE;
        $this->assertSame(7, $class::parseTotal('Il y a 7 produits.'));
        $this->assertSame(1, $class::parseTotal('There is 1 product.'));
        $this->assertNull($class::parseTotal(''));
    }

    public function testTheValueToApplyNarrowsTheListWithoutEmptyingIt(): void
    {
        $class = self::PAGE;
        $values = [
            ['facet' => 'Disponibilité', 'label' => 'En stock', 'count' => 7, 'active' => false, 'id' => 'a'],
            ['facet' => 'Couleur', 'label' => 'Blanc', 'count' => 0, 'active' => false, 'id' => 'b'],
            ['facet' => 'Couleur', 'label' => 'Noir', 'count' => 2, 'active' => true, 'id' => 'c'],
            ['facet' => 'Couleur', 'label' => 'Bleu', 'count' => 3, 'active' => false, 'id' => 'd'],
            ['facet' => 'Taille', 'label' => 'S', 'count' => null, 'active' => false, 'id' => 'e'],
        ];

        $this->assertSame('d', $class::pickFacetValue($values, 7)['id']);
        $this->assertNull($class::pickFacetValue($values, 3));
        $this->assertNull($class::pickFacetValue([], 7));
    }

    public function testSelectorsAreSharedByBothThemesAndKeepTheListingOnes(): void
    {
        $classic = $this->make('classic')->selectors;
        $hummingbird = $this->make('hummingbird')->selectors;

        foreach (['facetValueInput', 'activeFilterLink', 'clearAllButton', 'totalProducts'] as $key) {
            $this->assertArrayHasKey($key, $classic, $key);
            $this->assertSame($classic[$key], $hummingbird[$key], $key);
        }
        $this->assertSame('section.facet input[data-search-url]', $classic['facetValueInput']);
        $this->assertSame('#js-active-search-filters a.js-search-link', $classic['activeFilterLink']);
        $this->assertArrayHasKey('productArticleLink', $classic);
    }

    public function testHasTheFacetActions(): void
    {
        $page = $this->make();
        foreach (['goToFacetedCategory', 'hasFacets', 'getFacetValues', 'hasQuantities', 'pickNarrowingFacetValue', 'applyFacetValue', 'getActiveFilters', 'clearAllFilters', 'getTotalProducts', 'currentUrl'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
    }
}
```

- [ ] **Step 2: Lancer le test, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Pages/FrontOfficeFacetsTest.php`
Expected: FAIL (`Call to undefined method …parseCount()`).

- [ ] **Step 3: Implémenter le bloc facettes**

Remplacer le contenu de `src/Pages/v9/FrontOffice/Category/Page.php` :

```php
<?php

namespace PrestaFlow\Library\Pages\v9\FrontOffice\Category;

use PrestaFlow\Library\Exceptions\SkipTestException;
use PrestaFlow\Library\Pages\v9\FrontOffice\Listing\Page as BasePage;

/**
 * A category page, and the filters ps_facetedsearch adds to it.
 *
 * Classic and Hummingbird share the parts read here: every filter value is an
 * input carrying data-search-url inside a section.facet, its .facet-label ends
 * with "(n)" when the module shows product counts, active filters are
 * a.js-search-link in #js-active-search-filters, and the counter sits in
 * .total-products. Labels are translated: values are compared by what the
 * page shows, never by a hardcoded name. Price sliders are not read.
 */
class Page extends BasePage
{
    public string $url = '{index}-category';

    public const NO_PURCHASABLE_ON_LISTING = 'No product of this category can be added to the cart as it is.';

    public const NO_FACETED_CATEGORY = 'No category of this shop shows filters (is ps_facetedsearch hooked on the left column?): set PRESTAFLOW_CATEGORY to a category that does.';

    public const NO_NARROWING_FACET = 'No filter value of this category narrows its list without emptying it: set PRESTAFLOW_CATEGORY to a category with more varied products.';

    public function defineSelectors()
    {
        return [
            ...parent::defineSelectors(),
            'facetValueInput' => 'section.facet input[data-search-url]',
            'activeFilterLink' => '#js-active-search-filters a.js-search-link',
            'clearAllButton' => '.js-search-filters-clear-all',
            'totalProducts' => '#js-product-list-top .total-products',
        ];
    }

    public static function parseCount(string $label): ?int
    {
        return preg_match('/\((\d+)\)\s*$/u', trim($label), $matches) === 1 ? (int) $matches[1] : null;
    }

    public static function stripCount(string $label): string
    {
        return trim((string) preg_replace('/\s*\(\d+\)\s*$/u', '', trim($label)));
    }

    public static function parseTotal(string $text): ?int
    {
        return preg_match('/\d+/', $text, $matches) === 1 ? (int) $matches[0] : null;
    }

    /**
     * The first value that is not applied yet and narrows the list without
     * emptying it (0 < count < total), null when there is none.
     */
    public static function pickFacetValue(array $values, int $total): ?array
    {
        foreach ($values as $value) {
            $count = $value['count'] ?? null;
            if (empty($value['active']) && is_int($count) && $count > 0 && $count < $total) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Category $categoryId when given, otherwise the first discovered category
     * that lists products AND shows filters. Skips the rest of the suite when
     * there is none.
     */
    public function goToFacetedCategory(mixed $categoryId = null): void
    {
        if ($categoryId !== null && $categoryId !== '') {
            $this->goToCategory($categoryId);
            if (!$this->hasFacets()) {
                throw new SkipTestException(self::NO_FACETED_CATEGORY, skipRemaining: true);
            }

            return;
        }

        foreach ($this->discoverListingUrls(allProducts: false) as $url) {
            try {
                $this->goToUrlInPlace($url);
                $this->waitForPageLoaded();
            } catch (\Throwable) {
                continue;
            }

            if ($this->countProducts() > 0 && $this->hasFacets()) {
                return;
            }
        }

        throw new SkipTestException(self::NO_FACETED_CATEGORY, skipRemaining: true);
    }

    public function hasFacets(): bool
    {
        return $this->elementIsVisible($this->getSelector('facetValueInput'), 3000)
            || $this->countElements($this->getSelector('facetValueInput')) > 0;
    }

    /**
     * Every checkbox or radio filter value, as
     * ['id', 'facet', 'label', 'count' (null without counts), 'url', 'active'].
     */
    public function getFacetValues(): array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(i){'
            . 'var s=i.closest("section.facet");var l=i.closest(".facet-label")||i.parentElement;'
            . 'var t=s?(s.getAttribute("data-name")||((s.querySelector(".facet-title,.accordion-button")||{}).textContent)||""):"";'
            . 'return {id:i.id,facet:t.replace(/\s+/g," ").trim(),text:(l?l.textContent:"").replace(/\s+/g," ").trim(),'
            . 'url:i.getAttribute("data-search-url"),active:!!i.checked};}));})(%s)',
            json_encode($this->getSelector('facetValueInput'))
        ))->getReturnValue();

        $values = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($values)) {
            return [];
        }

        return array_map(static fn (array $value): array => [
            'id' => (string) $value['id'],
            'facet' => (string) $value['facet'],
            'label' => self::stripCount((string) $value['text']),
            'count' => self::parseCount((string) $value['text']),
            'url' => (string) $value['url'],
            'active' => (bool) $value['active'],
        ], $values);
    }

    public function hasQuantities(): bool
    {
        foreach ($this->getFacetValues() as $value) {
            if ($value['count'] !== null) {
                return true;
            }
        }

        return false;
    }

    /** pickFacetValue() on this page, or a skip of the rest of the suite. */
    public function pickNarrowingFacetValue(): array
    {
        $value = self::pickFacetValue($this->getFacetValues(), $this->getTotalProducts());
        if ($value === null) {
            throw new SkipTestException(self::NO_NARROWING_FACET, skipRemaining: true);
        }

        return $value;
    }

    /**
     * Tick a filter value as a shopper does. The theme's JavaScript reloads
     * the list and pushes the filters to the URL (q=): true once both the URL
     * and the active filters show it.
     */
    public function applyFacetValue(array $value): bool
    {
        $this->getPage()->evaluate(sprintf(
            '(function(){var i=document.getElementById(%s);if(i){i.click();}})()',
            json_encode((string) ($value['id'] ?? ''))
        ));

        return $this->waitForJsCondition(sprintf(
            'location.search.indexOf("q=")>=0 && document.querySelectorAll(%s).length>0',
            json_encode($this->getSelector('activeFilterLink'))
        ), 15000);
    }

    /** Labels of the active filters ("Couleur : Blanc"), as the page shows them. */
    public function getActiveFilters(): array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(a){'
            . 'var li=a.closest("li")||a;return li.textContent.replace(/\s+/g," ").trim();}));})(%s)',
            json_encode($this->getSelector('activeFilterLink'))
        ))->getReturnValue();

        $labels = is_string($json) ? json_decode($json, true) : null;

        return is_array($labels) ? array_values(array_filter($labels, 'is_string')) : [];
    }

    /** "Clear all": true once the URL and the page carry no filter. */
    public function clearAllFilters(): bool
    {
        $this->getPage()->evaluate(sprintf(
            '(function(sel){var b=[].slice.call(document.querySelectorAll(sel));'
            . 'var v=b.find(function(e){return e.offsetParent!==null;})||b[0];if(v){v.click();}})(%s)',
            json_encode($this->getSelector('clearAllButton'))
        ));

        return $this->waitForJsCondition(sprintf(
            'location.search.indexOf("q=")<0 && document.querySelectorAll(%s).length===0',
            json_encode($this->getSelector('activeFilterLink'))
        ), 15000);
    }

    /** Products of the whole (filtered) list, read from the counter above it. */
    public function getTotalProducts(): int
    {
        $text = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.textContent:"";})()',
            json_encode($this->getSelector('totalProducts'))
        ))->getReturnValue();

        return self::parseTotal(is_string($text) ? $text : '') ?? $this->countProducts();
    }

    public function currentUrl(): string
    {
        $href = $this->getPage()->evaluate('location.href')->getReturnValue();

        return is_string($href) ? $href : '';
    }

    private function countElements(string $selector): int
    {
        $count = $this->getPage()->evaluate(sprintf('document.querySelectorAll(%s).length', json_encode($selector)))->getReturnValue();

        return is_int($count) ? $count : 0;
    }
}
```

- [ ] **Step 4: Lancer les tests, vérifier qu'ils passent (dont les tests existants du listing)**

Run: `vendor/bin/phpunit tests/Unit/Pages/FrontOfficeFacetsTest.php tests/Unit/Pages/ListingProductLinkTest.php tests/Unit/Pages/ListingTitleSelectorTest.php tests/Unit/Pages/ThemeInheritanceTest.php`
Expected: OK.

- [ ] **Step 5: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Pages/v9/FrontOffice/Category/Page.php tests/Unit/Pages/FrontOfficeFacetsTest.php
git commit -m "feat(facets): bloc facettes de la page catégorie (Classic et Hummingbird)"
```

---

### Task 4: Suite `SearchTest`

**Goal:** une suite rejouable qui prouve qu'un alias créé en BO fait trouver le produit par la recherche de l'en-tête, puis plus rien une fois retiré.

**Files:**
- Create: `src/Tests/Suites/Modules/SearchTest.php`
- Modify: `tests/Unit/Suites/ModuleSuitesTest.php`

**Acceptance Criteria:**
- [ ] Groupes `modules`, `demo`, `search` ; `EnsureModule::class` avec `'ps_searchbar'` ; aucun `->todo(` ni `->skip(`
- [ ] L'alias est une constante `ALIAS = 'pfdemoalias'`, nettoyé au début et à la fin
- [ ] La locale du run est passée à `EnsureModule`

**Verify:** `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → OK

**Steps:**

- [ ] **Step 1: Étendre le test structurel (échec attendu)**

Dans `tests/Unit/Suites/ModuleSuitesTest.php`, ajouter au tableau de `suites()` :

```php
            'search' => ['SearchTest', 'search', 'ps_searchbar'],
            'facetedsearch' => ['FacetedSearchTest', 'facetedsearch', 'ps_facetedsearch'],
```

Run: `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php`
Expected: FAIL pour `search` et `facetedsearch` (classes absentes). La partie `facetedsearch` passera à la tâche 5.

- [ ] **Step 2: Écrire la suite**

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Search (ps_searchbar): a search alias set by the merchant is understood by
 * the shop's search field.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. a purchasable product is picked, with a word of its name;
 * 3. the alias "pfdemoalias" is removed if an interrupted run left it, and
 *    the header search does not find the product with it;
 * 4. the merchant adds "pfdemoalias" as an alias of that word (Shop
 *    Parameters > Search > Aliases);
 * 5. the header search for "pfdemoalias" now finds the product;
 * 6. the alias is removed, and the search no longer finds it.
 *
 * Re-runnable and harmless: only the suite's own alias is added and removed,
 * the merchant's other aliases of the same word are kept (PrestaShop posts a
 * term's aliases all together, see BackOffice\ShopParameters\Search).
 */
class SearchTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'search'];

    public const ALIAS = 'pfdemoalias';

    public function init()
    {
        $locale = $this->getLocale();

        $this
        ->describe('Search module: an alias set in the back office finds the product')
        ->scenario(EnsureModule::class, ['module' => 'ps_searchbar', 'locale' => $locale]);

        $this->importPage('BackOffice\ShopParameters\Search');
        $this->importPage('FrontOffice\Product');
        $this->importPage('FrontOffice\Search');

        extract($this->pages);

        $searchAlias = function (bool $expectFound) use ($frontOfficeSearchPage) {
            $frontOfficeSearchPage->goToPage('index');
            $frontOfficeSearchPage->requireHeaderSearch();
            $frontOfficeSearchPage->searchFromHeader(self::ALIAS);

            Expect::that($frontOfficeSearchPage->isSearchPage())->equals(true);
            Expect::that($frontOfficeSearchPage->hasResultProduct($this->retrieve('productId')))
                ->equals($expectFound, $expectFound ? 'l\'alias trouve le produit' : 'l\'alias ne trouve pas le produit');
        };

        $this
        ->it('pick a product and a word of its name', function () use ($frontOfficeProductPage, $frontOfficeSearchPage) {
            $frontOfficeProductPage->goToPurchasableProduct();

            $this->store('productId', $frontOfficeProductPage->getProductId());
            $this->store('searchWord', $frontOfficeSearchPage->pickSearchWord($frontOfficeProductPage->getProductName()));

            Expect::that($this->retrieve('productId'))->isGreaterThan(0);
            Expect::that($this->retrieve('searchWord'))->isNotEmpty();
        })
        ->it('start without the alias', function () use ($backOfficeShopParametersSearchPage) {
            $backOfficeShopParametersSearchPage->goToPage('index');
            $backOfficeShopParametersSearchPage->goTo();

            Expect::that($backOfficeShopParametersSearchPage->removeAlias(self::ALIAS))->equals(true);
        })
        ->it('the alias finds nothing yet', fn () => $searchAlias(false))
        ->it('add the alias in Shop Parameters > Search', function () use ($backOfficeShopParametersSearchPage) {
            $backOfficeShopParametersSearchPage->goToPage('index');
            $backOfficeShopParametersSearchPage->goTo();

            Expect::that($backOfficeShopParametersSearchPage->addAlias(self::ALIAS, $this->retrieve('searchWord')))
                ->equals(true, 'alias ' . self::ALIAS . ' présent dans la grille');
            Expect::that($backOfficeShopParametersSearchPage->findTermOf(self::ALIAS))
                ->equals(mb_strtolower($this->retrieve('searchWord')));
        })
        ->it('the header search finds the product through the alias', fn () => $searchAlias(true))
        ->it('remove the alias', function () use ($backOfficeShopParametersSearchPage) {
            $backOfficeShopParametersSearchPage->goToPage('index');
            $backOfficeShopParametersSearchPage->goTo();

            Expect::that($backOfficeShopParametersSearchPage->removeAlias(self::ALIAS))->equals(true);
        })
        ->it('the alias finds nothing again', fn () => $searchAlias(false));
    }
}
```

Note : `findTermOf` renvoie le terme tel que la grille l'affiche. Si PrestaShop le stocke avec une autre casse ou d'autres accents que le mot choisi, comparer avec `Page::sameTerm` au lieu de `equals`, et le noter dans le rapport de tâche.

- [ ] **Step 3: Lancer le test structurel**

Run: `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php --filter search`
Expected: OK pour `search`. (`facetedsearch` échoue toujours jusqu'à la tâche 5.)

- [ ] **Step 4: Exécution réelle (Classic)**

Run: `PRESTAFLOW_LOCALE=fr php bin/prestaflow run src/Tests/Suites/Modules/SearchTest.php`
Expected: tout au vert. Puis relancer la même commande : encore au vert, ce qui prouve que la suite est rejouable. Vérifier ensuite dans la grille BO que `blouse` garde `bloose, blues`.

- [ ] **Step 5: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Tests/Suites/Modules/SearchTest.php tests/Unit/Suites/ModuleSuitesTest.php
git commit -m "feat(modules): suite démo Recherche (alias BO → recherche FO)"
```

---

### Task 5: Suite `FacetedSearchTest`

**Goal:** une suite rejouable qui prouve que le réglage BO des compteurs s'affiche sur les facettes, qu'un filtre réduit la liste à son compte et que « Tout effacer » la rétablit. Le réglage initial est remis à la fin.

**Files:**
- Create: `src/Tests/Suites/Modules/FacetedSearchTest.php`

**Acceptance Criteria:**
- [ ] Groupes `modules`, `demo`, `facetedsearch` ; `EnsureModule::class` avec `'ps_facetedsearch'` ; aucun `->todo(` ni `->skip(`
- [ ] Catégorie : `PRESTAFLOW_CATEGORY` si défini, sinon une catégorie découverte qui a des facettes
- [ ] Le réglage « nombre de produits » retrouve sa valeur initiale à la fin

**Verify:** `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → OK (les 4 suites)

**Steps:**

- [ ] **Step 1: Écrire la suite**

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Library\Utils\Env;

/**
 * Faceted search (ps_facetedsearch): what the merchant sets shows on the
 * category filters, and the filters really narrow the list.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the merchant turns "Show the number of matching products" on;
 * 3. on a category with filters, every value shows its count "(n)";
 * 4. ticking a value narrows the list to exactly n products, shows the
 *    active filter and puts the filters in the URL;
 * 5. "Clear all" brings the whole list back;
 * 6. with the setting off, the counts are gone; the setting is then put
 *    back as it was before the run.
 *
 * The category is PRESTAFLOW_CATEGORY when set, otherwise the first category
 * of the shop that shows filters. Labels are the shop's own (translated):
 * the suite compares counts and what the page shows, never a hardcoded name.
 */
class FacetedSearchTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'facetedsearch'];

    public function init()
    {
        $locale = $this->getLocale();
        $category = Env::get('PRESTAFLOW_CATEGORY', null);

        $this
        ->describe('Faceted search module: product counts set in the back office, filters that narrow the list')
        ->scenario(EnsureModule::class, ['module' => 'ps_facetedsearch', 'locale' => $locale]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\FacetedSearch');
        $this->importPage('FrontOffice\Category');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_facetedsearch');

            Expect::that($backOfficeModulesPage->openConfiguration('ps_facetedsearch'))->equals(true);
        };

        $this
        ->it('turn the product counts on in the module configuration', function () use ($openConfiguration, $backOfficeModulesFacetedSearchPage) {
            $openConfiguration();
            $this->store('initialShowQuantities', $backOfficeModulesFacetedSearchPage->isShowQuantities());

            $backOfficeModulesFacetedSearchPage->setShowQuantities(true);
            Expect::that($backOfficeModulesFacetedSearchPage->save())->equals(true);
            Expect::that($backOfficeModulesFacetedSearchPage->isShowQuantities())->equals(true);
        })
        ->it('every filter value of a category shows its product count', function () use ($frontOfficeCategoryPage, $category) {
            $frontOfficeCategoryPage->goToFacetedCategory($category);
            $this->store('categoryUrl', $frontOfficeCategoryPage->currentUrl());
            $this->store('total', $frontOfficeCategoryPage->getTotalProducts());

            Expect::that(count($frontOfficeCategoryPage->getFacetValues()))->isGreaterThan(0);
            Expect::that($frontOfficeCategoryPage->hasQuantities())->equals(true);
            Expect::that($this->retrieve('total'))->isGreaterThan(1);
        })
        ->it('a filter narrows the list to its count', function () use ($frontOfficeCategoryPage) {
            $value = $frontOfficeCategoryPage->pickNarrowingFacetValue();

            Expect::that($frontOfficeCategoryPage->applyFacetValue($value))->equals(true, 'filtre appliqué (q= dans l\'URL)');
            Expect::that($frontOfficeCategoryPage->getTotalProducts())->equals($value['count']);

            $active = $frontOfficeCategoryPage->getActiveFilters();
            Expect::that(count($active))->equals(1);
            Expect::that($active[0])->contains($value['label']);
        })
        ->it('"Clear all" brings the whole list back', function () use ($frontOfficeCategoryPage) {
            Expect::that($frontOfficeCategoryPage->clearAllFilters())->equals(true);
            Expect::that($frontOfficeCategoryPage->getTotalProducts())->equals($this->retrieve('total'));
            Expect::that(count($frontOfficeCategoryPage->getActiveFilters()))->equals(0);
        })
        ->it('without the setting, the counts disappear', function () use ($openConfiguration, $backOfficeModulesFacetedSearchPage, $frontOfficeCategoryPage) {
            $openConfiguration();
            $backOfficeModulesFacetedSearchPage->setShowQuantities(false);
            Expect::that($backOfficeModulesFacetedSearchPage->save())->equals(true);

            $frontOfficeCategoryPage->goToUrl($this->retrieve('categoryUrl'));
            $frontOfficeCategoryPage->waitForPageLoaded();

            Expect::that(count($frontOfficeCategoryPage->getFacetValues()))->isGreaterThan(0);
            Expect::that($frontOfficeCategoryPage->hasQuantities())->equals(false);
        })
        ->it('put the setting back as it was', function () use ($openConfiguration, $backOfficeModulesFacetedSearchPage) {
            $initial = (bool) $this->retrieve('initialShowQuantities', true);

            $openConfiguration();
            if ($initial) {
                $backOfficeModulesFacetedSearchPage->setShowQuantities(true);
                Expect::that($backOfficeModulesFacetedSearchPage->save())->equals(true);
            }

            Expect::that($backOfficeModulesFacetedSearchPage->isShowQuantities())->equals($initial);
        });
    }
}
```

Avant d'écrire la suite, vérifier la signature de `Env::get` dans `src/Utils/Env.php`. Elle est déjà utilisée sous la forme `Env::get('PRESTAFLOW_MODULE', 'blockwishlist')`.

- [ ] **Step 2: Lancer le test structurel**

Run: `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php`
Expected: OK (wishlist, newsletter, search, facetedsearch).

- [ ] **Step 3: Exécution réelle (Classic), deux fois**

Run: `PRESTAFLOW_LOCALE=fr php bin/prestaflow run src/Tests/Suites/Modules/FacetedSearchTest.php` (deux fois)
Expected: tout au vert les deux fois. En BO, « Afficher le nombre de produits » retrouve sa valeur de départ (actif sur la boutique locale).

- [ ] **Step 4: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Tests/Suites/Modules/FacetedSearchTest.php
git commit -m "feat(modules): suite démo Facettes (compteurs BO → filtres FO)"
```

---

### Task 6: Validation réelle Classic + Hummingbird, nettoyage

**Goal:** les deux suites passent deux fois de suite en Classic puis en Hummingbird. La boutique revient en Classic, la sonde est supprimée et toute la suite PHPUnit est verte.

**Files:**
- Delete: `src/Tests/Suites/Probe/DomProbe.php` (et le dossier `Probe`)
- Modify (seulement si l'exécution le montre) : `src/Themes/hummingbird/9.0.json`, ou la page concernée

**Acceptance Criteria:**
- [ ] `SearchTest` et `FacetedSearchTest` sont au vert deux fois de suite en Classic
- [ ] Les mêmes, au vert deux fois de suite en Hummingbird
- [ ] La boutique est remise en Classic à la fin
- [ ] `vendor/bin/phpunit` est entièrement vert
- [ ] `src/Tests/Suites/Probe` n'existe plus

**Verify:** `vendor/bin/phpunit` → OK ; `git status --short` ne montre que les fichiers de ce plan

**Steps:**

- [ ] **Step 1: Supprimer la sonde**

```bash
rm -r src/Tests/Suites/Probe
```

- [ ] **Step 2: Classic, deux fois**

Run, deux fois de suite :
```bash
PRESTAFLOW_LOCALE=fr php bin/prestaflow run src/Tests/Suites/Modules/SearchTest.php
```
```bash
PRESTAFLOW_LOCALE=fr php bin/prestaflow run src/Tests/Suites/Modules/FacetedSearchTest.php
```
Expected: tout au vert.

- [ ] **Step 3: Passer la boutique en Hummingbird**

Run: `PRESTAFLOW_LOCALE=fr PRESTAFLOW_THEME=hummingbird php bin/prestaflow run src/Tests/Suites/Scenarios/SwitchTheme.php`
Expected: vert.

- [ ] **Step 4: Hummingbird, deux fois**

Run, deux fois de suite :
```bash
PRESTAFLOW_LOCALE=fr PRESTAFLOW_THEME=hummingbird php bin/prestaflow run src/Tests/Suites/Modules/SearchTest.php
```
```bash
PRESTAFLOW_LOCALE=fr PRESTAFLOW_THEME=hummingbird php bin/prestaflow run src/Tests/Suites/Modules/FacetedSearchTest.php
```
Expected: tout au vert. Un écart propre à Hummingbird se corrige dans `src/Themes/hummingbird/9.0.json` (clé `FrontOffice.Category`), jamais en codant le thème en dur dans une suite. Après chaque correction, relancer `vendor/bin/phpunit tests/Unit/Pages/ThemeInheritanceTest.php tests/Unit/Pages/HummingbirdVersionsTest.php`.

- [ ] **Step 5: Remettre la boutique en Classic**

Run: `PRESTAFLOW_LOCALE=fr PRESTAFLOW_THEME=classic php bin/prestaflow run src/Tests/Suites/Scenarios/SwitchTheme.php`
Expected: vert.

- [ ] **Step 6: Suite unitaire complète**

Run: `vendor/bin/phpunit`
Expected: OK.

- [ ] **Step 7: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add docs/superpowers/specs/2026-11-30-native-modules-lot2-design.md docs/superpowers/plans/2026-11-30-native-modules-lot2.md
git commit -m "docs(modules): spec et plan du lot 2 (Recherche, Facettes)"
```
