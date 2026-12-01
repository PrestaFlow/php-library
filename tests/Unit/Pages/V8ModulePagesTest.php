<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

/**
 * The native-module demo suites run on PrestaShop 8 through v8 pages that
 * extend their v9 counterparts: importPage() resolves Pages\v8\…\Page
 * strictly, so a missing v8 class stops a suite before its first step.
 */
final class V8ModulePagesTest extends TestCase
{
    public static function pages(): array
    {
        $pages = [
            'BackOffice\\Modules',
            'BackOffice\\Modules\\Blockwishlist',
            'BackOffice\\Modules\\EmailSubscription',
            'BackOffice\\Modules\\FacetedSearch',
            'BackOffice\\Modules\\ProductComments',
            'BackOffice\\Modules\\CustomText',
            'BackOffice\\Modules\\FeaturedProducts',
            'BackOffice\\Modules\\ImageSlider',
            'FrontOffice',
            'FrontOffice\\Wishlist',
            'FrontOffice\\Home',
            'FrontOffice\\Listing',
            'FrontOffice\\Product',
            'FrontOffice\\Search',
            'FrontOffice\\Contact',
            'BackOffice\\Contacts',
            'BackOffice\\ShopParameters\\Search',
        ];

        $cases = [];
        foreach ($pages as $page) {
            $cases[$page] = [$page];
        }

        return $cases;
    }

    /** @dataProvider pages */
    public function test_the_v8_page_extends_the_v9_one(string $page): void
    {
        $v8 = 'PrestaFlow\\Library\\Pages\\v8\\' . $page . '\\Page';
        $v9 = 'PrestaFlow\\Library\\Pages\\v9\\' . $page . '\\Page';

        $this->assertTrue(class_exists($v8), "$v8 is missing");
        $this->assertTrue(is_subclass_of($v8, $v9), "$v8 must extend $v9");
    }

    private static function globals(): array
    {
        return [
            'PS_VERSION' => '8.1.7',
            'LOCALE' => 'en',
            'PREFIX_LOCALE' => false,
            'BO' => ['URL' => 'http://localhost/admin/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'DEBUG' => false,
            'VERBOSE' => false,
        ];
    }

    private static function make(string $page): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\v8\\' . $page . '\\Page';

        return new $class(locale: 'en', patchVersion: '8.1.7', globals: self::globals(), customs: []);
    }

    public function test_the_v8_front_office_carries_the_newsletter_block(): void
    {
        $page = self::make('FrontOffice');

        $this->assertTrue(method_exists($page, 'subscribeNewsletter'));
        $this->assertArrayHasKey('newsletterEmail', $page->selectors);
    }

    /** PS 8 Classic: no data-type on ps_featuredproducts, the other blocks add mt-3. */
    public function test_the_v8_home_counts_only_the_featured_block(): void
    {
        $this->assertSame(
            'section.featured-products:not(.mt-3) article',
            self::make('FrontOffice\\Home')->selectors['featuredProduct']
        );
    }

    /** PS 8.1 hides the search box behind pstagger: the search drives its input. */
    public function test_the_v8_module_manager_searches_through_pstagger(): void
    {
        $page = self::make('BackOffice\\Modules');

        $this->assertSame('.pstaggerAddTagInput', $page->selectors['searchTagInput']);
        $this->assertSame('.module-item[data-tech-name="blockwishlist"]', $page->moduleCardSelector('blockwishlist'));
    }

    /** PS 8.1 aliases: legacy HelperList, one row per alias, no Aliases tab. */
    public function test_the_v8_search_aliases_use_the_legacy_list(): void
    {
        $page = self::make('BackOffice\\ShopParameters\\Search');

        $this->assertSame('#table-alias', $page->selectors['grid']);
        $this->assertSame('#table-alias tbody tr', $page->selectors['gridRow']);
        $this->assertSame('#page-header-desc-alias-new_alias', $page->selectors['addLink']);
        $this->assertSame('button[name="submitAddalias"]', $page->selectors['formSaveButton']);
    }

    /** PS 8.1 grid row links carry a translated class: the delete hook is overridden. */
    public function test_the_v8_contacts_override_the_row_delete(): void
    {
        $method = new \ReflectionMethod('PrestaFlow\\Library\\Pages\\v8\\BackOffice\\Contacts\\Page', 'clickRowDelete');

        $this->assertSame('PrestaFlow\\Library\\Pages\\v8\\BackOffice\\Contacts\\Page', $method->getDeclaringClass()->getName());
        $this->assertTrue($method->isProtected());
    }

    /** blockwishlist 3.0.1 toasts linger: the listing waits around the add. */
    public function test_the_v8_listing_overrides_the_wishlist_add(): void
    {
        $method = new \ReflectionMethod('PrestaFlow\\Library\\Pages\\v8\\FrontOffice\\Listing\\Page', 'addToWishList');

        $this->assertSame('PrestaFlow\\Library\\Pages\\v8\\FrontOffice\\Listing\\Page', $method->getDeclaringClass()->getName());
    }
}
