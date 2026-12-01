# Modules natifs — Lot 3 (Avis produits, Contact) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers-extended-cc:subagent-driven-development (recommended) or superpowers-extended-cc:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deux suites démo / exemple / non-régression sur PS9 :
- `ProductCommentsTest` : un avis client modéré n'apparaît en FO qu'après sa validation en BO ;
- `ContactFormTest` : un contact créé en BO devient un sujet du formulaire FO, et le message envoyé avec ce sujet arrive dans le Service client.

**Architecture :**
- Pages BO nouvelles : configuration de `productcomments`, Paramètres de la boutique > Contact > Contacts (grille Symfony).
- Pages enrichies : `BackOffice\CustomerService` (fil : ouverture, lecture, suppression), `FrontOffice\Product` (bloc avis), `FrontOffice\Contact` (sujets).
- Deux aides pures sur `BackOfficePage` pour suivre un lien de suppression `confirm_link(…)` des listes héritées (HelperList) sans passer par le `confirm()` JS.
- Le DOM des avis est commun à Classic et Hummingbird quand on vise les champs par leur `name` (Hummingbird n'a pas d'`id` sur les champs) : aucune entrée de thème prévue d'avance.

**Tech Stack :** PHP 8.2+, chrome-php ; PHPUnit 11 (`vendor/bin/phpunit`) ; boutique PS9 locale `https://9.0.0-rc.1.test/` (FO en français : `PRESTAFLOW_LOCALE=fr`, BO en anglais) ; sources PS dans `/Users/jonathan/Documents/PrestaShop/9.0.0-rc.1`.

**Spec :** `docs/superpowers/specs/2026-11-30-native-modules-lot3-design.md`

**Règles du dépôt :**
- Worktree `.claude/worktrees/native-modules-lot3-7ab22d`, branche `claude/native-modules-lot3-7ab22d` (issue de `dev`). PR vers `dev`, fusion par merge commit.
- **Aucun commit sans instruction explicite de l'utilisateur.**
- Boutique partagée avec le lot 4 : verrou `/Users/jonathan/Documents/GitHub/PrestaFlow/.shop-theme.lock` (`mkdir` avant de passer en Hummingbird, `rmdir` après le retour en Classic) ; pas de suite réelle en Classic tant que le verrou existe ; ne jamais toucher aux modules de la home.
- Ajouts à `src/Translations/fr.json` : en fin de fichier seulement.
- Lancer une suite réelle : `PRESTAFLOW_LOCALE=fr php bin/prestaflow run <chemin>` (`PRESTAFLOW_THEME=hummingbird` pour Hummingbird).

## DOM relevé (PS 9.0.0-rc.1, sonde du 2026-11-30)

**Configuration `productcomments`** (`Modules\Page::openConfiguration('productcomments')` → `/admin-dev/improve/modules/manage/action/configure/productcomments`)
- Modération : radios `#PRODUCT_COMMENTS_MODERATE_on` / `_off` ; enregistrement `button[name="submitModerate"]` ; succès `.alert-success`.
- Listes : `#table-waiting-approval-productcomments-list`, `#table-approved-productcomments-list` (lignes `tbody tr`, vide = `td.list-empty`).
- Approuver : `a[href*="approveComment="]` (href absolu, jeton compris).
- Supprimer : `a.delete` avec `onclick="confirm_link('', 'Delete selected item?…', 'Yes', 'No', 'index.php?controller=AdminModules&amp;configure=productcomments&amp;…&amp;deleteproductcomments&amp;token=…', '#')"`.

**FO fiche produit, avis** (mêmes `id` de modales dans les deux thèmes, mêmes `name` de champs)
- Ouverture : `.post-product-comment` (gestionnaire jQuery délégué sur `body`).
- Formulaire `#post-product-comment-form` : `[name="comment_title"]`, `[name="comment_content"]`, `[name="customer_name"]` (invités seulement), étoiles `.grade-stars .star-full > div` (un clic met `ratingChosen` à vrai, obligatoire), envoi `button[type="submit"]`.
- Confirmation `#product-comment-posted-modal` / `#product-comment-posted-modal-message` (texte rendu côté serveur selon la modération) ; erreur `#product-comment-post-error` / `#product-comment-post-error-message`.
- Liste : `.product-comment-list-item` (hors `#empty-product-comment`), chargée en AJAX ; le titre est dans le texte de l'élément (`p.h4` en Classic, `.comment-title` en Hummingbird).
- Texte FR de la confirmation modérée : « Votre commentaire a bien été enregistré. Il sera publié dès qu'un modérateur l'aura approuvé. »

**Contacts** (`goToSubMenu('#subtab-ShopParameters', '#subtab-AdminParentStores')` → `/admin-dev/configure/shop/contacts/`)
- Grille `#contact_grid_table` ; lignes `tbody tr`, titre `td.column-name` ; filtre `#contact_name`, `.grid-search-button`, remise à zéro `.js-reset-search` ; suppression `a.grid-delete-row-link` puis `.modal.show .btn-confirm-submit`.
- Ajout `#page-header-desc-configuration-add` → `/contacts/new` ; titres `input[name^="contact[title]"]` (une par langue) ; « Enregistrer les messages » `#contact_is_messages_saving_enabled_1` ; e-mail facultatif ; `#save-button`. Pas d'association de boutique (mono-boutique).

**Service client** (`AdminCustomerThreads`)
- Ligne : `td.column-email`, `td.column-contact` ; vue `a[href*="viewcustomer_thread"]` ; suppression `a.delete` + `confirm_link(… 'index.php?controller=AdminCustomerThreads&amp;id_customer_thread=N&amp;deletecustomer_thread&amp;token=…' …)`.
- Vue du fil : `.message-item-text`.

---

## File Structure

| Fichier | Rôle |
|---|---|
| `src/Pages/BackOfficePage.php` (modifié) | `confirmLinkUrl()`, `resolveAdminUrl()` : liens de suppression des listes héritées |
| `src/Pages/v9/BackOffice/Modules/ProductComments/Page.php` (nouveau) | Modération, liste en attente, approbation, suppression d'un avis |
| `src/Pages/v9/FrontOffice/Product/Page.php` (modifié) | Bloc avis : envoi, confirmation, erreur, liste |
| `src/Translations/fr.json` (modifié, fin de fichier) | Confirmation d'avis modéré |
| `src/Pages/v9/BackOffice/Contacts/Page.php` (nouveau) | Contacts : présence, création, suppression |
| `src/Pages/v9/BackOffice/CustomerService/Page.php` (modifié) | Fil : contact, ouverture, lecture, suppression |
| `src/Pages/v9/FrontOffice/Contact/Page.php` (modifié) | Sujets du formulaire |
| `src/Tests/Suites/Modules/ProductCommentsTest.php` (nouveau) | Suite Avis produits |
| `src/Tests/Suites/Modules/ContactFormTest.php` (nouveau) | Suite Contact |
| `tests/Unit/Pages/BackOfficeLegacyListLinksTest.php` (nouveau) | Tests des aides `confirm_link` |
| `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` (modifié) | + page ProductComments |
| `tests/Unit/Pages/ReviewsAndContactPagesTest.php` (nouveau) | FO Product (avis), FO Contact (sujets), BO Contacts, BO CustomerService |
| `tests/Unit/Suites/ModuleSuitesTest.php` (modifié) | + les deux suites |
| `src/Tests/Suites/Probe/Lot3Probe.php` (temporaire, **à supprimer**) | Sonde DOM, hors livraison |

