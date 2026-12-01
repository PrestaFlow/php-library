<?php

namespace PrestaFlow\Library\Pages\v9\FrontOffice\Home;

use PrestaFlow\Library\Pages\Common\FrontOffice\Page as BasePage;

class Page extends BasePage
{
    public function defineSelectors()
    {
        return [
            'homePageSection' => '#content.page-home',
            'maintenanceBlock' => '#content.page-maintenance',
            'desktopLogo' => '#_desktop_logo',
            'allProductsLink' => '#content section.featured-products:nth-of-type(1) .all-product-link',
            'customText' => '#custom-text',
            'featuredProduct' => 'section.featured-products[data-type="popularproducts"] article',
            'slide' => '.carousel-item',
            'slideTitle' => '.caption h2',
        ];
    }

    /**
     * Whether the home page rendered its own content section.
     *
     * Distinct from "the request returned 200": a maintenance page, an error
     * page and a redirect to another shop all answer 200 too.
     */
    public function isDisplayed(): bool
    {
        return $this->elementIsVisible($this->getSelector('homePageSection'), 5000);
    }

    /**
     * Open the "all products" listing linked from the featured products block.
     * A shop without that block (module off, other theme) gets the first
     * listing discoverListingUrls() finds instead: a menu category, the
     * sitemap's, then the root category.
     */
    public function goToAllProducts()
    {
        $this->goToPage('home');

        $url = $this->getAllProductsUrl() ?? ($this->discoverListingUrls()[0] ?? null);
        if ($url === null) {
            return;
        }

        $this->getPage()->navigate($url)->waitForNavigation();
    }

    /** href of the featured products' "all products" link, null without one. */
    public function getAllProductsUrl(): ?string
    {
        try {
            $elem = $this->getPage()->dom()->querySelector($this->selector('allProductsLink'));
            $url = $elem?->getAttribute('href');
        } catch (\Throwable) {
            return null;
        }

        return is_string($url) && $url !== '' ? $url : null;
    }

    /** Text of the ps_customtext block, null when the home has none. */
    public function getCustomText(): ?string
    {
        $text = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.textContent:null;})()',
            json_encode($this->getSelector('customText'))
        ))->getReturnValue();

        return is_string($text) ? trim((string) preg_replace('/\s+/u', ' ', $text)) : null;
    }

    /** Product miniatures of the ps_featuredproducts block (0 without the block). */
    public function countFeaturedProducts(): int
    {
        return (int) $this->getPage()->evaluate(sprintf(
            'document.querySelectorAll(%s).length',
            json_encode($this->getSelector('featuredProduct'))
        ))->getReturnValue();
    }

    /**
     * Title of every slide of the home slider, in order ('' for a slide
     * without title). textContent, not the visible text: the carousel hides
     * every slide but the current one.
     *
     * @return list<string>
     */
    public function getSlideTitles(): array
    {
        $titles = $this->getPage()->evaluate(sprintf(
            '(function(){return Array.prototype.map.call(document.querySelectorAll(%s),function(s){'
            . 'var t=s.querySelector(%s);return t?t.textContent.trim():"";});})()',
            json_encode($this->getSelector('slide')),
            json_encode($this->getSelector('slideTitle'))
        ))->getReturnValue();

        return is_array($titles) ? array_values(array_map('strval', $titles)) : [];
    }

    /** One product fewer than shown, so the change is visible; null below 2. */
    public static function pickTargetCount(int $shown): ?int
    {
        return $shown >= 2 ? $shown - 1 : null;
    }
}
