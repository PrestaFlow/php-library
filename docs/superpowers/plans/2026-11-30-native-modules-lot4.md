# Modules natifs — Lot 4 (contenu de la home) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers-extended-cc:subagent-driven-development (recommended) or superpowers-extended-cc:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Trois suites démo / exemple / non-régression sur PS9, chacune remettant la home dans son état initial :
- `CustomTextTest` : un marqueur ajouté au bloc de `ps_customtext` en BO s'affiche sur la home, puis disparaît ;
- `FeaturedProductsTest` : le nombre de produits de `ps_featuredproducts` réglé en BO est celui affiché sur la home ;
- `ImageSliderTest` : une diapositive de `ps_imageslider` désactivée en BO disparaît du carrousel, puis revient.

**Architecture :**
- Trois pages BO nouvelles, une par module, atteintes par `Modules\Page::openConfiguration()`.
- La page FO `Home` est enrichie de trois lectures : texte, produits mis en avant, diapositives.
- Les sélecteurs FO sont communs à Classic et à Hummingbird 0.2.0 : aucune entrée de thème n'est prévue d'avance.

**Tech Stack :**
- PHP 8.2+, chrome-php ;
- PHPUnit 11 (`vendor/bin/phpunit`) ;
- boutique PS9 locale `https://9.0.0-rc.1.test/` (en français : `PRESTAFLOW_LOCALE=fr`) ;
- sources PS dans `/Users/jonathan/Documents/PrestaShop/9.0.0-rc.1`.

**Spec :** `docs/superpowers/specs/2026-11-30-native-modules-lot4-design.md`

**Règles du dépôt :**
- Travail dans le worktree `.claude/worktrees/native-modules-lot4-8ea589`, branche `claude/native-modules-lot4-8ea589` (issue de `dev` après le lot 2). Toutes les commandes se lancent depuis ce dossier.
- **Aucun commit sans instruction explicite de l'utilisateur.** Les étapes « Commit » préparent seulement le `git add` et le message.
- **Boutique partagée avec le lot 3** (avis, contact) :
  - ne jamais toucher aux avis produits ni à la configuration du contact ;
  - passage en Hummingbird seulement après `mkdir /Users/jonathan/Documents/GitHub/PrestaFlow/.shop-theme.lock` ; si le dossier existe, attendre et réessayer, sans jamais forcer ;
  - `rmdir` du verrou seulement après le retour en Classic ;
  - en Classic, pas de suite réelle tant que le verrou existe.
- Fichiers partagés avec le lot 3 (`ModuleSuitesTest`, `BackOfficeModuleConfigPagesTest`, `fr.json`, `hummingbird.json`) : ajouts minimaux, en fin de liste.
- Lancer une suite réelle :
  ```bash
  PRESTAFLOW_LOCALE=fr php bin/prestaflow run <chemin>
  ```

## DOM relevé (gabarits PS 9.0.0-rc.1)

**`ps_customtext` 4.2.1** (HelperForm)
- Un `textarea` par langue, `name="text_<id_lang>"`, `id="text_<id_lang>"`, édité dans TinyMCE.
- Bouton `button[name="saveps_customtext"]`.
- Message `.alert-success`.
- FO, les deux thèmes : `#custom-text`.

**`ps_featuredproducts` 2.1.5** (HelperForm)
- Champ `input[name="HOME_FEATURED_NBR"]`.
- Bouton `button[name="submitHomeFeatured"]`.
- Message `.alert-success`.
- FO, les deux thèmes : `section.featured-products`, une miniature `article` par produit.

**`ps_imageslider` 3.2.1**
- Liste `#slides`, une ligne `.list-group-item[data-id="N"]` (id `slides_N`) par diapositive.
- Le `h4` de la ligne porte `#N - titre`, suivi d'un éventuel badge « Diapositive partagée ».
- Bouton d'état `a[href*="changeStatus"]`, avec jeton : `btn-success` si actif, `btn-danger` sinon. Un clic bascule l'état et redirige vers la configuration.
- FO : Classic `#carousel`, Hummingbird `#home-slider`. Les deux rendent un `.carousel-item` par diapositive active, avec le titre dans `.caption h2`.

---

## File Structure

| Fichier | Rôle |
|---|---|
| `src/Pages/v9/BackOffice/Modules/CustomText/Page.php` (nouveau) | Textes par langue, marqueurs, enregistrement |
| `src/Pages/v9/BackOffice/Modules/FeaturedProducts/Page.php` (nouveau) | Nombre de produits mis en avant |
| `src/Pages/v9/BackOffice/Modules/ImageSlider/Page.php` (nouveau) | Liste des diapositives, bascule d'état |
| `src/Pages/v9/FrontOffice/Home/Page.php` (modifié) | Lectures du texte, des produits mis en avant, des diapositives |
| `src/Tests/Suites/Modules/CustomTextTest.php` (nouveau) | Suite texte personnalisé |
| `src/Tests/Suites/Modules/FeaturedProductsTest.php` (nouveau) | Suite produits mis en avant |
| `src/Tests/Suites/Modules/ImageSliderTest.php` (nouveau) | Suite carrousel |
| `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` (modifié) | + les trois pages BO |
| `tests/Unit/Pages/FrontOfficeHomeContentTest.php` (nouveau) | Tests unitaires de la page Home |
| `tests/Unit/Suites/ModuleSuitesTest.php` (modifié) | + les trois suites |