---

### Task 1: Aides `confirm_link` sur `BackOfficePage`

**Goal:** lire l'URL d'un lien de suppression `confirm_link(…)` et la rendre absolue, sans cliquer (le `confirm()` bloquerait).

**Files:**
- Modify: `src/Pages/BackOfficePage.php`
- Test: `tests/Unit/Pages/BackOfficeLegacyListLinksTest.php`

**Acceptance Criteria:**
- [ ] `confirmLinkUrl()` renvoie l'URL `index.php?…` décodée (`&amp;` → `&`), `null` sans `confirm_link`
- [ ] `resolveAdminUrl()` préfixe une URL relative par l'URL du BO, laisse une URL absolue intacte

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/BackOfficeLegacyListLinksTest.php` → OK

**Steps:**

- [ ] **Step 1: test**

```php
<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Pages\BackOfficePage;

final class BackOfficeLegacyListLinksTest extends TestCase
{
    public function testConfirmLinkUrlIsReadFromTheOnclick(): void
    {
        $onclick = "confirm_link('', 'Delete selected item?\\n\\nName: Quality', 'Yes', 'No', "
            . "'index.php?controller=AdminCustomerThreads&amp;id_customer_thread=1&amp;deletecustomer_thread&amp;token=ab.c-d_e', '#')";

        $this->assertSame(
            'index.php?controller=AdminCustomerThreads&id_customer_thread=1&deletecustomer_thread&token=ab.c-d_e',
            BackOfficePage::confirmLinkUrl($onclick)
        );
        $this->assertNull(BackOfficePage::confirmLinkUrl('return false;'));
        $this->assertNull(BackOfficePage::confirmLinkUrl(''));
    }

    public function testAdminUrlsAreMadeAbsolute(): void
    {
        $this->assertSame(
            'https://shop.test/admin-dev/index.php?controller=AdminModules',
            BackOfficePage::resolveAdminUrl('https://shop.test/admin-dev', 'index.php?controller=AdminModules')
        );
        $this->assertSame(
            'https://shop.test/admin-dev/index.php?a=1',
            BackOfficePage::resolveAdminUrl('https://shop.test/admin-dev/', '/admin-dev/index.php?a=1')
        );
        $this->assertSame(
            'https://other.test/x',
            BackOfficePage::resolveAdminUrl('https://shop.test/admin-dev/', 'https://other.test/x')
        );
    }
}
```

- [ ] **Step 2: échec attendu** — `vendor/bin/phpunit tests/Unit/Pages/BackOfficeLegacyListLinksTest.php` → FAIL (méthodes absentes)

- [ ] **Step 3: implémentation** (dans `BackOfficePage`, avant `goToSubMenu`)

```php
    /**
     * The URL a legacy list (HelperList) delete link goes to. Those links run
     * confirm_link('', message, yes, no, url, '#') on click: a JS confirm()
     * that a headless run cannot answer. Read the url argument instead (it
     * carries the token) and navigate to it. Null when $onclick is not one.
     */
    public static function confirmLinkUrl(string $onclick): ?string
    {
        if (!str_contains($onclick, 'confirm_link(')
            || !preg_match("/'((?:index\\.php)?\\?[^']+|[^']*index\\.php\\?[^']+)'/", $onclick, $m)) {
            return null;
        }

        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
    }

    /** $url made absolute against the back office URL $boUrl (…/admin-dev/). */
    public static function resolveAdminUrl(string $boUrl, string $url): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        $parts = parse_url($boUrl);
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '')
            . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($url, '/')) {
            return $origin . $url;
        }

        return rtrim($boUrl, '/') . '/' . $url;
    }
