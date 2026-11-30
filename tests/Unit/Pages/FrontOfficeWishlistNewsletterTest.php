<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class FrontOfficeWishlistNewsletterTest extends TestCase
{
    private function make(string $page, string $theme = 'classic'): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\FrontOffice\\' . ($page === '' ? '' : $page . '\\') . 'Page';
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

    public function testWishlistPageExposesItsActions(): void
    {
        $page = $this->make('Wishlist');
        foreach (['goTo', 'openDefaultList', 'getListProducts', 'clearDefaultList'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#wishlist-link', $page->selectors['accountWishlistLink']);
    }

    public function testNewsletterBlockOnClassic(): void
    {
        $page = $this->make('');
        $this->assertTrue(method_exists($page, 'subscribeNewsletter'));
        $this->assertSame('.block_newsletter input[name="email"]', $page->selectors['newsletterEmail']);
        $this->assertSame('.block_newsletter .hidden-xs-down[name="submitNewsletter"]', $page->selectors['newsletterSubmit']);
    }

    public function testNewsletterBlockOnHummingbird(): void
    {
        $page = $this->make('', 'hummingbird');
        $this->assertSame('.email-subscription input[name="email"]', $page->selectors['newsletterEmail']);
        $this->assertSame('.email-subscription [name="submitNewsletter"]', $page->selectors['newsletterSubmit']);
        $this->assertSame('.email-subscription .alert', $page->selectors['newsletterAlert']);
    }

    public function testListingWishlistButtonOnHummingbird(): void
    {
        $page = $this->make('Listing', 'hummingbird');
        $this->assertSame(
            '#js-product-list .products article:nth-child(${index}) .wishlist-button-add',
            $page->selectors['productAddToWishlist']
        );
    }

    public function testListingWishlistButtonStaysClassicByDefault(): void
    {
        $page = $this->make('Listing');
        $this->assertStringContainsString('button.wishlist-button-add', $page->selectors['productAddToWishlist']);
    }
}
