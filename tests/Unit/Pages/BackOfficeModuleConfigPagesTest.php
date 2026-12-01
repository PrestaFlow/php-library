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