```

- [ ] **Step 4: vert** — même commande → OK

---

### Task 2: Page BO de configuration de `productcomments`

**Goal:** `BackOffice\Modules\ProductComments\Page` lit et règle la modération, trouve un avis par son titre, l'approuve et le supprime.

**Files:**
- Create: `src/Pages/v9/BackOffice/Modules/ProductComments/Page.php`
- Test: `tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` (ajout)

**Acceptance Criteria:**
- [ ] `uniqueReviewTitle()` : `PrestaFlow review AAAAMMJJ-HHMMSS-xxxxxx`, différent à chaque appel, ≤ 64 caractères
- [ ] Méthodes `isModerated`, `setModerated`, `save`, `hasPendingReview`, `isApprovedReview`, `approveReview`, `deleteReview`
- [ ] Sélecteurs : `#PRODUCT_COMMENTS_MODERATE_on`, `button[name="submitModerate"]`, `#table-waiting-approval-productcomments-list tbody tr`

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/BackOfficeModuleConfigPagesTest.php` → OK

**Steps:**

- [ ] **Step 1: tests** (ajout à `BackOfficeModuleConfigPagesTest`)

```php
    public function testProductCommentsPageExposesTheModerationActions(): void
    {
        $page = $this->make('ProductComments');
        foreach (['isModerated', 'setModerated', 'save', 'hasPendingReview', 'isApprovedReview', 'approveReview', 'deleteReview'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#PRODUCT_COMMENTS_MODERATE_on', $page->selectors['moderateOn']);
        $this->assertSame('#PRODUCT_COMMENTS_MODERATE_off', $page->selectors['moderateOff']);
        $this->assertSame('button[name="submitModerate"]', $page->selectors['saveSettingsButton']);
        $this->assertSame('#table-waiting-approval-productcomments-list tbody tr', $page->selectors['pendingRows']);
        $this->assertSame('#table-approved-productcomments-list tbody tr', $page->selectors['approvedRows']);
    }

    public function testReviewTitleIsUniqueAndFitsTheColumn(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Modules\\ProductComments\\Page';
        $first = $class::uniqueReviewTitle();

        $this->assertMatchesRegularExpression('/^PrestaFlow review \d{8}-\d{6}-[a-f0-9]{6}$/', $first);
        $this->assertNotSame($first, $class::uniqueReviewTitle());
        $this->assertLessThanOrEqual(64, strlen($first));
    }
```

- [ ] **Step 2: échec attendu** → FAIL (classe absente)

- [ ] **Step 3: implémentation**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\ProductComments;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * productcomments configuration, reached through
 * Modules\Page::openConfiguration('productcomments').
 *
 * With moderation on (PRODUCT_COMMENTS_MODERATE, the module's default), a
 * customer's review waits in "Reviews waiting for approval" until the
 * merchant approves it; only then is it listed on the product page.
 *
 * Reviews are found by their title in the row's text. Approve links carry
 * their token; delete links are confirm_link(…) calls, followed by their URL
 * instead of a click that would open a JS confirm().
 */
class Page extends BasePage
{
    public string $pageTitle = 'Product Comments';

    public function defineSelectors()
    {
        return [
            'moderateOn' => '#PRODUCT_COMMENTS_MODERATE_on',
            'moderateOff' => '#PRODUCT_COMMENTS_MODERATE_off',
            'saveSettingsButton' => 'button[name="submitModerate"]',
            'successAlert' => '.alert-success',
            'pendingRows' => '#table-waiting-approval-productcomments-list tbody tr',
            'approvedRows' => '#table-approved-productcomments-list tbody tr',
        ];
    }

    /** A review title unique to the run (the module allows 64 characters). */
    public static function uniqueReviewTitle(): string
    {
        return sprintf('PrestaFlow review %s-%s', date('Ymd-His'), bin2hex(random_bytes(3)));
    }

    public function isModerated(): bool
    {
        return $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.checked:false;})()',
            json_encode($this->getSelector('moderateOn'))
        ))->getReturnValue() === true;
    }

    public function setModerated(bool $on): void
    {
        $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);if(!e)return;e.checked=true;e.dispatchEvent(new Event("change",{bubbles:true}));})()',
            json_encode($this->getSelector($on ? 'moderateOn' : 'moderateOff'))
        ));
    }

    public function save(): bool
    {
        $this->clickAndWaitReload($this->getSelector('saveSettingsButton'));

        return $this->elementIsVisible($this->getSelector('successAlert'), 5000);
    }

    public function hasPendingReview(string $title): bool
    {
        return $this->rowOf('pendingRows', $title) !== null;
    }

    public function isApprovedReview(string $title): bool
    {
        return $this->rowOf('approvedRows', $title) !== null;
    }

    /** Approve the waiting review titled $title. True when it is then approved. */
    public function approveReview(string $title): bool
    {
        $row = $this->rowOf('pendingRows', $title);
        if ($row === null || $row['approve'] === '') {
            return false;
        }

        $this->goToUrl($row['approve']);
        $this->waitForPageLoaded();

        return !$this->hasPendingReview($title) && $this->isApprovedReview($title);
    }

    /**
     * Delete the review titled $title, waiting or approved. A no-op (true)
     * when there is none; true when no list shows it afterwards.
     */
    public function deleteReview(string $title): bool
    {
        foreach (['pendingRows', 'approvedRows'] as $list) {
            $row = $this->rowOf($list, $title);
            $url = $row !== null ? self::confirmLinkUrl($row['delete']) : null;
            if ($url !== null) {
                $this->goToUrl(self::resolveAdminUrl((string) $this->getGlobals()['BO']['URL'], $url));
                $this->waitForPageLoaded();
            }
        }

        return !$this->hasPendingReview($title) && !$this->isApprovedReview($title);
    }

    /** @return array{approve: string, delete: string}|null */
    private function rowOf(string $list, string $title): ?array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel,title){var r=[].slice.call(document.querySelectorAll(sel)).find(function(tr){'
            . 'return tr.textContent.indexOf(title)!==-1;});if(!r)return null;'
            . 'var a=r.querySelector(\'a[href*="approveComment="]\'),d=r.querySelector("a.delete");'
            . 'return JSON.stringify({approve:a?a.href:"",delete:d?(d.getAttribute("onclick")||""):""});})(%s,%s)',
            json_encode($this->getSelector($list)),
            json_encode($title)
        ))->getReturnValue();

        $row = is_string($json) ? json_decode($json, true) : null;

        return is_array($row) ? ['approve' => (string) $row['approve'], 'delete' => (string) $row['delete']] : null;
    }
}
```

- [ ] **Step 4: vert** — même commande → OK

---

### Task 3: Bloc avis de la page FO `Product`

**Goal:** un client connecté envoie un avis depuis la fiche produit ; la page dit si la confirmation est celle d'un avis modéré, et si un titre est listé.

**Files:**
- Modify: `src/Pages/v9/FrontOffice/Product/Page.php`
- Modify: `src/Translations/fr.json` (fin de fichier)
- Test: `tests/Unit/Pages/ReviewsAndContactPagesTest.php` (nouveau)

**Acceptance Criteria:**
- [ ] Sélecteurs de formulaire par `name` (`#post-product-comment-form [name="comment_title"]`…), liste `.product-comment-list-item:not(#empty-product-comment)`
- [ ] Message `reviewAwaitingModeration` en anglais, et sa traduction FR dans `fr.json`
- [ ] Méthodes `hasReviewForm`, `requireReviewForm`, `postReview`, `getPostedReviewMessage`, `isReviewAwaitingModeration`, `getPostReviewError`, `hasReview`
- [ ] `normalizeText(" a \n b ")` → `"a b"`

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/ReviewsAndContactPagesTest.php` → OK

**Steps:**

- [ ] **Step 1: test** (fabrique reprise de `BackOfficeModuleConfigPagesTest`)

```php
<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class ReviewsAndContactPagesTest extends TestCase
{
    private function make(string $page, string $locale = 'en'): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\' . $page . '\\Page';
        $globals = [
            'PS_VERSION' => '9.0.0',
            'LOCALE' => $locale,
            'PREFIX_LOCALE' => false,
            'BO' => ['URL' => 'http://localhost/admin/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'DEBUG' => false,
            'VERBOSE' => false,
        ];

        return new $class(locale: $locale, patchVersion: '9.0.0', globals: $globals, customs: []);
    }

    public function testProductPageDeclaresTheReviewBlock(): void
    {
        $page = $this->make('FrontOffice\\Product');
        foreach (['hasReviewForm', 'requireReviewForm', 'postReview', 'getPostedReviewMessage', 'isReviewAwaitingModeration', 'getPostReviewError', 'hasReview'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#post-product-comment-form [name="comment_title"]', $page->selectors['reviewTitleInput']);
        $this->assertSame('#post-product-comment-form [name="comment_content"]', $page->selectors['reviewContentInput']);
        $this->assertSame('.product-comment-list-item:not(#empty-product-comment)', $page->selectors['reviewListItems']);
    }

    public function testModeratedReviewConfirmationIsTranslated(): void
    {
        $this->assertSame(
            'Your comment has been submitted and will be available once approved by a moderator.',
            $this->make('FrontOffice\\Product')->message('reviewAwaitingModeration')
        );
        $this->assertSame(
            'Votre commentaire a bien été enregistré. Il sera publié dès qu\'un modérateur l\'aura approuvé.',
            $this->make('FrontOffice\\Product', 'fr')->message('reviewAwaitingModeration')
        );
    }

    public function testTextIsNormalized(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\FrontOffice\\Product\\Page';
        $this->assertSame('a b', $class::normalizeText(" a \n\t b "));
    }
}
```

- [ ] **Step 2: échec attendu** → FAIL

- [ ] **Step 3: implémentation**

Dans `defineSelectors()` de `FrontOffice\Product`, ajouter à `$pageSelectors` :

```php
            // productcomments (same ids in Classic and Hummingbird; fields by
            // name, as Hummingbird's inputs have no id).
            'reviewOpenButton' => '.post-product-comment',
            'reviewForm' => '#post-product-comment-form',
            'reviewTitleInput' => '#post-product-comment-form [name="comment_title"]',
            'reviewContentInput' => '#post-product-comment-form [name="comment_content"]',
            'reviewCustomerNameInput' => '#post-product-comment-form [name="customer_name"]',
            'reviewGradeStars' => '#post-product-comment-form .grade-stars',
            'reviewRequiredCheckbox' => '#post-product-comment-form input[type="checkbox"][required]',
            'reviewSubmitButton' => '#post-product-comment-form button[type="submit"]',
            'reviewPostedModal' => '#product-comment-posted-modal',
            'reviewPostedMessage' => '#product-comment-posted-modal-message',
            'reviewErrorModal' => '#product-comment-post-error',
            'reviewErrorMessage' => '#product-comment-post-error-message',
            'reviewListItems' => '.product-comment-list-item:not(#empty-product-comment)',
```

Dans `defineMessages()` :

```php
            'reviewAwaitingModeration' => $this->translate('Your comment has been submitted and will be available once approved by a moderator.'),
```

Constante et méthodes :

```php
    /** Skip reason of requireReviewForm(). */
    public const NO_REVIEW_FORM = 'This product page has no review form (the productcomments module is missing'
        . ' or not shown): set PRESTAFLOW_PRODUCT to a product page that shows it.';

    public static function normalizeText(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Whether the page carries productcomments' review form (in its modal). */
    public function hasReviewForm(): bool
    {
        return $this->getPage()->evaluate(sprintf(
            '(function(){return !!document.querySelector(%s)&&!!document.querySelector(%s);})()',
            json_encode($this->getSelector('reviewForm')),
            json_encode($this->getSelector('reviewOpenButton'))
        ))->getReturnValue() === true;
    }

    public function requireReviewForm(): void
    {
        if (!$this->hasReviewForm()) {
            throw new SkipTestException(self::NO_REVIEW_FORM, skipRemaining: true);
        }
    }

    /**
     * Post a review: open the modal, give every criterion $grade stars (a
     * click on a star is mandatory), fill the title and the text, tick the
     * required consent boxes, send. True when the module confirmed it, false
     * when it answered with its error modal (getPostReviewError()).
     */
    public function postReview(string $title, string $content, int $grade = 5): bool
    {
        $this->getPage()->evaluate(sprintf(
            '(function(){var b=document.querySelector(%s);if(b){b.click();}})()',
            json_encode($this->getSelector('reviewOpenButton'))
        ));
        $this->waitVisible($this->getSelector('reviewTitleInput'), 10000, 'Formulaire d\'avis introuvable');

        $this->getPage()->evaluate(sprintf(
            '(function(sel,grade){[].slice.call(document.querySelectorAll(sel)).forEach(function(g){'
            . 'var s=g.querySelectorAll(".star-full > div");var star=s[Math.min(grade,s.length)-1];if(star){star.click();}});})(%s,%d)',
            json_encode($this->getSelector('reviewGradeStars')),
            max(1, min(5, $grade))
        ));

        $this->setValueByJs($this->getSelector('reviewTitleInput'), $title);
        $this->setValueByJs($this->getSelector('reviewContentInput'), $content);
        // Guests only (PRODUCT_COMMENTS_ALLOW_GUESTS): logged-in customers have no name field.
        $this->getPage()->evaluate(sprintf(
            '(function(){var n=document.querySelector(%s);if(n&&!n.value){n.value="PrestaFlow";n.dispatchEvent(new Event("input",{bubbles:true}));}'
            . '[].slice.call(document.querySelectorAll(%s)).forEach(function(c){if(!c.checked){c.click();}});'
            . 'var b=document.querySelector(%s);if(b){b.click();}})()',
            json_encode($this->getSelector('reviewCustomerNameInput')),
            json_encode($this->getSelector('reviewRequiredCheckbox')),
            json_encode($this->getSelector('reviewSubmitButton'))
        ));

        $visible = '(function(s){var e=document.querySelector(s);return !!e&&getComputedStyle(e).display!=="none"&&e.offsetHeight>0;})';
        $this->waitForCondition(sprintf(
            '%s(%s)||%s(%s)',
            $visible,
            json_encode($this->getSelector('reviewPostedModal')),
            $visible,
            json_encode($this->getSelector('reviewErrorModal'))
        ), 15000);

        return $this->elementIsVisible($this->getSelector('reviewPostedMessage'), 1000);
    }

    /** The confirmation shown after posting, whitespace normalized. */
    public function getPostedReviewMessage(): string
    {
        return self::normalizeText((string) $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.textContent:"";})()',
            json_encode($this->getSelector('reviewPostedMessage'))
        ))->getReturnValue());
    }

    /** Whether the confirmation is the one of a review held for moderation. */
    public function isReviewAwaitingModeration(): bool
    {
        return $this->getPostedReviewMessage() === self::normalizeText((string) $this->message('reviewAwaitingModeration'));
    }

    /** The module's error after posting, null when it shows none. */
    public function getPostReviewError(): ?string
    {
        if (!$this->elementIsVisible($this->getSelector('reviewErrorMessage'), 500)) {
            return null;
        }

        return self::normalizeText((string) $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.textContent:"";})()',
            json_encode($this->getSelector('reviewErrorMessage'))
        ))->getReturnValue());
    }

    /**
     * Whether the product's review list shows a review titled $title. The list
     * is loaded by AJAX: its requests are waited for first, then the title
     * for up to $timeout ms.
     */
    public function hasReview(string $title, int $timeout = 5000): bool
    {
        $this->waitForCondition('!window.jQuery || jQuery.active === 0', 10000);

        return $this->waitForCondition(sprintf(
            '[].slice.call(document.querySelectorAll(%s)).some(function(e){return e.textContent.indexOf(%s)!==-1;})',
            json_encode($this->getSelector('reviewListItems')),
            json_encode($title)
        ), $timeout);
    }