---

### Task 1: Page BO de `ps_customtext`

**Goal:** Lire et écrire le texte de chaque langue, gérer le marqueur de démo, enregistrer.

**Files:**
- Create: `src/Pages/v9/BackOffice/Modules/CustomText/Page.php`
- Modify: `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` (ajouts en fin de classe)

**Acceptance Criteria:**
- [ ] `newMarker()` renvoie `PrestaFlow-demo-` suivi de 8 caractères `[a-f0-9]`, différent à chaque appel
- [ ] `withMarker()` ajoute un seul `<p>marqueur</p>` en fin de texte, même si un ancien marqueur était présent
- [ ] `stripMarkers()` retire tous les paragraphes marqueurs et laisse le reste intact
- [ ] Les sélecteurs `textField`, `saveButton` et `successAlert` sont déclarés ; `getTexts`, `setTexts` et `save` existent

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` → OK

**Steps:**

- [ ] **Step 1: Ajouter les tests qui échouent**, à la fin de la classe :

```php
    public function testCustomTextPageExposesItsActions(): void
    {
        $page = $this->make('CustomText');
        foreach (['getTexts', 'setTexts', 'save'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('textarea[name^="text_"]', $page->selectors['textField']);
        $this->assertSame('button[name="saveps_customtext"]', $page->selectors['saveButton']);
        $this->assertSame('bool', (string) (new \ReflectionMethod($page, 'save'))->getReturnType());
    }

    public function testCustomTextMarkersAreAddedOnceAndStripped(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Modules\\CustomText\\Page';

        $marker = $class::newMarker();
        $this->assertMatchesRegularExpression('/^PrestaFlow-demo-[a-f0-9]{8}$/', $marker);
        $this->assertNotSame($marker, $class::newMarker());

        $original = '<h2>Bloc</h2><p>Texte du marchand.</p>';
        $marked = $class::withMarker($original, $marker);
        $this->assertSame($original . '<p>' . $marker . '</p>', $marked);
        $this->assertSame($original, $class::stripMarkers($marked));

        $leftover = $original . "\n<p>PrestaFlow-demo-0a1b2c3d</p>";
        $this->assertSame($original . '<p>' . $marker . '</p>', $class::withMarker($leftover, $marker));
        $this->assertSame('<p>Rien à retirer</p>', $class::stripMarkers('<p>Rien à retirer</p>'));
    }
```

- [ ] **Step 2: Lancer les tests, vérifier l'échec**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`
Expected: FAIL (classe `CustomText\Page` introuvable).

- [ ] **Step 3: Implémenter la page**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\CustomText;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * ps_customtext configuration, reached through
 * Modules\Page::openConfiguration('ps_customtext').
 *
 * One rich-text field per language (text_<id_lang>), edited in TinyMCE: the
 * page reads and writes through the editor's API so what is saved is what the
 * merchant would have typed. Saving clears the module's cache, so the home
 * page shows the new text on the next load.
 *
 * A demo run appends a marker paragraph "PrestaFlow-demo-xxxxxxxx" and removes
 * it afterwards; stripMarkers() also removes one left by an interrupted run.
 */
class Page extends BasePage
{
    public const MARKER_PREFIX = 'PrestaFlow-demo-';

    public string $pageTitle = 'Custom text block';

    public function defineSelectors()
    {
        return [
            'textField' => 'textarea[name^="text_"]',
            'saveButton' => 'button[name="saveps_customtext"]',
            'successAlert' => '.alert-success',
        ];
    }

    public static function newMarker(): string
    {
        return self::MARKER_PREFIX . bin2hex(random_bytes(4));
    }

    public static function stripMarkers(string $html): string
    {
        return (string) preg_replace('#\s*<p>\s*' . preg_quote(self::MARKER_PREFIX, '#') . '[a-z0-9]+\s*</p>#i', '', $html);
    }

    public static function withMarker(string $html, string $marker): string
    {
        return self::stripMarkers($html) . '<p>' . $marker . '</p>';
    }

    /** @return array<string, string> html per language id */
    public function getTexts(): array
    {
        $this->waitForEditors();
        $texts = $this->getPage()->evaluate(sprintf(
            '(function(){var out={};document.querySelectorAll(%s).forEach(function(t){'
            . 'var ed=window.tinymce?tinymce.get(t.id):null;'
            . 'out[t.name.substring(5)]=ed?ed.getContent():t.value;});return out;})()',
            json_encode($this->getSelector('textField'))
        ))->getReturnValue();

        return is_array($texts) ? array_map('strval', $texts) : [];
    }

    /** @param array<string|int, string> $texts html per language id */
    public function setTexts(array $texts): void
    {
        $this->waitForEditors();
        $this->getPage()->evaluate(sprintf(
            '(function(texts){Object.keys(texts).forEach(function(id){'
            . 'var t=document.querySelector(\'textarea[name="text_\'+id+\'"]\');if(!t)return;'
            . 'var ed=window.tinymce?tinymce.get(t.id):null;'
            . 'if(ed){ed.setContent(texts[id]);ed.save();}t.value=texts[id];});})(%s)',
            json_encode((object) $texts)
        ));
    }

    public function save(): bool
    {
        $this->clickAndWaitReload($this->getSelector('saveButton'));

        return $this->elementIsVisible($this->getSelector('successAlert'), 5000);
    }

    /**
     * TinyMCE replaces the textareas after the page load. Without it (editor
     * disabled), the textareas are read and written as they are.
     */
    private function waitForEditors(): void
    {
        $this->waitForJsCondition(sprintf(
            'Array.prototype.every.call(document.querySelectorAll(%s),function(t){'
            . 'var ed=window.tinymce?tinymce.get(t.id):null;return ed&&ed.initialized;})',
            json_encode($this->getSelector('textField'))
        ), 10000);
    }
}
```

- [ ] **Step 4: Lancer les tests, vérifier qu'ils passent**

Run: `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`
Expected: OK.

- [ ] **Step 5: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Pages/v9/BackOffice/Modules/CustomText/Page.php tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php
git commit -m "feat(modules): page BO de configuration de ps_customtext (PS9)"
```

---

### Task 2: Page BO de `ps_featuredproducts`

**Goal:** Lire et régler `HOME_FEATURED_NBR`, enregistrer.

**Files:**
- Create: `src/Pages/v9/BackOffice/Modules/FeaturedProducts/Page.php`
- Modify: `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`

**Acceptance Criteria:**
- [ ] Les sélecteurs `countInput` (`input[name="HOME_FEATURED_NBR"]`) et `saveButton` (`button[name="submitHomeFeatured"]`) sont déclarés
- [ ] `getProductCount(): int`, `setProductCount(int): void` et `save(): bool` existent

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` → OK

**Steps:**

- [ ] **Step 1: Ajouter le test qui échoue**

```php
    public function testFeaturedProductsPageExposesTheProductCount(): void
    {
        $page = $this->make('FeaturedProducts');
        foreach (['getProductCount', 'setProductCount', 'save'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('input[name="HOME_FEATURED_NBR"]', $page->selectors['countInput']);
        $this->assertSame('button[name="submitHomeFeatured"]', $page->selectors['saveButton']);
        $this->assertSame('int', (string) (new \ReflectionMethod($page, 'getProductCount'))->getReturnType());
    }
```

- [ ] **Step 2: Lancer, vérifier l'échec** — `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` → FAIL (classe introuvable).

- [ ] **Step 3: Implémenter la page**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\FeaturedProducts;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * ps_featuredproducts configuration, reached through
 * Modules\Page::openConfiguration('ps_featuredproducts').
 *
 * Only the number of products (HOME_FEATURED_NBR) is driven here: the
 * category and the random order are left as the merchant set them. The home
 * page shows min(number, products of the category); saving clears the block's
 * cache.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Featured products';

    public function defineSelectors()
    {
        return [
            'countInput' => 'input[name="HOME_FEATURED_NBR"]',
            'saveButton' => 'button[name="submitHomeFeatured"]',
            'successAlert' => '.alert-success',
        ];
    }

    public function getProductCount(): int
    {
        $value = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.value:"";})()',
            json_encode($this->getSelector('countInput'))
        ))->getReturnValue();

        return (int) $value;
    }

    public function setProductCount(int $count): void
    {
        $this->setValue($this->getSelector('countInput'), (string) $count);
    }

    public function save(): bool
    {
        $this->clickAndWaitReload($this->getSelector('saveButton'));

        return $this->elementIsVisible($this->getSelector('successAlert'), 5000);
    }
}
```

- [ ] **Step 4: Lancer, vérifier que ça passe** — même commande → OK.

- [ ] **Step 5: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Pages/v9/BackOffice/Modules/FeaturedProducts/Page.php tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php
git commit -m "feat(modules): page BO de configuration de ps_featuredproducts (PS9)"
```

---

### Task 3: Page BO de `ps_imageslider`

**Goal:** Lister les diapositives avec leur état et basculer l'état d'une diapositive par son lien à jeton.

**Files:**
- Create: `src/Pages/v9/BackOffice/Modules/ImageSlider/Page.php`
- Modify: `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php`

**Acceptance Criteria:**
- [ ] `parseSlideHeading("#3 - Sample 3\nDiapositive partagée")` → `[3, 'Sample 3']` ; un titre sans `#N -` → `null`
- [ ] `pickActiveSlide()` renvoie la première diapositive active, ou `null`
- [ ] `getSlides()` et `setSlideActive(int, bool): bool` existent ; le sélecteur `statusLink` est paramétré par `${id}`

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` → OK

**Steps:**

- [ ] **Step 1: Ajouter les tests qui échouent**

```php
    public function testImageSliderPageExposesTheSlides(): void
    {
        $page = $this->make('ImageSlider');
        foreach (['getSlides', 'setSlideActive'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#slides .list-group-item[data-id]', $page->selectors['slideRow']);
        $this->assertSame('#slides_7 a[href*="changeStatus"]', $page->getSelector('statusLink', ['id' => 7]));
    }

    public function testSlideHeadingsAndActiveSlidePick(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Modules\\ImageSlider\\Page';

        $this->assertSame([3, 'Sample 3'], $class::parseSlideHeading("  #3 - Sample 3\n  Diapositive partagée "));
        $this->assertSame([12, ''], $class::parseSlideHeading('#12 - '));
        $this->assertNull($class::parseSlideHeading('Sample 3'));

        $slides = [
            ['id' => 1, 'title' => 'A', 'active' => false],
            ['id' => 2, 'title' => 'B', 'active' => true],
            ['id' => 3, 'title' => 'C', 'active' => true],
        ];
        $this->assertSame($slides[1], $class::pickActiveSlide($slides));
        $this->assertNull($class::pickActiveSlide([$slides[0]]));
        $this->assertNull($class::pickActiveSlide([]));
    }
```

- [ ] **Step 2: Lancer, vérifier l'échec** — `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` → FAIL.

- [ ] **Step 3: Implémenter la page**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\ImageSlider;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * ps_imageslider configuration, reached through
 * Modules\Page::openConfiguration('ps_imageslider').
 *
 * Every slide is a row of #slides with a status button (green when active,
 * red when not) whose link toggles the state. That link carries the admin
 * token, so it is followed as read, never rebuilt. The state is judged on the
 * list re-rendered after the redirect, not on the click.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Image slider';

    public function defineSelectors()
    {
        return [
            'slideList' => '#slides',
            'slideRow' => '#slides .list-group-item[data-id]',
            'statusLink' => '#slides_${id} a[href*="changeStatus"]',
        ];
    }

    /** "#3 - Sample 3" (badges on the next lines) => [3, 'Sample 3']; null otherwise. */
    public static function parseSlideHeading(string $heading): ?array
    {
        $firstLine = trim(strtok(trim($heading), "\n") ?: '');
        if (!preg_match('/^#(\d+)\s*-\s*(.*)$/u', $firstLine, $m)) {
            return null;
        }

        return [(int) $m[1], trim($m[2])];
    }

    /** @param list<array{id:int,title:string,active:bool}> $slides */
    public static function pickActiveSlide(array $slides): ?array
    {
        foreach ($slides as $slide) {
            if ($slide['active']) {
                return $slide;
            }
        }

        return null;
    }

    /** @return list<array{id:int,title:string,active:bool}> */
    public function getSlides(): array
    {
        $this->elementIsVisible($this->getSelector('slideList'), 5000);
        $rows = $this->getPage()->evaluate(sprintf(
            '(function(){return Array.prototype.map.call(document.querySelectorAll(%s),function(r){'
            . 'var h=r.querySelector("h4");var s=r.querySelector(\'a[href*="changeStatus"]\');'
            . 'return {heading:h?h.innerText:"",active:!!(s&&s.classList.contains("btn-success"))};});})()',
            json_encode($this->getSelector('slideRow'))
        ))->getReturnValue();

        $slides = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $parsed = self::parseSlideHeading((string) ($row['heading'] ?? ''));
            if ($parsed !== null) {
                $slides[] = ['id' => $parsed[0], 'title' => $parsed[1], 'active' => (bool) ($row['active'] ?? false)];
            }
        }

        return $slides;
    }

    public function setSlideActive(int $id, bool $active): bool
    {
        if ($this->isSlideActive($id) === $active) {
            return true;
        }

        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.href:null;})()',
            json_encode($this->getSelector('statusLink', ['id' => $id]))
        ))->getReturnValue();
        if (!is_string($href) || $href === '') {
            return false;
        }

        $this->getPage()->navigate($href)->waitForNavigation(\HeadlessChromium\Page::DOM_CONTENT_LOADED, $this->navigationTimeout);
        $this->waitForPageLoaded();

        return $this->isSlideActive($id) === $active;
    }

    private function isSlideActive(int $id): ?bool
    {
        foreach ($this->getSlides() as $slide) {
            if ($slide['id'] === $id) {
                return $slide['active'];
            }
        }

        return null;
    }
}
```

- [ ] **Step 4: Lancer, vérifier que ça passe** — même commande → OK.

- [ ] **Step 5: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Pages/v9/BackOffice/Modules/ImageSlider/Page.php tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php
git commit -m "feat(modules): page BO de configuration de ps_imageslider (PS9)"
```

---

### Task 4: Lectures du contenu de la home (FO `Home`)

**Goal:** La page FO `Home` lit le bloc de texte, compte les produits mis en avant et liste les titres des diapositives.

**Files:**
- Modify: `src/Pages/v9/FrontOffice/Home/Page.php`
- Create: `tests/Unit/Pages/FrontOfficeHomeContentTest.php`

**Acceptance Criteria:**
- [ ] Sélecteurs `customText` (`#custom-text`), `featuredProduct` (`section.featured-products article`), `slide` (`.carousel-item`), `slideTitle` (`.caption h2`) déclarés en Classic et en Hummingbird (aucune surcharge de thème)
- [ ] `pickTargetCount(5)` → 4, `pickTargetCount(2)` → 1, `pickTargetCount(1)` et `pickTargetCount(0)` → `null`
- [ ] `getCustomText(): ?string`, `countFeaturedProducts(): int`, `getSlideTitles(): array` existent ; le sélecteur `allProductsLink` existant est inchangé

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/FrontOfficeHomeContentTest.php tests/Unit/Pages/ThemeInheritanceTest.php` → OK

**Steps:**

- [ ] **Step 1: Écrire le test qui échoue**

```php
<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FrontOfficeHomeContentTest extends TestCase
{
    private const PAGE = 'PrestaFlow\\Library\\Pages\\v9\\FrontOffice\\Home\\Page';

    private function make(string $theme): object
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

    public static function themes(): array
    {
        return ['classic' => ['classic'], 'hummingbird' => ['hummingbird']];
    }

    #[DataProvider('themes')]
    public function testHomeContentSelectorsAreShared(string $theme): void
    {
        $page = $this->make($theme);
        $this->assertSame('#custom-text', $page->selectors['customText']);
        $this->assertSame('section.featured-products article', $page->selectors['featuredProduct']);
        $this->assertSame('.carousel-item', $page->selectors['slide']);
        $this->assertSame('.caption h2', $page->selectors['slideTitle']);
        foreach (['getCustomText', 'countFeaturedProducts', 'getSlideTitles'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
    }

    public function testTargetCountIsOneLessThanShown(): void
    {
        $class = self::PAGE;
        $this->assertSame(4, $class::pickTargetCount(5));
        $this->assertSame(1, $class::pickTargetCount(2));
        $this->assertNull($class::pickTargetCount(1));
        $this->assertNull($class::pickTargetCount(0));
    }
}
```

- [ ] **Step 2: Lancer, vérifier l'échec** — `vendor/bin/phpunit tests/Unit/Pages/FrontOfficeHomeContentTest.php` → FAIL (clé `customText` absente).

- [ ] **Step 3: Enrichir la page** : ajouter les quatre sélecteurs à `defineSelectors()`, à la suite de `allProductsLink` :

```php
            'customText' => '#custom-text',
            'featuredProduct' => 'section.featured-products article',
            'slide' => '.carousel-item',
            'slideTitle' => '.caption h2',
```

puis les méthodes, à la fin de la classe :

```php
    /** Text of the ps_customtext block, null when the home has none. */
    public function getCustomText(): ?string
    {
        $text = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.textContent:null;})()',
            json_encode($this->getSelector('customText'))
        ))->getReturnValue();

        return is_string($text) ? trim((string) preg_replace('/\s+/u', ' ', $text)) : null;
    }

    /** Product miniatures of the ps_featuredproducts block (0 without the block). */
    public function countFeaturedProducts(): int
    {
        return (int) $this->getPage()->evaluate(sprintf(
            'document.querySelectorAll(%s).length',
            json_encode($this->getSelector('featuredProduct'))
        ))->getReturnValue();
    }

    /**
     * Title of every slide of the home slider, in order ('' for a slide
     * without title). textContent, not the visible text: the carousel hides
     * every slide but the current one.
     *
     * @return list<string>
     */
    public function getSlideTitles(): array
    {
        $titles = $this->getPage()->evaluate(sprintf(
            '(function(){return Array.prototype.map.call(document.querySelectorAll(%s),function(s){'
            . 'var t=s.querySelector(%s);return t?t.textContent.trim():"";});})()',
            json_encode($this->getSelector('slide')),
            json_encode($this->getSelector('slideTitle'))
        ))->getReturnValue();

        return is_array($titles) ? array_values(array_map('strval', $titles)) : [];
    }

    /** One product fewer than shown, so the change is visible; null below 2. */
    public static function pickTargetCount(int $shown): ?int
    {
        return $shown >= 2 ? $shown - 1 : null;
    }
```

- [ ] **Step 4: Lancer, vérifier que ça passe**

Run: `vendor/bin/phpunit tests/Unit/Pages/FrontOfficeHomeContentTest.php tests/Unit/Pages/ThemeInheritanceTest.php`
Expected: OK.

- [ ] **Step 5: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Pages/v9/FrontOffice/Home/Page.php tests/Unit/Pages/FrontOfficeHomeContentTest.php
git commit -m "feat(home): lectures du texte, des produits mis en avant et du carrousel (PS9)"
```

---

### Task 5: Les trois suites

**Goal:** `CustomTextTest`, `FeaturedProductsTest` et `ImageSliderTest`, chacune avec une dernière étape qui remet la configuration d'origine.

**Files:**
- Create: `src/Tests/Suites/Modules/CustomTextTest.php`
- Create: `src/Tests/Suites/Modules/FeaturedProductsTest.php`
- Create: `src/Tests/Suites/Modules/ImageSliderTest.php`
- Modify: `tests/Unit/Suites/ModuleSuitesTest.php` (trois lignes ajoutées en fin de `suites()`)

**Acceptance Criteria:**
- [ ] Chaque suite a les groupes `modules`, `demo`, `<module>` et passe `EnsureModule` sur son module
- [ ] Aucun `SkipTestException` après une modification BO : les vérifications de présence ont lieu avant le premier changement
- [ ] La dernière étape `it()` remet la configuration et le vérifie en FO

**Verify:** `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → OK (7 suites)

**Steps:**

- [ ] **Step 1: Ajouter les cas qui échouent** à `suites()` :

```php
            'customtext' => ['CustomTextTest', 'customtext', 'ps_customtext'],
            'featuredproducts' => ['FeaturedProductsTest', 'featuredproducts', 'ps_featuredproducts'],
            'imageslider' => ['ImageSliderTest', 'imageslider', 'ps_imageslider'],
```

Run: `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → FAIL (classes absentes).

- [ ] **Step 2: `CustomTextTest`**

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\BackOffice\Modules\CustomText\Page as CustomTextPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Custom text block (ps_customtext): what the merchant writes in the back
 * office is what the home page shows.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the home page shows the custom text block;
 * 3. a unique marker paragraph is appended to the text of every language;
 * 4. the home page shows the marker;
 * 5. the original text is put back, and the marker is gone from the home.
 *
 * A marker left by an interrupted run is removed before the original text is
 * remembered, so the restore never keeps one.
 */
class CustomTextTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'customtext'];

    public function init()
    {
        $locale = $this->getLocale();

        $this
        ->describe('Custom text module: the text written in the back office shows on the home page')
        ->scenario(EnsureModule::class, ['module' => 'ps_customtext', 'locale' => $locale]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\CustomText');
        $this->importPage('FrontOffice\Home');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_customtext');

            Expect::that($backOfficeModulesPage->openConfiguration('ps_customtext'))->equals(true);
        };

        $this
        ->it('the home page shows the custom text block', function () use ($frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            if ($frontOfficeHomePage->getCustomText() === null) {
                $this->skipWithReason('The home page has no custom text block (#custom-text): is ps_customtext hooked on displayHome?', skipRemaining: true);
            }
        })
        ->it('append a unique marker to the text', function () use ($openConfiguration, $backOfficeModulesCustomTextPage) {
            $openConfiguration();
            $original = array_map([CustomTextPage::class, 'stripMarkers'], $backOfficeModulesCustomTextPage->getTexts());
            Expect::that(count($original))->isGreaterThan(0);
            $this->store('originalTexts', $original);

            $marker = CustomTextPage::newMarker();
            $this->store('marker', $marker);
            $backOfficeModulesCustomTextPage->setTexts(array_map(
                fn (string $html) => CustomTextPage::withMarker($html, $marker),
                $original
            ));
            Expect::that($backOfficeModulesCustomTextPage->save())->equals(true);
        })
        ->it('the home page shows the marker', function () use ($frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            Expect::that((string) $frontOfficeHomePage->getCustomText())->contains($this->retrieve('marker'));
        })
        ->it('put the original text back', function () use ($openConfiguration, $backOfficeModulesCustomTextPage, $frontOfficeHomePage) {
            $openConfiguration();
            $backOfficeModulesCustomTextPage->setTexts($this->retrieve('originalTexts', []));
            Expect::that($backOfficeModulesCustomTextPage->save())->equals(true);

            $frontOfficeHomePage->goToPage('home');
            Expect::that((string) $frontOfficeHomePage->getCustomText())->notContains(CustomTextPage::MARKER_PREFIX);
        });
    }
}
```

- [ ] **Step 3: `FeaturedProductsTest`**

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\FrontOffice\Home\Page as HomePage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Featured products (ps_featuredproducts): the number of products set in the
 * back office is the number the home page shows.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the home page shows at least two featured products; the setting and the
 *    shown count are remembered;
 * 3. the setting is lowered to one product fewer than shown: the home shows
 *    exactly that many;
 * 4. the setting is put back: the home shows the remembered count again.
 *
 * Only the number is changed, never the category or the random order. A run
 * interrupted between steps 3 and 4 leaves the lower number in place: the
 * suite cannot tell it from a merchant's choice.
 */
class FeaturedProductsTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'featuredproducts'];

    public function init()
    {
        $locale = $this->getLocale();

        $this
        ->describe('Featured products module: the number set in the back office is the number shown on the home page')
        ->scenario(EnsureModule::class, ['module' => 'ps_featuredproducts', 'locale' => $locale]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\FeaturedProducts');
        $this->importPage('FrontOffice\Home');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_featuredproducts');

            Expect::that($backOfficeModulesPage->openConfiguration('ps_featuredproducts'))->equals(true);
        };

        $this
        ->it('the home page shows several featured products', function () use ($openConfiguration, $backOfficeModulesFeaturedProductsPage, $frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            $shown = $frontOfficeHomePage->countFeaturedProducts();
            $target = HomePage::pickTargetCount($shown);
            if ($target === null) {
                $this->skipWithReason(sprintf('The home page shows %d featured product(s): at least 2 are needed to see the number change.', $shown), skipRemaining: true);
            }
            $this->store('shown', $shown);
            $this->store('target', $target);

            $openConfiguration();
            $this->store('initialCount', $backOfficeModulesFeaturedProductsPage->getProductCount());
            Expect::that($this->retrieve('initialCount'))->isGreaterThanOrEqualTo($shown);
        })
        ->it('show one product fewer', function () use ($backOfficeModulesFeaturedProductsPage) {
            $backOfficeModulesFeaturedProductsPage->setProductCount($this->retrieve('target'));
            Expect::that($backOfficeModulesFeaturedProductsPage->save())->equals(true);
            Expect::that($backOfficeModulesFeaturedProductsPage->getProductCount())->equals($this->retrieve('target'));
        })
        ->it('the home page shows exactly that many products', function () use ($frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            Expect::that($frontOfficeHomePage->countFeaturedProducts())->equals($this->retrieve('target'));
        })
        ->it('put the number back as it was', function () use ($openConfiguration, $backOfficeModulesFeaturedProductsPage, $frontOfficeHomePage) {
            $openConfiguration();
            $backOfficeModulesFeaturedProductsPage->setProductCount($this->retrieve('initialCount'));
            Expect::that($backOfficeModulesFeaturedProductsPage->save())->equals(true);

            $frontOfficeHomePage->goToPage('home');
            Expect::that($frontOfficeHomePage->countFeaturedProducts())->equals($this->retrieve('shown'));
        });
    }
}
```

- [ ] **Step 4: `ImageSliderTest`**

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\BackOffice\Modules\ImageSlider\Page as ImageSliderPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Image slider (ps_imageslider): a slide disabled in the back office leaves
 * the home carousel, and comes back once enabled again.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the first active slide of the list is picked; the home slide count is
 *    remembered;
 * 3. the slide is disabled: the home carousel has one slide fewer, without
 *    its title;
 * 4. the slide is enabled again: the carousel is back to its count.
 *
 * Nothing is created or deleted. A run interrupted between steps 3 and 4
 * leaves the slide disabled: the suite cannot tell it from a merchant's
 * choice.
 */
class ImageSliderTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'imageslider'];

    public function init()
    {
        $locale = $this->getLocale();

        $this
        ->describe('Image slider module: a slide disabled in the back office leaves the home carousel')
        ->scenario(EnsureModule::class, ['module' => 'ps_imageslider', 'locale' => $locale]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\ImageSlider');
        $this->importPage('FrontOffice\Home');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_imageslider');

            Expect::that($backOfficeModulesPage->openConfiguration('ps_imageslider'))->equals(true);
        };

        $this
        ->it('pick an active slide shown on the home page', function () use ($openConfiguration, $backOfficeModulesImageSliderPage, $frontOfficeHomePage) {
            $openConfiguration();
            $slide = ImageSliderPage::pickActiveSlide($backOfficeModulesImageSliderPage->getSlides());
            if ($slide === null) {
                $this->skipWithReason('The image slider has no active slide to disable.', skipRemaining: true);
            }
            $this->store('slide', $slide);

            $frontOfficeHomePage->goToPage('home');
            $titles = $frontOfficeHomePage->getSlideTitles();
            $this->store('slideCount', count($titles));
            Expect::that(count($titles))->isGreaterThan(0);
            if ($slide['title'] !== '') {
                Expect::that(in_array($slide['title'], $titles, true))->equals(true);
            }
        })
        ->it('disable the slide', function () use ($openConfiguration, $backOfficeModulesImageSliderPage) {
            $openConfiguration();
            Expect::that($backOfficeModulesImageSliderPage->setSlideActive($this->retrieve('slide')['id'], false))->equals(true);
        })
        ->it('the home carousel has one slide fewer', function () use ($frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            $titles = $frontOfficeHomePage->getSlideTitles();
            Expect::that(count($titles))->equals($this->retrieve('slideCount') - 1);

            $title = $this->retrieve('slide')['title'];
            if ($title !== '') {
                Expect::that(in_array($title, $titles, true))->equals(false);
            }
        })
        ->it('enable the slide again', function () use ($openConfiguration, $backOfficeModulesImageSliderPage, $frontOfficeHomePage) {
            $openConfiguration();
            Expect::that($backOfficeModulesImageSliderPage->setSlideActive($this->retrieve('slide')['id'], true))->equals(true);

            $frontOfficeHomePage->goToPage('home');
            Expect::that(count($frontOfficeHomePage->getSlideTitles()))->equals($this->retrieve('slideCount'));
        });
    }
}
```

- [ ] **Step 5: Lancer, vérifier que ça passe** — `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → OK.

