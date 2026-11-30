# Modules natifs — Lot 1 (fondations, Wishlist, Newsletter) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers-extended-cc:subagent-driven-development (recommended) or superpowers-extended-cc:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rendre testables les modules natifs `blockwishlist` et `ps_emailsubscription` sur PS9 : pages BO/FO, scénario-fixture `EnsureModule`, et deux suites démo / exemple / non-régression (`WishlistTest`, `NewsletterTest`).

**Architecture:** La page `BackOffice\Modules` (Module Manager) gagne des méthodes génériques fondées sur les attributs de la carte de module (`data-tech-name`, `data-installed`, `data-active`) et sur le lien « Configurer » qui porte le jeton de sécurité (jamais d'URL d'admin construite à la main). Une page BO par module de configuration, une page FO `Wishlist`, un bloc newsletter sur la page FO commune. Le scénario `EnsureModule` garantit l'état final « installé et actif ». Les suites assemblent le tout.

**Tech Stack:** PHP 8.2+, chrome-php (headless Chromium), PHPUnit 11 (`vendor/bin/phpunit`), boutique PS9 locale `https://9.0.0-rc.1.test/` (sources dans `/Users/jonathan/Documents/PrestaShop/9.0.0-rc.1`).

**Spec :** `docs/superpowers/specs/2026-11-30-native-modules-lot1-design.md`

**Règles du dépôt :**
- **Aucun commit sans instruction explicite de l'utilisateur.** Les étapes « Commit » ci-dessous préparent seulement le `git add` et le message ; on ne lance `git commit` que si l'utilisateur l'a demandé.
- Les sélecteurs viennent du HTML réel de PS9 (gabarits cités dans chaque tâche). Si l'exécution réelle montre qu'un sélecteur ne correspond pas, on le corrige d'après le DOM observé (via `explore_shop` / `get_exploration` du serveur MCP prestaflow ou la source du gabarit), et on note la correction dans le rapport de tâche.
- Lancer une suite réelle : `php bin/prestaflow run <chemin>` (lit `.env` / `.env.local` ; thème via `PRESTAFLOW_THEME`, `classic` par défaut).

---

## File Structure

| Fichier | Rôle |
|---|---|
| `src/Pages/v9/BackOffice/Modules/Page.php` (modifié) | Module Manager : recherche, état d'un module, installation, activation, lien de configuration |
| `src/Pages/v9/BackOffice/Modules/Blockwishlist/Page.php` (nouveau) | Configuration BO de `blockwishlist` : onglet Statistiques, rafraîchissement, lecture du top produits |
| `src/Pages/v9/BackOffice/Modules/EmailSubscription/Page.php` (nouveau) | Configuration BO de `ps_emailsubscription` : options, liste des inscrits, email unique |
| `src/Pages/v9/FrontOffice/Wishlist/Page.php` (nouveau) | « Mes listes » côté client : ouverture de la liste par défaut, lecture et vidage |
| `src/Pages/v9/FrontOffice/Page.php` (modifié) | Bloc newsletter du pied de page (`subscribeNewsletter`) |
| `src/Themes/hummingbird.json` (modifié) | Sélecteurs Hummingbird : bouton wishlist du listing, bloc newsletter |
| `src/Scenarios/EnsureModule.php` (nouveau) | Fixture : module installé et actif |
| `src/Tests/Suites/Scenarios/EnsureModule.php` (nouveau) | Wrapper exécutable du scénario |
| `src/Tests/Suites/Modules/WishlistTest.php` (réécrit) | Suite Wishlist |
| `src/Tests/Suites/Modules/NewsletterTest.php` (nouveau) | Suite Newsletter |
| `tests/Unit/Pages/BackOfficeModulesTest.php` (nouveau) | Tests unitaires Module Manager |
| `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` (nouveau) | Tests unitaires des deux pages de configuration |
| `tests/Unit/Pages/FrontOfficeWishlistNewsletterTest.php` (nouveau) | Tests unitaires FO (Wishlist, newsletter, sélecteurs Hummingbird) |
| `tests/Unit/Scenarios/EnsureModuleTest.php` (nouveau) | Tests unitaires du scénario |
| `tests/Unit/Suites/ModuleSuitesTest.php` (nouveau) | Tests structurels des deux suites (groupes, scénarios utilisés) |

Fabrique commune des tests unitaires de pages (reprise de `tests/Unit/Pages/BackOfficeProductsTest.php`) : on instancie la page avec des globals factices, sans navigateur.

---

### Task 1: Module Manager générique

**Goal:** `BackOffice\Modules\Page` sait retrouver un module par son nom technique, lire son état, l'installer, l'activer et ouvrir sa configuration via le lien qui porte le jeton.

**Files:**
- Modify: `src/Pages/v9/BackOffice/Modules/Page.php`
- Test: `tests/Unit/Pages/BackOfficeModulesTest.php`

**Référence HTML (PS9) :** `src/PrestaShopBundle/Resources/views/Admin/Module/Includes/card_list.html.twig` (carte `.module-item[data-tech-name][data-installed][data-active]`), `action_button.html.twig` (lien « Configurer » `<a href="…configure=…&token=…">`, autres actions `button.module_action_menu_<action>`), `menu_top.html.twig` (`#module-search-bar`, `#module-search-button`).