```

(`use PrestaFlow\Library\Exceptions\SkipTestException;` est déjà importé par la page ; sinon l'ajouter.)

Dans `src/Translations/fr.json`, avant l'accolade finale :

```json
	"Your comment has been submitted and will be available once approved by a moderator.": "Votre commentaire a bien été enregistré. Il sera publié dès qu'un modérateur l'aura approuvé."
```

- [ ] **Step 4: vert** — même commande → OK

---

### Task 4: Suite `ProductCommentsTest`

**Goal:** le parcours de modération complet, rejouable, qui laisse la boutique comme il l'a trouvée.

**Files:**
- Create: `src/Tests/Suites/Modules/ProductCommentsTest.php`
- Modify: `tests/Unit/Suites/ModuleSuitesTest.php` (`'productcomments' => ['ProductCommentsTest', 'productcomments', 'productcomments']`)

**Acceptance Criteria:**
- [ ] Groupes `modules`, `demo`, `productcomments` ; `EnsureModule` avec `'productcomments'` ; ni `todo`, ni `skip`
- [ ] Modération remise dans son état initial, avis supprimé à la fin

**Verify:** `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → OK

**Steps:**

- [ ] **Step 1: test** — ajout de la ligne au `DataProvider`, → FAIL (classe absente)

- [ ] **Step 2: suite**

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\BackOffice\Modules\ProductComments\Page as ProductCommentsPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Scenarios\EnsureTestAccount;
use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Library\Utils\Env;

