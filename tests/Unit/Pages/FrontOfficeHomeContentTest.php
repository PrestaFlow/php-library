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
        $this->assertSame('.carousel-item', $page->selectors['slide']);
        $this->assertSame('.caption h2', $page->selectors['slideTitle']);
        foreach (['getCustomText', 'countFeaturedProducts', 'getSlideTitles'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
    }

    /**
     * Classic reuses section.featured-products for new products, best sellers
     * and specials: only data-type="popularproducts" is ps_featuredproducts.
     * Hummingbird selectors are covered by HummingbirdVersionsTest.
     */
    public function testClassicCountsOnlyTheFeaturedProductsBlock(): void
    {
        $this->assertSame(
            'section.featured-products[data-type="popularproducts"] article',
            $this->make('classic')->selectors['featuredProduct']
        );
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