**Acceptance Criteria:**
- [ ] `moduleCardSelector('blockwishlist')` renvoie `.module-item[data-tech-name="blockwishlist"]`
- [ ] `moduleCardSelector()` lève `\InvalidArgumentException` pour un nom hors `[A-Za-z0-9_]`
- [ ] Les méthodes `searchModule`, `isListed`, `isInstalled`, `isEnabled`, `install`, `enable`, `getConfigurationUrl`, `openConfiguration` existent
- [ ] `getConfigurationUrl` lit un `href` (jamais d'URL construite)

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModulesTest.php` → OK

**Steps:**

- [ ] **Step 1: Écrire le test qui échoue**

```php
<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class BackOfficeModulesTest extends TestCase
{
    private function make(): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Modules\\Page';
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

    public function testCardSelectorTargetsTheTechnicalName(): void
    {
        $this->assertSame(
            '.module-item[data-tech-name="blockwishlist"]',
            $this->make()->moduleCardSelector('blockwishlist')
        );
    }

    public function testCardSelectorRejectsANameThatWouldBreakTheSelector(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->make()->moduleCardSelector('foo"] , body');
    }

    public function testDeclaresTheModuleManagerSelectors(): void
    {
        $selectors = $this->make()->selectors;
        foreach (['searchInput', 'searchButton', 'moduleCard', 'installButton', 'enableButton', 'configureLink'] as $key) {
            $this->assertArrayHasKey($key, $selectors, $key);
        }
        $this->assertSame('#module-search-bar', $selectors['searchInput']);
        $this->assertStringContainsString('a[href*="configure="]', $selectors['configureLink']);
    }

    public function testHasTheModuleActions(): void
    {
        $page = $this->make();
        foreach (['searchModule', 'isListed', 'isInstalled', 'isEnabled', 'install', 'enable', 'getConfigurationUrl', 'openConfiguration'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
    }

    public function testConfigurationUrlIsReadFromTheCardNotBuilt(): void
    {
        $ref = new \ReflectionMethod($this->make(), 'getConfigurationUrl');
        $lines = file($ref->getFileName());
        $body = implode('', array_slice($lines, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1));

        $this->assertStringContainsString('configureLink', $body);
        $this->assertStringNotContainsString('controller=AdminModules', $body);
    }
}
```

- [ ] **Step 2: Lancer le test, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModulesTest.php`
Expected: FAIL (`Call to undefined method …moduleCardSelector()`).

- [ ] **Step 3: Implémenter la page**

Remplacer le contenu de `src/Pages/v9/BackOffice/Modules/Page.php` :

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Module Manager ("Modules > Module Manager").
 *
 * Every module is a card carrying its state in data attributes
 * (data-tech-name, data-installed, data-active): this page reads those
 * rather than button labels, which are translated.
 *
 * The admin URLs of a module carry a security token. A hand-built
 * `controller=AdminModules&configure=…` is answered with an "Invalid security
 * token" page, so the configuration URL is always READ from the card's
 * "Configure" link, never assembled.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Module manager';
    public string $menuSelector = '#subtab-AdminModulesSf';
    public string $parentMenuSelector = '#subtab-AdminParentModulesSf';

    public function defineSelectors()
    {
        return [
            'pageHeading' => '.page-title',
            'searchInput' => '#module-search-bar',
            'searchButton' => '#module-search-button',
            'moduleCard' => '.module-item[data-tech-name="${module}"]',
            'installButton' => '.module-item[data-tech-name="${module}"] .module_action_menu_install',
            'enableButton' => '.module-item[data-tech-name="${module}"] .module_action_menu_enable',
            'configureLink' => '.module-item[data-tech-name="${module}"] a[href*="configure="]',
        ];
    }

    public function goTo(): void
    {
        $this->goToSubMenu($this->parentMenuSelector, $this->menuSelector);
    }

    /**
     * The card selector for a technical name. The name is spliced into a CSS
     * attribute selector, so anything outside [A-Za-z0-9_] — which no module
     * technical name contains — is refused rather than escaped.
     */
    public function moduleCardSelector(string $name): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new \InvalidArgumentException(sprintf('Nom technique de module invalide : %s', $name));
        }

        return $this->getSelector('moduleCard', ['module' => $name]);
    }

    /**
     * Filter the list on the technical name, so the card is rendered and
     * clickable (the manager folds long categories).
     */
    public function searchModule(string $name): void
    {
        $this->setValue($this->getSelector('searchInput'), $name);
        $this->click($this->getSelector('searchButton'));
        $this->elementIsVisible($this->moduleCardSelector($name), 5000);
    }

    public function isListed(string $name): bool
    {
        return $this->cardAttribute($name, 'data-tech-name') !== null;
    }

    public function isInstalled(string $name): bool
    {
        return $this->cardAttribute($name, 'data-installed') === '1';
    }

    public function isEnabled(string $name): bool
    {
        return $this->cardAttribute($name, 'data-active') === '1';
    }

    public function install(string $name): bool
    {
        return $this->runCardAction($name, 'installButton', 'isInstalled');
    }

    public function enable(string $name): bool
    {
        return $this->runCardAction($name, 'enableButton', 'isEnabled');
    }

    /**
     * The "Configure" link of the card, token included, or null when the
     * module has no configuration page (or is not installed).
     */
    public function getConfigurationUrl(string $name): ?string
    {
        $this->moduleCardSelector($name);
        $selector = json_encode($this->getSelector('configureLink', ['module' => $name]));
        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e&&e.href?e.href:null;})()',
            $selector
        ))->getReturnValue();

        return is_string($href) && $href !== '' ? $href : null;
    }

    public function openConfiguration(string $name): bool
    {
        $url = $this->getConfigurationUrl($name);
        if ($url === null) {
            return false;
        }

        $this->getPage()->navigate($url)->waitForNavigation(\HeadlessChromium\Page::DOM_CONTENT_LOADED, $this->navigationTimeout);

        return true;
    }

    private function cardAttribute(string $name, string $attribute): ?string
    {
        $value = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.getAttribute(%s):null;})()',
            json_encode($this->moduleCardSelector($name)),
            json_encode($attribute)
        ))->getReturnValue();

        return is_string($value) ? $value : null;
    }

    /**
     * Click a card action, then judge the result on a FRESH Module Manager:
     * the action is an AJAX call whose in-page re-rendering is not a contract,
     * the card attributes after a reload are.
     */
    private function runCardAction(string $name, string $buttonKey, string $stateMethod): bool
    {
        if ($this->{$stateMethod}($name)) {
            return true;
        }

        $button = $this->getSelector($buttonKey, ['module' => $name]);
        $this->click($button);
        // The button disappears once the action succeeded (the menu is
        // re-rendered with the next possible action). A timeout here is not
        // fatal: the reload below is the verdict.
        $this->waitForJsCondition('!document.querySelector(' . json_encode($button) . ')', 30000);

        // Installing or enabling a module rebuilds the Symfony container
        // cache, and the next back-office request can answer HTTP 500 while
        // it does (same trap as Theme::reopenUntilReady): reopen until the
        // manager is back before judging.
        for ($try = 1; $try <= 3; ++$try) {
            $this->goTo();
            if ($this->elementIsVisible($this->getSelector('searchInput'), 5000)) {
                break;
            }
        }
        $this->searchModule($name);

        return $this->{$stateMethod}($name);
    }
}
```

- [ ] **Step 4: Lancer le test, vérifier le succès**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModulesTest.php`
Expected: OK (5 tests).