/**
 * Product reviews (productcomments): a customer's review goes online once
 * the merchant approves it.
 *
 * 1. the module is installed and enabled, and the suite's own customer
 *    exists (fixtures);
 * 2. the merchant turns moderation on (the module's default), after noting
 *    how it was;
 * 3. the customer posts a review on a product page: the shop says it waits
 *    for a moderator, and the product's list does not show it;
 * 4. the merchant finds it among the reviews waiting for approval and
 *    approves it;
 * 5. the product's list now shows it;
 * 6. the review is deleted and moderation put back as it was.
 *
 * Re-runnable: the review title is unique to each run, and the review is
 * deleted at the end. The module refuses a second review from the same
 * customer on the same product within PRODUCT_COMMENTS_MINIMAL_TIME (30 s by
 * default): two runs closer than that fail on step 3, with the module's own
 * message.
 *
 * The product is PRESTAFLOW_PRODUCT (a product page path or URL) when set,
 * otherwise the first product of the shop that can be bought.
 */
class ProductCommentsTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'productcomments'];

    private const CUSTOMER_EMAIL = 'pf-reviews-demo@prestaflow.test';

    private const CUSTOMER_PASSWORD = 'PrestaFlow2026!';

    public function init()
    {
        $locale = $this->getLocale();
        $product = Env::get('PRESTAFLOW_PRODUCT', null);
        $title = ProductCommentsPage::uniqueReviewTitle();

        $this
        ->describe('Product comments module: a review goes online once the merchant approves it')
        ->scenario(EnsureModule::class, ['module' => 'productcomments', 'locale' => $locale])
        ->scenario(EnsureTestAccount::class, [
            'locale' => $locale,
            'email' => self::CUSTOMER_EMAIL,
            'password' => self::CUSTOMER_PASSWORD,
            'firstName' => 'Reviews',
            'lastName' => 'Demo',
        ]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\ProductComments');
        $this->importPage('FrontOffice\Product');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            // The back-office session opened by EnsureModule is still valid;
            // the menu is read from a back-office page.
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('productcomments');

            Expect::that($backOfficeModulesPage->openConfiguration('productcomments'))->equals(true);
        };

        $this
        ->it('turn moderation on in the module configuration', function () use ($openConfiguration, $backOfficeModulesProductCommentsPage) {
            $openConfiguration();
            $this->store('initialModeration', $backOfficeModulesProductCommentsPage->isModerated());

            $backOfficeModulesProductCommentsPage->setModerated(true);
            Expect::that($backOfficeModulesProductCommentsPage->save())->equals(true);
            Expect::that($backOfficeModulesProductCommentsPage->isModerated())->equals(true);
        })
        ->it('post a review on a product page', function () use ($frontOfficeProductPage, $product, $title) {
            // EnsureTestAccount left the customer signed in.
            $frontOfficeProductPage->goToPurchasableProduct($product);
            $frontOfficeProductPage->requireReviewForm();
            $this->store('productUrl', $frontOfficeProductPage->getPage()->evaluate('location.href')->getReturnValue());

            $posted = $frontOfficeProductPage->postReview($title, 'Posted by the PrestaFlow demo suite: automated test, please ignore.');
            Expect::that($posted)->equals(true, 'avis envoyé : ' . ($frontOfficeProductPage->getPostReviewError() ?? 'confirmation affichée'));
            Expect::that($frontOfficeProductPage->isReviewAwaitingModeration())->equals(true);
        })
        ->it('the review is not online yet', function () use ($frontOfficeProductPage, $title) {
            $frontOfficeProductPage->goToUrl($this->retrieve('productUrl'));
            $frontOfficeProductPage->waitForPageLoaded();

            Expect::that($frontOfficeProductPage->hasReview($title, 1500))->equals(false);
        })
        ->it('the merchant approves the review', function () use ($openConfiguration, $backOfficeModulesProductCommentsPage, $title) {
            $openConfiguration();

            Expect::that($backOfficeModulesProductCommentsPage->hasPendingReview($title))->equals(true, "avis « {$title} » en attente");
            Expect::that($backOfficeModulesProductCommentsPage->approveReview($title))->equals(true, "avis « {$title} » approuvé");
        })
        ->it('the review is online', function () use ($frontOfficeProductPage, $title) {
            $frontOfficeProductPage->goToUrl($this->retrieve('productUrl'));
            $frontOfficeProductPage->waitForPageLoaded();

            Expect::that($frontOfficeProductPage->hasReview($title, 10000))->equals(true);
        })
        ->it('delete the review and put moderation back as it was', function () use ($openConfiguration, $backOfficeModulesProductCommentsPage, $title) {
            $openConfiguration();
            Expect::that($backOfficeModulesProductCommentsPage->deleteReview($title))->equals(true, "avis « {$title} » supprimé");

            $initial = (bool) $this->retrieve('initialModeration', true);
            if (!$initial) {
                $openConfiguration();
                $backOfficeModulesProductCommentsPage->setModerated(false);
                Expect::that($backOfficeModulesProductCommentsPage->save())->equals(true);
            }

            Expect::that($backOfficeModulesProductCommentsPage->isModerated())->equals($initial);
        });
    }
}
```

- [ ] **Step 3: vert** — `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → OK

---

### Task 5: Pages Contacts, Service client et sujets du formulaire

**Goal:** créer et supprimer un contact, lire les sujets du formulaire FO, ouvrir, lire et supprimer un fil du Service client.

