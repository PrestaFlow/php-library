<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

/**
 * The library ships two Hummingbird maps: src/Themes/hummingbird.json, the
 * markup of the Hummingbird bundled with PrestaShop 9.2, and the overlay
 * src/Themes/hummingbird/9.0.json for Hummingbird 0.2.0, bundled with 9.0.
 * Each value here was measured on a rendered page of that version.
 */
final class HummingbirdVersionsTest extends TestCase
{
    private function make(string $page, string $psVersion): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\FrontOffice\\' . $page . '\\Page';
        $globals = [
            'PS_VERSION' => $psVersion,
            'LOCALE' => 'en',
            'PREFIX_LOCALE' => false,
            'THEME' => 'hummingbird',
            'BO' => ['URL' => 'http://localhost/admin/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'DEBUG' => false,
            'VERBOSE' => false,
        ];

        return new $class(locale: 'en', patchVersion: $psVersion, globals: $globals, customs: []);
    }

    public static function versions(): array
    {
        return [
            // page, key, on 9.0 (Hummingbird 0.2.0), on 9.2
            ['Home', 'userInfoLink', '#_desktop_user_info', '.ps-customersignin'],
            ['Home', 'homePageSection', '#content.page-home', '#content.page-content--home'],
            ['Home', 'allProductsLink', '#content section.featured-products:nth-of-type(1) .all-product-link', '.ps-featuredproducts .module-products__buttons a'],
            ['Home', 'featuredProduct', 'section.featured-products article', '.ps-featuredproducts article'],
            ['Login', 'logoutLink', '#_desktop_user_info .user-info a[href*="mylogout"]', '.ps-customersignin a[href*="mylogout"]'],
            ['Product', 'addToCartButton', '.add-to-cart', '.product__add-to-cart-button'],
            ['Category', 'productArticleLink', '#js-product-list .products article:nth-child(${index}) a.product-miniature__link', '#js-product-list .products article:nth-child(${index}) a.product-miniature__title'],
        ];
    }

    /** @dataProvider versions */
    public function testEachHummingbirdGetsItsOwnSelector(string $page, string $key, string $on90, string $on92): void
    {
        $this->assertSame($on90, $this->make($page, '9.0.0')->selectors[$key], '9.0.0');
        $this->assertSame($on92, $this->make($page, '9.2.0')->selectors[$key], '9.2.0');
    }

    public function testSelectorsThatDidNotChangeAreSharedByBothVersions(): void
    {
        $this->assertSame(
            $this->make('Listing', '9.2.0')->selectors['productAddToWishlist'],
            $this->make('Listing', '9.0.0')->selectors['productAddToWishlist']
        );
        $this->assertSame('.email-subscription input[name="email"]', $this->make('Home', '9.0.0')->selectors['newsletterEmail']);
    }
}