- [ ] **Step 5: Commit (uniquement sur instruction de l'utilisateur)**

```bash
git add src/Pages/v9/BackOffice/Modules/Page.php tests/Unit/Pages/BackOfficeModulesTest.php
git commit -m "feat(bo): Module Manager générique (état, installation, activation, configuration)"
```

---

### Task 2: Scénario-fixture `EnsureModule`

**Goal:** Un scénario qui garantit qu'un module est installé et actif, avec un échec explicite si le module n'existe pas sur la boutique.

**Files:**
- Create: `src/Scenarios/EnsureModule.php`
- Create: `src/Tests/Suites/Scenarios/EnsureModule.php`
- Test: `tests/Unit/Scenarios/EnsureModuleTest.php`

**Acceptance Criteria:**
- [ ] Le scénario étend `Scenario`, le wrapper étend `TestsSuite` avec le groupe `modules`
- [ ] Le paramètre `module` est `null` par défaut ; le scénario lève `\InvalidArgumentException` s'il n'est pas fourni
- [ ] Exécuté sur la boutique avec `module=blockwishlist`, le scénario passe (deux fois de suite)

**Verify:** `vendor/bin/phpunit tests/Unit/Scenarios/EnsureModuleTest.php` → OK ; puis `PRESTAFLOW_MODULE=blockwishlist php bin/prestaflow run src/Tests/Suites/Scenarios/EnsureModule.php` → tous les tests au vert.

**Steps:**

- [ ] **Step 1: Écrire le test qui échoue**

```php
<?php

namespace PrestaFlow\Tests\Unit\Scenarios;

use PHPUnit\Framework\TestCase;

final class EnsureModuleTest extends TestCase
{
    public function testScenarioAndSuiteExist(): void
    {
        $scenario = 'PrestaFlow\\Library\\Scenarios\\EnsureModule';
        $suite = 'PrestaFlow\\Library\\Tests\\Suites\\Scenarios\\EnsureModule';

        $this->assertTrue(is_subclass_of($scenario, 'PrestaFlow\\Library\\Scenarios\\Scenario'));
        $this->assertTrue(is_subclass_of($suite, 'PrestaFlow\\Library\\Tests\\TestsSuite'));

        $groups = (new \ReflectionClass($suite))->getDefaultProperties()['groups'] ?? [];
        $this->assertContains('modules', $groups);
    }

    public function testModuleHasNoDefault(): void
    {
        $params = (new \ReflectionClass('PrestaFlow\\Library\\Scenarios\\EnsureModule'))
            ->getDefaultProperties()['params'] ?? [];

        $this->assertArrayHasKey('module', $params);
        $this->assertNull($params['module'], 'a fixture that silently picks a module proves nothing');
    }
}
```

- [ ] **Step 2: Lancer le test, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Scenarios/EnsureModuleTest.php`
Expected: FAIL (classe inexistante).

- [ ] **Step 3: Implémenter le scénario**

`src/Scenarios/EnsureModule.php` :

```php
<?php

namespace PrestaFlow\Library\Scenarios;

use PrestaFlow\Library\Expects\Expect;

/**
 * Make sure a module is installed and enabled, through the Module Manager.
 *
 * A fixture, like EnsureTestAccount and SwitchTheme: what it guarantees is
 * the END STATE, so a module already installed and enabled is a legitimate
 * pass. A module that is not on the shop at all fails here, with its name,
 * instead of surfacing later as a click on a selector that matches nothing.
 */
class EnsureModule extends Scenario
{
    public $params = [
        'locale' => 'en',
        // Technical name (blockwishlist, ps_emailsubscription…). Required.
        'module' => null,
    ];

    public function steps($testSuite)
    {
        $module = $this->params['module'] ?? null;
        if (!is_string($module) || $module === '') {
            throw new \InvalidArgumentException('EnsureModule : le paramètre "module" est obligatoire.');
        }

        $testSuite->params['locale'] = $this->params['locale'] ?? 'en';

        $testSuite->importPage('BackOffice\Login');
        $testSuite->importPage('BackOffice\Modules');

        extract($testSuite->pages);

        $testSuite
        ->it('log in on the BackOffice', function () use ($backOfficeLoginPage) {
            $backOfficeLoginPage->goToPage('login');
            $backOfficeLoginPage->login();

            Expect::that($backOfficeLoginPage->isLoggedIn())->equals(true);
        })
        ->it("find the module {$module} in the Module Manager", function () use ($backOfficeModulesPage, $module) {
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule($module);

            Expect::that($backOfficeModulesPage->isListed($module))
                ->equals(true, "module {$module} non présent sur la boutique");
        })
        ->it("make sure {$module} is installed and enabled", function () use ($backOfficeModulesPage, $module) {
            Expect::that($backOfficeModulesPage->install($module))
                ->equals(true, "module {$module} impossible à installer");
            Expect::that($backOfficeModulesPage->enable($module))
                ->equals(true, "module {$module} impossible à activer");
        });
    }
}
```

`src/Tests/Suites/Scenarios/EnsureModule.php` :

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Scenarios;

use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Library\Utils\Env;

class EnsureModule extends TestsSuite
{
    protected $groups = ['modules'];

    public function init()
    {
        $this
        ->describe('Make sure a module is installed and enabled')
        ->scenario(\PrestaFlow\Library\Scenarios\EnsureModule::class, [
            'module' => Env::get('PRESTAFLOW_MODULE', 'blockwishlist'),
        ]);
    }
}
```

Avant d'écrire le wrapper, vérifier la signature de `Env::get` dans `src/Utils/Env.php` (utilisée par `TestsSuite.php:1275` sous la forme `Env::get('PRESTAFLOW_THEME', 'classic')`).

- [ ] **Step 4: Lancer le test unitaire, vérifier le succès**

Run: `vendor/bin/phpunit tests/Unit/Scenarios/EnsureModuleTest.php`
Expected: OK.

- [ ] **Step 5: Exécution réelle (deux fois)**

Run: `PRESTAFLOW_MODULE=blockwishlist php bin/prestaflow run src/Tests/Suites/Scenarios/EnsureModule.php` (deux fois)
Expected: 3 tests au vert à chaque fois. Si `isListed` échoue alors que le module existe, inspecter la carte (`data-tech-name`) dans le DOM réel du Module Manager et corriger le sélecteur `moduleCard` de la tâche 1.

- [ ] **Step 6: Commit (uniquement sur instruction de l'utilisateur)**

```bash
git add src/Scenarios/EnsureModule.php src/Tests/Suites/Scenarios/EnsureModule.php tests/Unit/Scenarios/EnsureModuleTest.php
git commit -m "feat(scenarios): fixture EnsureModule (module installé et actif)"
```

---

### Task 3: Pages de configuration BO (Wishlist, Newsletter)

**Goal:** Deux pages de configuration atteintes par `Modules\Page::openConfiguration()`, avec les lectures dont les suites ont besoin.

**Files:**
- Create: `src/Pages/v9/BackOffice/Modules/Blockwishlist/Page.php`
- Create: `src/Pages/v9/BackOffice/Modules/EmailSubscription/Page.php`
- Test: `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`

**Référence HTML (PS9) :**
- `modules/blockwishlist/views/templates/admin/statistics.html.twig` : bouton `.js-refresh`, onglets `.wishlist-tab[data-tab]` (l'onglet actif `.wishlist-tab.active`), grille PS dont les cellules du nom sont `td.column-name` (`Admin/Common/Grid/Blocks/table.html.twig` : classe `column-{{ column.id }}`).
- Onglet d'en-tête : `admin-dev/themes/new-theme/template/page_header_toolbar.tpl` → `a#subtab-WishlistStatisticsAdminController` (href avec jeton).
- La page Statistiques n'affiche rien hors contexte boutique unique (« You need to choose a specific shop… ») → `setSingleShopContext()` avant.
- `modules/ps_emailsubscription/ps_emailsubscription.php` : formulaire HelperForm (`NW_VERIFICATION_EMAIL`, `NW_CONFIRMATION_EMAIL`, soumission `submitUpdate`) ; liste HelperList `table = merged` (filtre `mergedFilter_email`, bouton `#submitFilterButtonmerged`).

**Acceptance Criteria:**
- [ ] `Blockwishlist\Page` : `openStatisticsTab()`, `refreshStatistics()`, `getStatisticsProducts(): array`
- [ ] `EmailSubscription\Page` : `setVerificationEmail(bool)`, `setConfirmationEmail(bool)`, `save()`, `isSubscribed(string): bool`, `uniqueEmail(): string` (statique)
- [ ] `uniqueEmail()` renvoie une adresse au format `newsletter+<horodatage>-<aléa>@prestaflow.test`, différente d'un appel à l'autre
- [ ] `normalizeNames()` (statique, Blockwishlist) supprime les espaces superflus et les entrées vides

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` → OK

**Steps:**

- [ ] **Step 1: Écrire le test qui échoue**

```php
<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class BackOfficeModuleConfigPagesTest extends TestCase
{
    private function make(string $page): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Modules\\' . $page . '\\Page';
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

    public function testWishlistPageExposesTheStatisticsActions(): void
    {
        $page = $this->make('Blockwishlist');
        foreach (['openStatisticsTab', 'refreshStatistics', 'getStatisticsProducts'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#subtab-WishlistStatisticsAdminController', $page->selectors['statisticsTab']);
        $this->assertSame('.wishlist-tab.active td.column-name', $page->selectors['statisticsProductName']);
    }

    public function testWishlistNamesAreNormalized(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Modules\\Blockwishlist\\Page';

        $this->assertSame(
            ['Hummingbird printed t-shirt', 'Mug The best is yet to come'],
            $class::normalizeNames(["  Hummingbird printed t-shirt\n", '', "Mug  The best is yet to come "])
        );
    }

    public function testNewsletterPageExposesItsActions(): void
    {
        $page = $this->make('EmailSubscription');
        foreach (['setVerificationEmail', 'setConfirmationEmail', 'save', 'isSubscribed'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('input[name="mergedFilter_email"]', $page->selectors['emailFilter']);
    }

    public function testUniqueEmailIsUniqueAndWellFormed(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Modules\\EmailSubscription\\Page';
        $first = $class::uniqueEmail();
        $second = $class::uniqueEmail();

        $this->assertMatchesRegularExpression('/^newsletter\+\d{8}-\d{6}-[a-f0-9]{6}@prestaflow\.test$/', $first);
        $this->assertNotSame($first, $second);
        $this->assertNotFalse(filter_var($first, FILTER_VALIDATE_EMAIL));
    }
}
```

- [ ] **Step 2: Lancer le test, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`
Expected: FAIL (classes inexistantes).

- [ ] **Step 3: Implémenter `Blockwishlist\Page`**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\Blockwishlist;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Back-office screens of the blockwishlist module (Configuration, Statistics).
 *
 * Reached through Modules\Page::openConfiguration('blockwishlist'): the
 * module's getContent() redirects to its Symfony route. The Statistics tab
 * is followed through its header tab link, which carries the token.
 *
 * Statistics are cached by the module; refreshStatistics() clears that cache
 * (the "Refresh" button) before reading. The first tab (data-tab="1", the
 * active one on load) holds the all-time grid.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Wishlist';

    public function defineSelectors()
    {
        return [
            'statisticsTab' => '#subtab-WishlistStatisticsAdminController',
            'refreshButton' => '.wishlist-stats .js-refresh',
            'statisticsGrid' => '.wishlist-stats',
            'statisticsProductName' => '.wishlist-tab.active td.column-name',
        ];
    }

    public function openStatisticsTab(): void
    {
        $this->goToMenu($this->getSelector('statisticsTab'));
        $this->elementIsVisible($this->getSelector('statisticsGrid'), 5000);
    }

    public function refreshStatistics(): void
    {
        $this->click($this->getSelector('refreshButton'));
        $this->waitForPageReload();
        $this->elementIsVisible($this->getSelector('statisticsGrid'), 5000);
    }

    /** @return string[] product names listed in the active statistics grid */
    public function getStatisticsProducts(): array
    {
        $names = $this->getPage()->evaluate(sprintf(
            'Array.from(document.querySelectorAll(%s)).map(function(e){return e.textContent;})',
            json_encode($this->getSelector('statisticsProductName'))
        ))->getReturnValue();

        return self::normalizeNames(is_array($names) ? $names : []);
    }

    /** @param array<mixed> $names */
    public static function normalizeNames(array $names): array
    {
        $clean = array_map(
            static fn ($name) => trim((string) preg_replace('/\s+/', ' ', (string) $name)),
            $names
        );

        return array_values(array_filter($clean, static fn (string $name) => $name !== ''));
    }
}
```

Note : si le bouton « Refresh » recharge la page en AJAX sans navigation, `waitForPageReload()` rend la main après 10 s au plus (voir `CommonPage::waitForPageReload`). Si l'exécution réelle montre que la grille n'est pas rafraîchie, remplacer par `openStatisticsTab()` après le clic.

- [ ] **Step 4: Implémenter `EmailSubscription\Page`**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\EmailSubscription;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Back-office configuration of ps_emailsubscription (newsletter).
 *
 * Reached through Modules\Page::openConfiguration('ps_emailsubscription').
 * Holds the options form (HelperForm, submit "submitUpdate") and the
 * subscribers list (HelperList, table "merged").
 */
class Page extends BasePage
{
    public string $pageTitle = 'Newsletter';

    public function defineSelectors()
    {
        return [
            'verificationEmailOn' => '#NW_VERIFICATION_EMAIL_on',
            'verificationEmailOff' => '#NW_VERIFICATION_EMAIL_off',
            'confirmationEmailOn' => '#NW_CONFIRMATION_EMAIL_on',
            'confirmationEmailOff' => '#NW_CONFIRMATION_EMAIL_off',
            'saveButton' => 'button[name="submitUpdate"]',
            'emailFilter' => 'input[name="mergedFilter_email"]',
            'filterButton' => '#submitFilterButtonmerged',
            'listEmailCell' => 'table.merged tbody td',
        ];
    }

    /** A unique, valid address per call: re-runs never collide. */
    public static function uniqueEmail(): string
    {
        return sprintf('newsletter+%s-%s@prestaflow.test', date('Ymd-His'), bin2hex(random_bytes(3)));
    }

    public function setVerificationEmail(bool $enabled): void
    {
        $this->click($this->getSelector($enabled ? 'verificationEmailOn' : 'verificationEmailOff'));
    }

    public function setConfirmationEmail(bool $enabled): void
    {
        $this->click($this->getSelector($enabled ? 'confirmationEmailOn' : 'confirmationEmailOff'));
    }

    public function save(): void
    {
        $this->clickAndWaitReload($this->getSelector('saveButton'));
    }

    public function isSubscribed(string $email): bool
    {
        $this->setValue($this->getSelector('emailFilter'), $email);
        $this->clickAndWaitReload($this->getSelector('filterButton'));

        $cells = $this->getPage()->evaluate(sprintf(
            'Array.from(document.querySelectorAll(%s)).map(function(e){return e.textContent.trim();})',
            json_encode($this->getSelector('listEmailCell'))
        ))->getReturnValue();

        return is_array($cells) && in_array($email, $cells, true);
    }
}
```

Les identifiants `#NW_VERIFICATION_EMAIL_on/off` suivent la convention des interrupteurs `switch` de HelperForm (`<input id="{name}_on">`). À confirmer sur le DOM réel à la tâche 6 ; corriger ici si besoin.

- [ ] **Step 5: Lancer le test, vérifier le succès**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`
Expected: OK (4 tests).

- [ ] **Step 6: Commit (uniquement sur instruction de l'utilisateur)**

```bash
git add src/Pages/v9/BackOffice/Modules/Blockwishlist src/Pages/v9/BackOffice/Modules/EmailSubscription tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php
git commit -m "feat(bo): pages de configuration Wishlist et Newsletter"
```

---

### Task 4: FO Wishlist et bloc newsletter (Classic + Hummingbird)

**Goal:** Page FO « Mes listes », bloc newsletter sur la page FO commune, et sélecteurs Hummingbird pour le bouton wishlist du listing et le bloc newsletter.

**Files:**
- Create: `src/Pages/v9/FrontOffice/Wishlist/Page.php`
- Modify: `src/Pages/v9/FrontOffice/Page.php`
- Modify: `src/Themes/hummingbird.json` (clés `FrontOffice._common` et `FrontOffice.Listing`)
- Test: `tests/Unit/Pages/FrontOfficeWishlistNewsletterTest.php`

**Référence HTML (PS9) :**
- Lien du compte : `modules/blockwishlist/views/templates/hook/displayCustomerAccount.tpl` → `a#wishlist-link` (même id dans Hummingbird).
- Listes (Vue) : `_dev/front/js/components/List/List.vue` → `.wishlist-list-item-default .wishlist-list-item-link`.
- Produits (Vue) : `_dev/front/js/components/Product/Product.vue` → `.wishlist-products-item`, `.wishlist-product-title`, bouton de suppression `.wishlist-products-item .wishlist-button-add` qui ouvre la modale `views/templates/components/modals/delete.tpl` (`.wishlist-delete`, confirmation `.modal-footer .btn-primary`).
- Newsletter Classic : `themes/classic/modules/ps_emailsubscription/.../ps_emailsubscription.tpl` → `.block_newsletter`, deux boutons `submitNewsletter` (desktop `.hidden-xs-down`, mobile `.hidden-sm-up`), soumission AJAX (`modules/ps_emailsubscription/views/js/ps_emailsubscription.js`) qui insère `p.alert.block_newsletter_alert`.
- Newsletter Hummingbird : `themes/hummingbird/modules/ps_emailsubscription/.../ps_emailsubscription.tpl` → `.email-subscription`, un `button[name="submitNewsletter"]`, pas de classe `block_newsletter` donc **pas d'AJAX** : soumission classique, message `p.alert` après rechargement.

**Acceptance Criteria:**
- [ ] `FrontOffice\Wishlist\Page` : `goTo()`, `openDefaultList()`, `getListProducts(): array`, `clearDefaultList(): void`
- [ ] `FrontOffice\Page` : `subscribeNewsletter(string $email): ?string` et messages `newsletterSubscribed`, `newsletterAlreadyRegistered`
- [ ] `hummingbird.json` redéfinit `newsletterSubmit`, `newsletterAlert` (dans `_common`) et `productAddToWishlist` (dans `Listing`)
- [ ] La page FO résout bien les sélecteurs Hummingbird quand `THEME=hummingbird`

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/FrontOfficeWishlistNewsletterTest.php tests/Unit/Pages/ThemeSelectorsTest.php tests/Unit/Pages/ThemeInheritanceTest.php` → OK

**Steps:**

- [ ] **Step 1: Écrire le test qui échoue**

Avant d'écrire ce test, lire `tests/Unit/Pages/ThemeSelectorsTest.php` pour reprendre exactement sa façon d'instancier une page FO avec `THEME=hummingbird` (globals et `customs`). La fabrique ci-dessous suit `BackOfficeProductsTest` ; adapter la clé de thème si `ThemeSelectorsTest` en utilise une autre.

```php
<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class FrontOfficeWishlistNewsletterTest extends TestCase
{
    private function make(string $page, string $theme = 'classic'): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\FrontOffice\\' . ($page === '' ? '' : $page . '\\') . 'Page';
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

    public function testWishlistPageExposesItsActions(): void
    {
        $page = $this->make('Wishlist');
        foreach (['goTo', 'openDefaultList', 'getListProducts', 'clearDefaultList'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#wishlist-link', $page->selectors['accountWishlistLink']);
    }

    public function testNewsletterBlockOnClassic(): void
    {
        $page = $this->make('');
        $this->assertTrue(method_exists($page, 'subscribeNewsletter'));
        $this->assertSame('.block_newsletter input[name="email"]', $page->selectors['newsletterEmail']);
        $this->assertSame('.block_newsletter .hidden-xs-down[name="submitNewsletter"]', $page->selectors['newsletterSubmit']);
    }

    public function testNewsletterBlockOnHummingbird(): void
    {
        $page = $this->make('', 'hummingbird');
        $this->assertSame('.email-subscription input[name="email"]', $page->selectors['newsletterEmail']);
        $this->assertSame('.email-subscription button[name="submitNewsletter"]', $page->selectors['newsletterSubmit']);
        $this->assertSame('.email-subscription .alert', $page->selectors['newsletterAlert']);
    }

    public function testListingWishlistButtonOnHummingbird(): void
    {
        $page = $this->make('Listing', 'hummingbird');
        $this->assertSame(
            '#js-product-list .products article:nth-child(${index}) .wishlist-button-add',
            $page->selectors['productAddToWishlist']
        );
    }
}
```

- [ ] **Step 2: Lancer le test, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Pages/FrontOfficeWishlistNewsletterTest.php`
Expected: FAIL.

- [ ] **Step 3: Créer `FrontOffice\Wishlist\Page`**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\FrontOffice\Wishlist;

use PrestaFlow\Library\Pages\Common\FrontOffice\Page as BasePage;

/**
 * "My wishlists" (blockwishlist), from the customer account.
 *
 * Both the lists and their products are rendered client-side by Vue, so
 * every read waits for the rendered nodes rather than for the page load.
 * The page is reached through the account link (#wishlist-link) rather than
 * a hand-built module URL, which depends on friendly-URL settings.
 */
class Page extends BasePage
{
    public string $pageTitle = 'My wishlists';

    public function defineSelectors()
    {
        return [
            'accountWishlistLink' => '#wishlist-link',
            'defaultListLink' => '.wishlist-list-item-default .wishlist-list-item-link',
            'productItem' => '.wishlist-products-item',
            'productTitle' => '.wishlist-products-item .wishlist-product-title',
            'productRemoveButton' => '.wishlist-products-item .wishlist-button-add',
            'deleteConfirmButton' => '.wishlist-delete .modal.show .modal-footer .btn-primary',
        ];
    }

    public function goTo(): void
    {
        $this->goToPage('my-account');
        $this->navigateTo($this->getSelector('accountWishlistLink'));
        $this->waitForPageReload();
    }

    public function openDefaultList(): void
    {
        $this->elementIsVisible($this->getSelector('defaultListLink'), 10000);
        $this->navigateTo($this->getSelector('defaultListLink'));
        $this->waitForPageReload();
        // Vue renders the products, or the "No products found" message, after load.
        $this->waitForJsCondition(
            '!!document.querySelector(".wishlist-products-container .wishlist-products-item, .wishlist-products-container .wishlist-list-empty, .wishlist-products-container p")',
            10000
        );
    }

    /** @return string[] */
    public function getListProducts(): array
    {
        $names = $this->getPage()->evaluate(sprintf(
            'Array.from(document.querySelectorAll(%s)).map(function(e){return e.textContent.trim();})',
            json_encode($this->getSelector('productTitle'))
        ))->getReturnValue();

        return is_array($names) ? array_values(array_filter($names)) : [];
    }

    /** Remove every product of the open list, one confirmation at a time. */
    public function clearDefaultList(): void
    {
        $remove = json_encode($this->getSelector('productRemoveButton'));

        for ($guard = 0; $guard < 50; ++$guard) {
            $count = (int) $this->getPage()->evaluate('document.querySelectorAll(' . $remove . ').length')->getReturnValue();
            if ($count === 0) {
                return;
            }

            $this->click($this->getSelector('productRemoveButton'));
            $this->elementIsVisible($this->getSelector('deleteConfirmButton'), 5000);
            $this->click($this->getSelector('deleteConfirmButton'));
            $this->waitForJsCondition('document.querySelectorAll(' . $remove . ').length < ' . $count, 10000);
        }
    }
}
```

Vérifier que `goToPage('my-account')` résout bien l'URL du compte (catalogue `src/Urls/*.json` + `FrontOfficePage::getPageURL`). Sinon, passer par le lien de compte de l'en-tête (`accountLink` du thème, déjà déclaré dans `hummingbird.json` `_common`), comme le fait `FrontOffice\Account`.

- [ ] **Step 4: Ajouter le bloc newsletter à `FrontOffice\Page`**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\FrontOffice;

use PrestaFlow\Library\Pages\Common\FrontOffice\Page as BasePage;

class Page extends BasePage
{
    public function defineSelectors()
    {
        return [
            // Classic renders two submit buttons (desktop / mobile); the
            // desktop one is the visible one at the default viewport.
            'newsletterEmail' => '.block_newsletter input[name="email"]',
            'newsletterSubmit' => '.block_newsletter .hidden-xs-down[name="submitNewsletter"]',
            'newsletterAlert' => '.block_newsletter .alert',
        ];
    }

    public function defineMessages()
    {
        return [
            'newsletterSubscribed' => $this->translate('You have successfully subscribed to this newsletter.'),
            'newsletterAlreadyRegistered' => $this->translate('This email address is already registered.'),
        ];
    }

    /**
     * Subscribe from the footer block and return the message shown, or null.
     *
     * Classic submits over AJAX and prepends the alert in place; Hummingbird's
     * block lacks the class the module's script binds to, so it posts the
     * form and the alert comes back with the reloaded page. Waiting for the
     * alert covers both.
     */
    public function subscribeNewsletter(string $email): ?string
    {
        $this->setValue($this->getSelector('newsletterEmail'), $email);
        $this->click($this->getSelector('newsletterSubmit'));

        if ($this->getTheme() === 'hummingbird') {
            $this->waitForPageReload();
        }

        if (!$this->elementIsVisible($this->getSelector('newsletterAlert'), 10000)) {
            return null;
        }

        return trim((string) $this->getTextContent($this->getSelector('newsletterAlert')));
    }
}
```

Vérifier, avant d'écrire, que `Common\FrontOffice\Page` / `FrontOfficePage` ne définissent pas déjà `defineSelectors()` / `defineMessages()` avec du contenu à conserver (sinon fusionner avec `array_merge(parent::defineSelectors(), [...])`). Vérifier aussi comment les traductions FO sont chargées (`translate()`) et si les chaînes du module (domaine `Modules.Emailsubscription.Shop`) sont disponibles ; en `en`, la chaîne source est renvoyée.

- [ ] **Step 5: Sélecteurs Hummingbird**

Dans `src/Themes/hummingbird.json`, ajouter dans `FrontOffice._common` :

```json
"newsletterEmail": ".email-subscription input[name=\"email\"]",
"newsletterSubmit": ".email-subscription button[name=\"submitNewsletter\"]",
"newsletterAlert": ".email-subscription .alert"
```

et dans `FrontOffice.Listing` :

```json
"productAddToWishlist": "#js-product-list .products article:nth-child(${index}) .wishlist-button-add"
```

Vérifier dans `CommonPage::getThemeSelectors()` / `themePageChains()` que `_common` s'applique bien à la page `FrontOffice\Page` elle-même (pas seulement aux sous-pages) ; sinon, ajouter une clé dédiée à cette page selon la convention constatée.

- [ ] **Step 6: Lancer les tests, vérifier le succès**

Run: `vendor/bin/phpunit tests/Unit/Pages/FrontOfficeWishlistNewsletterTest.php tests/Unit/Pages/ThemeSelectorsTest.php tests/Unit/Pages/ThemeInheritanceTest.php`
Expected: OK. `ThemeInheritanceTest` vérifie la cohérence de `hummingbird.json` : s'il échoue, corriger la clé fautive.

- [ ] **Step 7: Commit (uniquement sur instruction de l'utilisateur)**

```bash
git add src/Pages/v9/FrontOffice/Wishlist src/Pages/v9/FrontOffice/Page.php src/Themes/hummingbird.json tests/Unit/Pages/FrontOfficeWishlistNewsletterTest.php
git commit -m "feat(fo): page Mes listes, bloc newsletter, sélecteurs Hummingbird"
```

---

### Task 5: Suite `WishlistTest`

**Goal:** Réécrire la suite Wishlist : fixture, parcours BO visible, ajout de 3 produits côté client, vérification « Mes listes » puis Statistiques BO.

**Files:**
- Modify: `src/Tests/Suites/Modules/WishlistTest.php`
- Test: `tests/Unit/Suites/ModuleSuitesTest.php`

**Acceptance Criteria:**
- [ ] Groupes `modules`, `demo`, `wishlist`
- [ ] Plus aucun `todo()` ni `skip()`, plus de `var_dump`
- [ ] Utilise les scénarios `EnsureModule` et `EnsureTestAccount`
- [ ] Au vert sur la boutique en Classic, deux exécutions de suite

**Verify:** `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → OK ; `php bin/prestaflow run src/Tests/Suites/Modules/WishlistTest.php` (×2) → au vert.

**Steps:**

- [ ] **Step 1: Écrire le test structurel qui échoue**

```php
<?php

namespace PrestaFlow\Tests\Unit\Suites;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModuleSuitesTest extends TestCase
{
    public static function suites(): array
    {
        return [
            'wishlist' => ['WishlistTest', 'wishlist', 'blockwishlist'],
            'newsletter' => ['NewsletterTest', 'newsletter', 'ps_emailsubscription'],
        ];
    }

    #[DataProvider('suites')]
    public function testSuiteIsGroupedForDemos(string $class, string $group, string $module): void
    {
        $fqcn = 'PrestaFlow\\Library\\Tests\\Suites\\Modules\\' . $class;
        $this->assertTrue(is_subclass_of($fqcn, 'PrestaFlow\\Library\\Tests\\TestsSuite'));

        $groups = (new \ReflectionClass($fqcn))->getDefaultProperties()['groups'] ?? [];
        foreach (['modules', 'demo', $group] as $expected) {
            $this->assertContains($expected, $groups);
        }
    }

    #[DataProvider('suites')]
    public function testSuiteEnsuresItsModuleAndLeavesNothingPending(string $class, string $group, string $module): void
    {
        $source = file_get_contents(__DIR__ . '/../../../src/Tests/Suites/Modules/' . $class . '.php');

        $this->assertStringContainsString('EnsureModule::class', $source);
        $this->assertStringContainsString("'" . $module . "'", $source);
        $this->assertStringNotContainsString('->todo(', $source);
        $this->assertStringNotContainsString('->skip(', $source);
        $this->assertStringNotContainsString('var_dump', $source);
    }
}
```

- [ ] **Step 2: Lancer le test, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php --filter wishlist`
Expected: FAIL (groupes absents, `todo` présents).

- [ ] **Step 3: Réécrire la suite**

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Scenarios\EnsureTestAccount;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Wishlist (blockwishlist): what a customer adds shows up for the merchant.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the merchant opens its configuration from the Module Manager;
 * 3. the test customer empties their default list, then adds three products
 *    from the catalogue;
 * 4. "My wishlists" lists exactly those products;
 * 5. after a refresh, the merchant's Statistics tab lists them too.
 *
 * Re-runnable: the list is emptied first, so a second run starts from the
 * same state as the first.
 */
class WishlistTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'wishlist'];

    private const PRODUCTS = 3;

    public function init()
    {
        $this
        ->describe('Wishlist module: what customers add, the merchant sees')
        ->scenario(EnsureModule::class, ['module' => 'blockwishlist'])
        ->scenario(EnsureTestAccount::class);

        $this->importPage('BackOffice\Login');
        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\Blockwishlist');
        $this->importPage('FrontOffice\Home');
        $this->importPage('FrontOffice\Login');
        $this->importPage('FrontOffice\Listing');
        $this->importPage('FrontOffice\Wishlist');

        extract($this->pages);

        $this
        ->it('open the module configuration from the Module Manager', function () use ($backOfficeLoginPage, $backOfficeModulesPage) {
            $backOfficeLoginPage->goToPage('login');
            $backOfficeLoginPage->login();

            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('blockwishlist');

            Expect::that($backOfficeModulesPage->openConfiguration('blockwishlist'))->equals(true);
        })
        ->it('sign in as the test customer', function () use ($frontOfficeLoginPage) {
            $frontOfficeLoginPage->goToPage('login');
            $frontOfficeLoginPage->login();

            Expect::that($frontOfficeLoginPage->isLoggedIn())->equals(true);
        })
        ->it('start from an empty wishlist', function () use ($frontOfficeWishlistPage) {
            $frontOfficeWishlistPage->goTo();
            $frontOfficeWishlistPage->openDefaultList();
            $frontOfficeWishlistPage->clearDefaultList();

            Expect::that(count($frontOfficeWishlistPage->getListProducts()))->equals(0);
        })
        ->it('go to all products', function () use ($frontOfficeHomePage, $frontOfficeListingPage) {
            $frontOfficeHomePage->goToPage('home');
            $frontOfficeHomePage->goToAllProducts();

            Expect::that($frontOfficeListingPage->getListingTitle())->isNotEmpty();
        });

        for ($i = 1; $i <= self::PRODUCTS; $i++) {
            $this->it("add product #{$i} to the wishlist", function () use ($frontOfficeListingPage, $i) {
                $message = $frontOfficeListingPage->addToWishList($i);

                Expect::that($message)->equals($frontOfficeListingPage->message('addedToWishlist'));
                Expect::that($frontOfficeListingPage->isAddedToWishlist($i))->equals(true);
            });
        }

        $this
        ->it('find the products in "My wishlists"', function () use ($frontOfficeWishlistPage) {
            $frontOfficeWishlistPage->goTo();
            $frontOfficeWishlistPage->openDefaultList();

            $products = $frontOfficeWishlistPage->getListProducts();
            $this->store('wishlistProducts', $products);

            Expect::that(count($products))->equals(self::PRODUCTS);
        })
        ->it('sign out', function () use ($frontOfficeLoginPage) {
            $frontOfficeLoginPage->logout();

            Expect::that($frontOfficeLoginPage->isLoggedIn())->equals(false);
        })
        ->it('see the products in the merchant statistics', function () use ($backOfficeModulesPage, $backOfficeModulesBlockwishlistPage) {
            $backOfficeModulesBlockwishlistPage->setSingleShopContext(1);
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('blockwishlist');
            $backOfficeModulesPage->openConfiguration('blockwishlist');

            $backOfficeModulesBlockwishlistPage->openStatisticsTab();
            $backOfficeModulesBlockwishlistPage->refreshStatistics();

            $statistics = $backOfficeModulesBlockwishlistPage->getStatisticsProducts();
            foreach ($this->retrieve('wishlistProducts', []) as $product) {
                Expect::that(implode(' | ', $statistics))->contains($product);
            }
        });
    }
}
```

Avant d'exécuter, vérifier :
- que `Expect` expose `isNotEmpty()` (la liste des méthodes de `src/Expects/Expect.php` en compte 31 ; sinon utiliser `Expect::that($title !== '')->equals(true)`) ;
- que `FrontOffice\Login::isLoggedIn()` existe (`src/Pages/v9/FrontOffice/Login/Page.php:57`) ;
- que `$this->store()` / `$this->retrieve()` sont bien appelables depuis une closure `it()` (`TestsSuite.php:300-310`) ;
- l'ordre d'exécution scénarios puis `it()` de la suite (`TestsSuite::scenario()` ajoute les `it()` du scénario à la suite dans l'ordre d'appel).

- [ ] **Step 4: Lancer le test structurel**

Run: `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php --filter wishlist`
Expected: OK.

- [ ] **Step 5: Exécution réelle en Classic (deux fois)**

Run: `php bin/prestaflow run src/Tests/Suites/Modules/WishlistTest.php` puis une seconde fois.
Expected: tout au vert les deux fois. En cas d'échec, diagnostiquer avec les captures et le DOM réel, corriger le sélecteur ou l'attente dans la page concernée (tâches 1, 3 ou 4), relancer.

- [ ] **Step 6: Commit (uniquement sur instruction de l'utilisateur)**

```bash
git add src/Tests/Suites/Modules/WishlistTest.php tests/Unit/Suites/ModuleSuitesTest.php
git commit -m "feat(suites): suite Wishlist complète (FO → statistiques BO)"
```

---

### Task 6: Suite `NewsletterTest`

**Goal:** Inscription en FO avec un email unique, vérification dans la liste BO, puis refus d'une seconde inscription.

**Files:**
- Create: `src/Tests/Suites/Modules/NewsletterTest.php`
- Test: `tests/Unit/Suites/ModuleSuitesTest.php` (cas `newsletter`, déjà écrit en tâche 5)

**Acceptance Criteria:**
- [ ] Groupes `modules`, `demo`, `newsletter`
- [ ] L'email de vérification est désactivé par la suite elle-même (inscription immédiate)
- [ ] Au vert en Classic, deux exécutions de suite

**Verify:** `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → OK ; `php bin/prestaflow run src/Tests/Suites/Modules/NewsletterTest.php` (×2) → au vert.

**Steps:**

- [ ] **Step 1: Lancer le test structurel, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php --filter newsletter`
Expected: FAIL (classe inexistante).

- [ ] **Step 2: Écrire la suite**

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\BackOffice\Modules\EmailSubscription\Page as EmailSubscriptionPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Newsletter (ps_emailsubscription): a visitor subscribes, the merchant sees it.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the merchant turns the verification e-mail off, so a subscription is
 *    immediate instead of waiting for a click in a mailbox;
 * 3. a visitor subscribes from the footer with an address unique to this run;
 * 4. the address is in the merchant's subscribers list;
 * 5. subscribing the same address again is refused.
 */
class NewsletterTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'newsletter'];

    public function init()
    {
        $email = EmailSubscriptionPage::uniqueEmail();

        $this
        ->describe('Newsletter module: subscribe from the footer, see it in the back office')
        ->scenario(EnsureModule::class, ['module' => 'ps_emailsubscription']);

        $this->importPage('BackOffice\Login');
        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\EmailSubscription');
        $this->importPage('FrontOffice');

        extract($this->pages);

        $this
        ->it('turn the verification e-mail off', function () use ($backOfficeLoginPage, $backOfficeModulesPage, $backOfficeModulesEmailSubscriptionPage) {
            $backOfficeLoginPage->goToPage('login');
            $backOfficeLoginPage->login();

            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_emailsubscription');
            Expect::that($backOfficeModulesPage->openConfiguration('ps_emailsubscription'))->equals(true);

            $backOfficeModulesEmailSubscriptionPage->setVerificationEmail(false);
            $backOfficeModulesEmailSubscriptionPage->save();

            Expect::that()->elementIsVisible('.alert-success', 5000);
        })
        ->it('subscribe from the footer', function () use ($frontOfficePage, $email) {
            $frontOfficePage->goToPage('home');

            Expect::that($frontOfficePage->subscribeNewsletter($email))
                ->equals($frontOfficePage->message('newsletterSubscribed'));
        })
        ->it('find the address in the subscribers list', function () use ($backOfficeModulesPage, $backOfficeModulesEmailSubscriptionPage, $email) {
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_emailsubscription');
            $backOfficeModulesPage->openConfiguration('ps_emailsubscription');

            Expect::that($backOfficeModulesEmailSubscriptionPage->isSubscribed($email))->equals(true);
        })
        ->it('refuse the same address twice', function () use ($frontOfficePage, $email) {
            $frontOfficePage->goToPage('home');

            Expect::that($frontOfficePage->subscribeNewsletter($email))
                ->equals($frontOfficePage->message('newsletterAlreadyRegistered'));
        });
    }
}
```

Avant d'exécuter, vérifier que `Expect::that()->elementIsVisible()` s'utilise bien sans valeur (c'est le cas dans l'ancienne `WishlistTest`) et que l'alerte de succès HelperForm est bien `.alert-success` sur la page du module ; sinon, comparer avec le DOM réel.

- [ ] **Step 3: Lancer le test structurel**

Run: `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php`
Expected: OK (4 tests).

- [ ] **Step 4: Exécution réelle en Classic (deux fois)**

Run: `php bin/prestaflow run src/Tests/Suites/Modules/NewsletterTest.php` puis une seconde fois.
Expected: tout au vert les deux fois (l'email change à chaque exécution). Corriger les sélecteurs de la tâche 3 (`#NW_VERIFICATION_EMAIL_off`, filtre de liste) d'après le DOM réel si besoin.

- [ ] **Step 5: Commit (uniquement sur instruction de l'utilisateur)**

```bash
git add src/Tests/Suites/Modules/NewsletterTest.php
git commit -m "feat(suites): suite Newsletter (inscription FO → liste BO)"
```

---

### Task 7: Vérification finale (Classic + Hummingbird)

**Goal:** Prouver que tout le lot passe : tests unitaires complets, puis les deux suites dans les deux thèmes, deux fois chacune.

**Files:** aucun nouveau fichier ; corrections éventuelles dans les fichiers des tâches 1 à 6.

**Acceptance Criteria:**
- [ ] `vendor/bin/phpunit --testsuite Unit` au vert
- [ ] `WishlistTest` et `NewsletterTest` au vert en Classic, deux fois de suite
- [ ] Les mêmes au vert en Hummingbird, deux fois de suite
- [ ] La boutique est remise en Classic à la fin

**Verify:** voir les étapes ; rapporter le résultat de chaque exécution (pas seulement « ça passe »).

**Steps:**

- [ ] **Step 1: Tests unitaires complets**

Run: `vendor/bin/phpunit --testsuite Unit`
Expected: OK, aucun test existant cassé.

- [ ] **Step 2: Classic**

Run: `php bin/prestaflow run src/Tests/Suites/Modules/WishlistTest.php`, puis `php bin/prestaflow run src/Tests/Suites/Modules/NewsletterTest.php` ; répéter les deux.
Expected: tout au vert.

- [ ] **Step 3: Passer la boutique en Hummingbird**

Run: `PRESTAFLOW_THEME=hummingbird php bin/prestaflow run src/Tests/Suites/Scenarios/SwitchTheme.php`
Expected: au vert.

- [ ] **Step 4: Hummingbird**

Run: `PRESTAFLOW_THEME=hummingbird php bin/prestaflow run src/Tests/Suites/Modules/WishlistTest.php`, puis `PRESTAFLOW_THEME=hummingbird php bin/prestaflow run src/Tests/Suites/Modules/NewsletterTest.php` ; répéter les deux.
Expected: tout au vert. Les écarts propres à Hummingbird se corrigent dans `src/Themes/hummingbird.json`, jamais en codant le thème en dur dans une suite.

- [ ] **Step 5: Remettre la boutique en Classic**

Run: `PRESTAFLOW_THEME=classic php bin/prestaflow run src/Tests/Suites/Scenarios/SwitchTheme.php`
Expected: au vert.

- [ ] **Step 6: Commit des éventuelles corrections (uniquement sur instruction de l'utilisateur)**

```bash
git add -A src tests
git commit -m "fix(modules): ajustements Hummingbird après exécution réelle"
```