**Files:**
- Create: `src/Pages/v9/BackOffice/Contacts/Page.php`
- Modify: `src/Pages/v9/BackOffice/CustomerService/Page.php`
- Modify: `src/Pages/v9/FrontOffice/Contact/Page.php`
- Test: `tests/Unit/Pages/ReviewsAndContactPagesTest.php` (ajout)

**Acceptance Criteria:**
- [ ] `Contact\Page::subjectId(['2' => 'Service client', '7' => 'PrestaFlow demo'], ' prestaflow demo ')` → `'7'` ; `null` si absent
- [ ] `Contacts\Page::sameTitle(' PrestaFlow demo', 'prestaflow DEMO')` vrai
- [ ] Méthodes `Contacts` : `goTo`, `hasContact`, `addContact`, `deleteContact` ; `CustomerService` : `threadContactOf`, `openThreadFrom`, `threadContains`, `deleteThreadFrom`

**Verify:** `vendor/bin/phpunit tests/Unit/Pages/ReviewsAndContactPagesTest.php` → OK

**Steps:**

- [ ] **Step 1: tests** (ajout)

```php
    public function testContactSubjectIsFoundByItsLabel(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\FrontOffice\\Contact\\Page';
        $subjects = ['2' => 'Service client', '7' => 'PrestaFlow demo'];

        $this->assertSame('7', $class::subjectId($subjects, ' prestaflow demo '));
        $this->assertNull($class::subjectId($subjects, 'Webmaster'));
        $this->assertTrue(method_exists($this->make('FrontOffice\\Contact'), 'getSubjects'));
    }

    public function testContactsPageDeclaresItsGrid(): void
    {
        $page = $this->make('BackOffice\\Contacts');
        foreach (['goTo', 'hasContact', 'addContact', 'deleteContact'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#contact_grid_table', $page->selectors['grid']);
        $this->assertSame('input[name^="contact[title]"]', $page->selectors['formTitleInputs']);
        $this->assertSame('#contact_is_messages_saving_enabled_1', $page->selectors['formMessagesSavingOn']);

        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Contacts\\Page';
        $this->assertTrue($class::sameTitle(' PrestaFlow demo', 'prestaflow DEMO'));
        $this->assertFalse($class::sameTitle('PrestaFlow demo', 'PrestaFlow demo 2'));
    }

    public function testCustomerServiceCanOpenReadAndDeleteAThread(): void
    {
        $page = $this->make('BackOffice\\CustomerService');
        foreach (['hasThreadFrom', 'threadContactOf', 'openThreadFrom', 'threadContains', 'deleteThreadFrom'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('.message-item-text', $page->selectors['messageText']);
    }
```

- [ ] **Step 2: échec attendu** → FAIL

- [ ] **Step 3: `BackOffice\Contacts\Page`**

```php
<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Contacts;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Shop Parameters > Contact > Contacts (Symfony grid in PrestaShop 9).
 *
 * Every contact is a subject of the front office contact form; with "Save
 * messages" on, what is sent with it becomes a Customer Service thread.
 *
 * The grid is filtered on the title to find a row, then the filter is reset:
 * grid filters are stored for the employee and must not stay behind.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Contacts';
    public string $menuSelector = '#subtab-AdminParentStores';
    public string $parentMenuSelector = '#subtab-ShopParameters';

    public function defineSelectors()
    {
        return [
            'grid' => '#contact_grid_table',
            'gridRow' => '#contact_grid_table tbody tr',
            'nameFilter' => '#contact_name',
            'gridFilterButton' => '#contact_grid_table .grid-search-button',
            'gridResetButton' => '#contact_grid_table .js-reset-search',
            'addLink' => '#page-header-desc-configuration-add',
            'formTitleInputs' => 'input[name^="contact[title]"]',
            'formMessagesSavingOn' => '#contact_is_messages_saving_enabled_1',
            'formSaveButton' => '#save-button',
            'confirmModalSubmit' => '.modal.show .btn-confirm-submit',
        ];
    }

    public static function sameTitle(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    public function goTo(): void
    {
        $this->goToSubMenu($this->parentMenuSelector, $this->menuSelector);
        $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des contacts introuvable');
    }

    public function hasContact(string $title): bool
    {
        $this->filterByTitle($title);
        $found = $this->rowIndexOf($title) !== null;
        $this->resetGridFilters();

        return $found;
    }

    /**
     * Create the contact $title, in every language, with "Save messages" on
     * and no e-mail (nothing is mailed). True when the grid then lists it.
     */
    public function addContact(string $title): bool
    {
        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.href:null;})()',
            json_encode($this->getSelector('addLink'))
        ))->getReturnValue();
        if (!is_string($href) || $href === '') {
            throw new \RuntimeException('Lien « Ajouter un contact » introuvable');
        }

        $this->goToUrl($href);
        $this->waitVisible($this->getSelector('formSaveButton'), 10000, 'Formulaire de contact introuvable');
        $this->getPage()->evaluate(sprintf(
            '(function(sel,title,on){[].slice.call(document.querySelectorAll(sel)).forEach(function(i){'
            . 'i.value=title;i.dispatchEvent(new Event("input",{bubbles:true}));i.dispatchEvent(new Event("change",{bubbles:true}));});'
            . 'var s=document.querySelector(on);if(s){s.checked=true;s.dispatchEvent(new Event("change",{bubbles:true}));}})(%s,%s,%s)',
            json_encode($this->getSelector('formTitleInputs')),
            json_encode($title),
            json_encode($this->getSelector('formMessagesSavingOn'))
        ));
        $this->clickAndWaitReload($this->getSelector('formSaveButton'));

        $this->goTo();

        return $this->hasContact($title);
    }

    /** Delete the contact $title. A no-op (true) when there is none. */
    public function deleteContact(string $title): bool
    {
        $this->filterByTitle($title);
        $index = $this->rowIndexOf($title);
        if ($index === null) {
            $this->resetGridFilters();

            return true;
        }

        $this->getPage()->evaluate(sprintf(
            '(function(sel,i){var r=document.querySelectorAll(sel)[i];var a=r&&r.querySelector("a.grid-delete-row-link");if(a){a.click();}})(%s,%d)',
            json_encode($this->getSelector('gridRow')),
            $index
        ));
        $this->waitVisible($this->getSelector('confirmModalSubmit'), 5000, 'Confirmation de suppression introuvable');
        $this->clickAndWaitReload($this->getSelector('confirmModalSubmit'));

        $this->goTo();
        $this->resetGridFilters();

        return !$this->hasContact($title);
    }

    private function filterByTitle(string $title): void
    {
        $this->setValue($this->getSelector('nameFilter'), $title);
        $this->clickAndWaitReload($this->getSelector('gridFilterButton'));
        $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des contacts introuvable');
    }

    private function resetGridFilters(): void
    {
        if ($this->elementIsVisible($this->getSelector('gridResetButton'), 500)) {
            $this->clickAndWaitReload($this->getSelector('gridResetButton'));
            $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des contacts introuvable');
        }
    }

    private function rowIndexOf(string $title): ?int
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(tr){'
            . 'var c=tr.querySelector("td.column-name");return c?c.textContent:null;}));})(%s)',
            json_encode($this->getSelector('gridRow'))
        ))->getReturnValue();

        foreach ((array) (is_string($json) ? json_decode($json, true) : []) as $i => $name) {
            if (is_string($name) && self::sameTitle($name, $title)) {
                return (int) $i;
            }
        }

        return null;
    }
}
```