- [ ] **Step 6: Premier run réel en Classic** (seulement si le verrou `.shop-theme.lock` n'existe pas), suite par suite :

```bash
PRESTAFLOW_LOCALE=fr php bin/prestaflow run src/Tests/Suites/Modules/CustomTextTest.php
```

puis `FeaturedProductsTest.php` et `ImageSliderTest.php`. Un écart de DOM se corrige d'après la page observée et se note dans le rapport de tâche.

- [ ] **Step 7: Commit** (seulement sur instruction de l'utilisateur)

```bash
git add src/Tests/Suites/Modules/CustomTextTest.php src/Tests/Suites/Modules/FeaturedProductsTest.php src/Tests/Suites/Modules/ImageSliderTest.php tests/Unit/Suites/ModuleSuitesTest.php
git commit -m "feat(modules): suites démo Texte personnalisé, Produits mis en avant et Carrousel (PS9)"
```

---

### Task 6: Validation réelle Classic + Hummingbird, remise en état

**Goal:** Deux runs verts par thème, boutique rendue en Classic avec sa home d'origine.

**Files:** aucun nouveau ; corrections éventuelles dans les fichiers ci-dessus, ou en fin de `src/Themes/hummingbird/9.0.json`.

**Acceptance Criteria:**
- [ ] Les trois suites passent deux fois de suite en Classic
- [ ] Les trois suites passent deux fois de suite en Hummingbird, sous le verrou
- [ ] La boutique est en Classic, le verrou est libéré, la home montre le texte, le nombre de produits et les diapositives d'origine
- [ ] `vendor/bin/phpunit` est entièrement vert

**Verify:** `vendor/bin/phpunit` → OK ; `git status --short` ne montre que les fichiers de ce plan

**Steps:**

- [ ] **Step 1: Classic, deux fois** (verrou absent) :

```bash
for i in 1 2; do for s in CustomTextTest FeaturedProductsTest ImageSliderTest; do PRESTAFLOW_LOCALE=fr php bin/prestaflow run src/Tests/Suites/Modules/$s.php; done; done
```

- [ ] **Step 2: Prendre le verrou** — `mkdir /Users/jonathan/Documents/GitHub/PrestaFlow/.shop-theme.lock` ; s'il existe déjà, attendre et réessayer.

- [ ] **Step 3: Passer en Hummingbird** — `PRESTAFLOW_LOCALE=fr PRESTAFLOW_THEME=hummingbird php bin/prestaflow run src/Tests/Suites/Scenarios/SwitchTheme.php`

- [ ] **Step 4: Hummingbird, deux fois**

```bash
for i in 1 2; do for s in CustomTextTest FeaturedProductsTest ImageSliderTest; do PRESTAFLOW_LOCALE=fr PRESTAFLOW_THEME=hummingbird php bin/prestaflow run src/Tests/Suites/Modules/$s.php; done; done
```

Un écart propre à Hummingbird se corrige en fin de `src/Themes/hummingbird/9.0.json` (clé `FrontOffice.Home`), jamais en codant le thème dans une suite ; relancer ensuite `vendor/bin/phpunit tests/Unit/Pages/ThemeInheritanceTest.php tests/Unit/Pages/HummingbirdVersionsTest.php`.

- [ ] **Step 5: Revenir en Classic, puis libérer le verrou**

```bash
PRESTAFLOW_LOCALE=fr PRESTAFLOW_THEME=classic php bin/prestaflow run src/Tests/Suites/Scenarios/SwitchTheme.php
rmdir /Users/jonathan/Documents/GitHub/PrestaFlow/.shop-theme.lock
```

- [ ] **Step 6: Contrôler la home** : texte sans marqueur, nombre de produits et diapositives identiques à ceux relevés avant le premier run.

- [ ] **Step 7: Suite unitaire complète** — `vendor/bin/phpunit` → OK.
