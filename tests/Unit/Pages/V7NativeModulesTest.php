<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

/**
 * PrestaShop 1.7 parity of the native-module demo suites: every page the
 * suites import exists in v7, and the v7 overrides only change what 1.7
 * renders differently.
 */
final class V7NativeModulesTest extends TestCase
{
    private const PAGES = [
        'BackOffice\\Modules',
        'BackOffice\\Modules\\Blockwishlist',
        'BackOffice\\Modules\\EmailSubscription',
        'BackOffice\\Modules\\FacetedSearch',
        'BackOffice\\Modules\\ProductComments',
        'BackOffice\\Modules\\CustomText',
        'BackOffice\\Modules\\FeaturedProducts',
        'BackOffice\\Modules\\ImageSlider',
        'BackOffice\\Contacts',
        'BackOffice\\CustomerService',
        'BackOffice\\ShopParameters\\Search',
        'FrontOffice',
        'FrontOffice\\Wishlist',
        'FrontOffice\\Listing',
        'FrontOffice\\Search',
        'FrontOffice\\Category',
        'FrontOffice\\Product',
        'FrontOffice\\Contact',
        'FrontOffice\\Home',
    ];

    private function make(string $page, string $version = 'v7', string $patch = '1.7.8.9'): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\' . $version . '\\' . $page . '\\Page';
        if ($page === 'FrontOffice') {
            $class = 'PrestaFlow\\Library\\Pages\\' . $version . '\\FrontOffice\\Page';
        }
        $globals = [
            'PS_VERSION' => $patch,
            'LOCALE' => 'en',
            'PREFIX_LOCALE' => false,
            'THEME' => 'classic',
            'BO' => ['URL' => 'http://localhost/admin/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'DEBUG' => false,
            'VERBOSE' => false,
        ];

        return new $class(locale: 'en', patchVersion: $patch, globals: $globals, customs: []);
    }

    public function testEveryPageOfTheSuitesExistsInV7AndExtendsItsV9Counterpart(): void
    {
        foreach (self::PAGES as $page) {
            $v7 = $page === 'FrontOffice' ? 'PrestaFlow\\Library\\Pages\\v7\\FrontOffice\\Page' : 'PrestaFlow\\Library\\Pages\\v7\\' . $page . '\\Page';
            $v9 = str_replace('\\v7\\', '\\v9\\', $v7);

            $this->assertTrue(class_exists($v7), $v7);
            $this->assertTrue(is_subclass_of($v7, $v9), $v7 . ' extends ' . $v9);
        }
    }

    public function testTheFrontOfficeBasePageCarriesTheNewsletterBlock(): void
    {
        $page = $this->make('FrontOffice');

        $this->assertTrue(method_exists($page, 'subscribeNewsletter'));
        $this->assertArrayHasKey('newsletterEmail', $page->selectors);
    }

    public function testModuleManagerSearchesThroughTheTagInput(): void
    {
        $page = $this->make('BackOffice\\Modules');

        $this->assertSame('.pstaggerAddTagInput', $page->selectors['searchInput']);
        $this->assertSame(
            $this->make('BackOffice\\Modules', 'v9', '9.0.0')->selectors['configureLink'],
            $page->selectors['configureLink']
        );
    }

    public function testModuleManagerSearchScriptValidatesTheTag(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v7\\BackOffice\\Modules\\Page';
        $script = $class::searchScript('.pstaggerAddTagInput', 'blockwishlist');

        $this->assertStringContainsString('"blockwishlist"', $script);
        $this->assertStringContainsString('trigger("focusout")', $script);
    }

    public function testModuleManagerJudgesInstallationOnTheCardItself(): void
    {
        $ref = new \ReflectionMethod('PrestaFlow\\Library\\Pages\\v7\\BackOffice\\Modules\\Page', 'isInstalled');

        $this->assertSame('PrestaFlow\\Library\\Pages\\v7\\BackOffice\\Modules\\Page', $ref->getDeclaringClass()->getName());
    }