- [ ] **Step 4: `BackOffice\CustomerService\Page`** — ajouter le sélecteur `'messageText' => '.message-item-text'` et :

```php
    /** The contact (subject) of the newest thread from $email, null when none. */
    public function threadContactOf(string $email): ?string
    {
        $row = $this->rowFrom($email);

        return $row !== null ? trim($row['contact']) : null;
    }

    /** Open the newest thread from $email. False when the list has none. */
    public function openThreadFrom(string $email): bool
    {
        $row = $this->rowFrom($email);
        if ($row === null || $row['view'] === '') {
            return false;
        }

        $this->goToUrl($row['view']);

        return $this->elementIsVisible($this->getSelector('messageText'), 10000);
    }

    /** Whether the open thread shows a message containing $text. */
    public function threadContains(string $text): bool
    {
        return $this->getPage()->evaluate(sprintf(
            '(function(t){return [].slice.call(document.querySelectorAll(%s)).some(function(e){return e.textContent.indexOf(t)!==-1;});})(%s)',
            json_encode($this->getSelector('messageText')),
            json_encode($text)
        ))->getReturnValue() === true;
    }

    /**
     * Delete the threads from $email listed on the first page. A no-op (true)
     * when there is none; true when the list no longer shows one.
     */
    public function deleteThreadFrom(string $email): bool
    {
        for ($i = 0; $i < 5; $i++) {
            $this->goTo();
            $row = $this->rowFrom($email);
            $url = $row !== null ? self::confirmLinkUrl($row['delete']) : null;
            if ($url === null) {
                break;
            }
            $this->goToUrl(self::resolveAdminUrl((string) $this->getGlobals()['BO']['URL'], $url));
            $this->waitForPageLoaded();
        }

        $this->goTo();

        return !$this->hasThreadFrom($email);
    }

    /** @return array{view: string, delete: string, contact: string}|null */
    private function rowFrom(string $email): ?array
    {
        try {
            $this->getPage()->waitUntilContainsElement($this->getSelector('threadRows'), 5000);
        } catch (\Throwable) {
            return null;
        }

        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel,m){m=m.toLowerCase();var r=[].slice.call(document.querySelectorAll(sel)).find(function(tr){'
            . 'var c=tr.querySelector("td.column-email");return c&&c.textContent.trim().toLowerCase()===m;});if(!r)return null;'
            . 'var v=r.querySelector(\'a[href*="viewcustomer_thread"]\'),d=r.querySelector("a.delete"),c=r.querySelector("td.column-contact");'
            . 'return JSON.stringify({view:v?v.href:"",delete:d?(d.getAttribute("onclick")||""):"",contact:c?c.textContent:""});})(%s,%s)',
            json_encode($this->getSelector('threadRows')),
            json_encode($email)
        ))->getReturnValue();

        $row = is_string($json) ? json_decode($json, true) : null;

        return is_array($row)
            ? ['view' => (string) $row['view'], 'delete' => (string) $row['delete'], 'contact' => (string) $row['contact']]
            : null;
    }
```

- [ ] **Step 5: `FrontOffice\Contact\Page`** — ajouter :

```php
    /** @return array<string, string> the form's subjects, id_contact => label */
    public function getSubjects(): array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(){var s=document.querySelector(%s);if(!s)return "{}";var o={};'
            . '[].slice.call(s.options).forEach(function(x){if(x.value!==""){o[x.value]=x.textContent.trim();}});return JSON.stringify(o);})()',
            json_encode($this->getSelector('subjectSelect'))
        ))->getReturnValue();

        $subjects = is_string($json) ? json_decode($json, true) : null;

        return is_array($subjects) ? array_map('strval', $subjects) : [];
    }

    /** The id_contact of the subject labelled $label (case and spaces ignored). */
    public static function subjectId(array $subjects, string $label): ?string
    {
        $wanted = mb_strtolower(trim($label));
        foreach ($subjects as $id => $subject) {
            if (mb_strtolower(trim((string) $subject)) === $wanted) {
                return (string) $id;
            }
        }

        return null;
    }
```

- [ ] **Step 6: vert** — même commande → OK

---

### Task 6: Suite `ContactFormTest`

**Goal:** un contact créé en BO → sujet du formulaire FO → fil du Service client ; tout est nettoyé.

**Files:**
- Create: `src/Tests/Suites/Modules/ContactFormTest.php`
- Modify: `tests/Unit/Suites/ModuleSuitesTest.php` (`'contactform' => ['ContactFormTest', 'contactform', 'contactform']`)

**Acceptance Criteria:**
- [ ] Groupes `modules`, `demo`, `contactform` ; `EnsureModule` avec `'contactform'`
- [ ] Contact `PrestaFlow demo` nettoyé au début et à la fin, fil supprimé

**Verify:** `vendor/bin/phpunit tests/Unit/Suites/ModuleSuitesTest.php` → OK

**Steps:**

- [ ] **Step 1: test** — ligne ajoutée au `DataProvider` → FAIL

- [ ] **Step 2: suite**

