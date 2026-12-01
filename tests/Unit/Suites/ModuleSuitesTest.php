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
            'search' => ['SearchTest', 'search', 'ps_searchbar'],
            'facetedsearch' => ['FacetedSearchTest', 'facetedsearch', 'ps_facetedsearch'],
            'customtext' => ['CustomTextTest', 'customtext', 'ps_customtext'],
            'featuredproducts' => ['FeaturedProductsTest', 'featuredproducts', 'ps_featuredproducts'],
            'imageslider' => ['ImageSliderTest', 'imageslider', 'ps_imageslider'],
            'productcomments' => ['ProductCommentsTest', 'productcomments', 'productcomments'],
            'contactform' => ['ContactFormTest', 'contactform', 'contactform'],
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