    public function testSearchAliasesTargetTheLegacyList(): void
    {
        $selectors = $this->make('BackOffice\\ShopParameters\\Search')->selectors;

        $this->assertSame('#table-alias', $selectors['grid']);
        $this->assertSame('input[name="aliasFilter_${column}"]', $selectors['gridFilter']);
        $this->assertSame('#page-header-desc-alias-new_alias', $selectors['addLink']);
        $this->assertSame('button[name="submitAddalias"]', $selectors['formSaveButton']);
    }

    public function testSearchAliasRowsAreCleanedAndIncompleteOnesDropped(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v7\\BackOffice\\ShopParameters\\Search\\Page';

        $this->assertSame(
            [
                ['alias' => 'bloose', 'search' => 'blouse', 'deleteOnclick' => "confirm_link('', 'x', 'Yes', 'No', 'index.php?a=1', '#')"],
                ['alias' => 'pfdemoalias', 'search' => 'imprime', 'deleteOnclick' => ''],
            ],
            $class::rowsFromList([
                ['alias' => ' bloose ', 'search' => "blouse\n", 'deleteOnclick' => "confirm_link('', 'x', 'Yes', 'No', 'index.php?a=1', '#')"],
                ['alias' => 'pfdemoalias', 'search' => 'imprime'],
                ['alias' => 'orphan'],
                'not a row',
            ])
        );
    }

    public function testSearchAliasTermIsStoredNormalizedLikePrestaShop9(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v7\\BackOffice\\ShopParameters\\Search\\Page';
        $ref = new \ReflectionMethod($class, 'addAlias');
        $lines = file($ref->getFileName());
        $body = implode('', array_slice($lines, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1));

        $this->assertStringContainsString('normalizeTerm($searchTerm)', $body);
    }

    public function testContactRowDeleteLinkDoesNotDependOnTheTranslatedActionName(): void
    {
        foreach (['v7' => '1.7.8.9', 'v9' => '9.0.0'] as $version => $patch) {
            $selector = $this->make('BackOffice\\Contacts', $version, $patch)->selectors['rowDeleteLink'];

            $this->assertStringContainsString('a.grid-delete-row-link', $selector);
            $this->assertStringContainsString('a.js-submit-row-action[data-url*="/delete"]', $selector);
        }
    }

    public function testFeaturedProductsAreTheOnlySectionWithoutMt3(): void
    {
        $this->assertSame(
            '#content section.featured-products:not(.mt-3) article',
            $this->make('FrontOffice\\Home')->selectors['featuredProduct']
        );
    }

    public function testHomeKeepsEveryOtherV9Selector(): void
    {
        $v9 = $this->make('FrontOffice\\Home', 'v9', '9.0.0')->selectors;
        $v7 = $this->make('FrontOffice\\Home')->selectors;

        foreach ($v9 as $key => $value) {
            if ($key === 'featuredProduct') {
                continue;
            }
            $this->assertSame($value, $v7[$key] ?? null, $key);
        }
    }

    public function testWishlistStatisticsUrlIsTheSiblingRouteWithTheSameToken(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v7\\BackOffice\\Modules\\Blockwishlist\\Page';

        $this->assertSame(
            'https://shop.test/admin-dev/index.php/modules/blockwishlist/statistics?_token=Ab-1_z',
            $class::statisticsUrlFrom('https://shop.test/admin-dev/index.php/modules/blockwishlist/configuration?_token=Ab-1_z')
        );
        $this->assertSame(
            'https://shop.test/admin/index.php/modules/blockwishlist/statistics',
            $class::statisticsUrlFrom('https://shop.test/admin/index.php/modules/blockwishlist/configuration')
        );
        $this->assertNull($class::statisticsUrlFrom('https://shop.test/admin-dev/index.php/modules/blockwishlist/configurations'));
        $this->assertNull($class::statisticsUrlFrom('https://shop.test/admin-dev/index.php?controller=AdminDashboard'));
    }

    public function testWishlistWaitsLongerThanTheDefaultSecond(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v7\\FrontOffice\\Listing\\Page';

        $this->assertGreaterThan(1000, $class::WISHLIST_MODAL_TIMEOUT);
        $this->assertGreaterThan(1000, $class::WISHLIST_TOAST_TIMEOUT);
    }
}
