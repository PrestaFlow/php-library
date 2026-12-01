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
        $this->assertSame('input[name="searched_email"]', $page->selectors['emailFilter']);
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
}
