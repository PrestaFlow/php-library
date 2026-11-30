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

    public function testIconGlyphsAreNotPartOfTheText(): void
    {
        $class = self::PAGE;
        // Classic: a Material Icons check mark (U+E5CA) before the label,
        // a close cross (U+E14C) after an active filter.
        $this->assertSame('Femmes (1)', $class::cleanText("\u{E5CA} Femmes (1)"));
        $this->assertSame('Catégories : Femmes', $class::cleanText("Catégories\u{00A0}: Femmes \u{E14C}"));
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