```php
<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\FrontOffice\Contact\Page as ContactPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Scenarios\Scenario;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Contact form (contactform): a contact the merchant creates becomes a
 * subject of the contact form, and what a visitor sends with it lands in
 * Customer Service.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the merchant creates the contact "PrestaFlow demo", with its messages
 *    saved (a leftover of an interrupted run is removed first);
 * 3. the contact page offers it as a subject; a visitor sends a message with
 *    it, from an address unique to the run;
 * 4. Customer Service lists the thread under that contact, and the thread
 *    shows the message;
 * 5. the thread and the contact are deleted: the subject is gone from the
 *    contact page.
 *
 * Re-runnable and anonymous. The contact has no e-mail address, so nothing
 * is mailed; the merchant's other contacts and threads are never touched.
 */
class ContactFormTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'contactform'];

    private const CONTACT = 'PrestaFlow demo';

    public function init()
    {
        $locale = $this->getLocale();
        $email = Scenario::pfUniqueEmail('pf-contact-demo');
        $message = 'PrestaFlow demo message ' . Scenario::pfUniqueSuffix() . ': automated test, please ignore.';

        $this
        ->describe('Contact form module: a contact created in the back office, a message received in Customer Service')
        ->scenario(EnsureModule::class, ['module' => 'contactform', 'locale' => $locale]);

        $this->importPage('BackOffice\Contacts');
        $this->importPage('BackOffice\CustomerService');
        $this->importPage('FrontOffice\Contact');

        extract($this->pages);

        $this
        ->it('create the contact "' . self::CONTACT . '"', function () use ($backOfficeContactsPage) {
            // The back-office session opened by EnsureModule is still valid.
            $backOfficeContactsPage->goToPage('index');
            $backOfficeContactsPage->goTo();
            Expect::that($backOfficeContactsPage->deleteContact(self::CONTACT))->equals(true, 'contact d\'un run précédent retiré');

            Expect::that($backOfficeContactsPage->addContact(self::CONTACT))->equals(true, 'contact ' . self::CONTACT . ' créé');
        })
        ->it('the contact page offers it as a subject', function () use ($frontOfficeContactPage) {
            $frontOfficeContactPage->goToPage($frontOfficeContactPage);
            $frontOfficeContactPage->requireContactForm();

            $subjectId = ContactPage::subjectId($frontOfficeContactPage->getSubjects(), self::CONTACT);
            Expect::that($subjectId)->isNotNull('sujet ' . self::CONTACT . ' proposé');
            $this->store('subjectId', $subjectId);
        })
        ->it('send a message with that subject', function () use ($frontOfficeContactPage, $email, $message) {
            $from = $frontOfficeContactPage->sendMessage($email, $message, $this->retrieve('subjectId'));

            Expect::that($frontOfficeContactPage->hasSentConfirmation())->equals(true);
            Expect::that($from)->equals($email);
        })
        ->it('Customer Service shows the thread and its message', function () use ($backOfficeCustomerServicePage, $email, $message) {
            $backOfficeCustomerServicePage->goToPage('index');
            $backOfficeCustomerServicePage->goTo();

            Expect::that($backOfficeCustomerServicePage->threadContactOf($email))->equals(self::CONTACT);
            Expect::that($backOfficeCustomerServicePage->openThreadFrom($email))->equals(true);
            Expect::that($backOfficeCustomerServicePage->threadContains($message))->equals(true);
        })
        ->it('delete the thread and the contact', function () use ($backOfficeCustomerServicePage, $backOfficeContactsPage, $email) {
            Expect::that($backOfficeCustomerServicePage->deleteThreadFrom($email))->equals(true, 'fil supprimé');

            $backOfficeContactsPage->goTo();
            Expect::that($backOfficeContactsPage->deleteContact(self::CONTACT))->equals(true, 'contact supprimé');
        })
        ->it('the subject is gone from the contact page', function () use ($frontOfficeContactPage) {
            $frontOfficeContactPage->goToPage($frontOfficeContactPage);
            $frontOfficeContactPage->requireContactForm();

            Expect::that(ContactPage::subjectId($frontOfficeContactPage->getSubjects(), self::CONTACT))->isNull();
        });
    }
}
```

(Si `Expect` n'a pas `isNotNull` / `isNull`, utiliser `->equals(true)` sur `$subjectId !== null` / `=== null`.)

- [ ] **Step 3: vert** → OK

---

### Task 7: Validation réelle Classic + Hummingbird, nettoyage

**Goal:** les deux suites passent deux fois de suite en Classic puis en Hummingbird ; boutique remise en Classic ; sonde supprimée ; PHPUnit vert.

**Files:**
- Delete: `src/Tests/Suites/Probe/` (sonde)
- Modify (seulement si l'exécution le montre) : la page concernée, ou `src/Themes/hummingbird/9.0.json`

**Acceptance Criteria:**
- [ ] `ProductCommentsTest` et `ContactFormTest` verts deux fois de suite en Classic, puis en Hummingbird
- [ ] Boutique remise en Classic, verrou rendu
- [ ] `vendor/bin/phpunit` entièrement vert ; le fil de la sonde (`pf-probe-lot3@example.com`) supprimé de la boutique

**Verify:** `vendor/bin/phpunit` → OK ; `git status --short` ne montre que les fichiers de ce plan

**Steps:**

- [ ] **Step 1: Classic, deux fois** (verrou absent ; plus de 30 s entre deux `ProductCommentsTest`)

```bash
PRESTAFLOW_LOCALE=fr php bin/prestaflow run src/Tests/Suites/Modules/ProductCommentsTest.php
```
```bash
PRESTAFLOW_LOCALE=fr php bin/prestaflow run src/Tests/Suites/Modules/ContactFormTest.php
```

- [ ] **Step 2: Hummingbird** — `mkdir /Users/jonathan/Documents/GitHub/PrestaFlow/.shop-theme.lock` (attendre s'il existe), puis `PRESTAFLOW_LOCALE=fr PRESTAFLOW_THEME=hummingbird php bin/prestaflow run src/Tests/Suites/Scenarios/SwitchTheme.php`

- [ ] **Step 3: Hummingbird, deux fois** — mêmes commandes avec `PRESTAFLOW_THEME=hummingbird`. Un écart propre à Hummingbird se corrige dans `src/Themes/hummingbird/9.0.json`, jamais dans une suite.

- [ ] **Step 4: retour en Classic** — `PRESTAFLOW_LOCALE=fr PRESTAFLOW_THEME=classic php bin/prestaflow run src/Tests/Suites/Scenarios/SwitchTheme.php`, puis `rmdir /Users/jonathan/Documents/GitHub/PrestaFlow/.shop-theme.lock`

- [ ] **Step 5: nettoyage** — supprimer le fil de la sonde, `rm -r src/Tests/Suites/Probe`, `vendor/bin/phpunit` → OK

- [ ] **Step 6: Commit** (seulement sur instruction de l'utilisateur)

---

## Constats de l'exécution réelle (2026-12-01)

- **Revue de code** : `elementIsVisible()` ne teste que la présence ; les modales d'avis, rendues côté serveur, sont toujours dans le DOM. Le bloc avis teste donc la visibilité réelle (`display`, `offsetHeight`). Ajouts issus de la revue : étape « choisir un produit » avant toute modification BO, nettoyage des avis `PrestaFlow review …` et des fils `pf-contact-demo-…` restés d'un run interrompu, suppression jugée seulement si la liste est bien affichée.
- **URL produit** : elle porte le fragment de déclinaison (`#/1-taille-s/…`) ; y revenir depuis la même page est une navigation interne sans événement `load`. La suite mémorise l'URL sans fragment.
- **Liens Supprimer des HelperList** : une liste à action unique (avis validés) rend un `a.btn.btn-default`, sans classe `delete`. Le lien se repère par sa cible : `a[onclick*="deleteproductcomments"]`, `a[onclick*="deletecustomer_thread"]`.
- **Hummingbird** : aucune surcharge de thème nécessaire.
- **Résultats** : `ProductCommentsTest` et `ContactFormTest` verts deux fois de suite en Classic, puis en Hummingbird ; boutique remise en Classic ; sonde supprimée.
