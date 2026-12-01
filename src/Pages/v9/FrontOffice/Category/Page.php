<?php

namespace PrestaFlow\Library\Pages\v9\FrontOffice\Category;

use PrestaFlow\Library\Exceptions\SkipTestException;
use PrestaFlow\Library\Pages\v9\FrontOffice\Listing\Page as BasePage;

/**
 * A category page, and the filters ps_facetedsearch adds to it.
 *
 * Classic and Hummingbird share the parts read here: every filter value is an
 * input carrying data-search-url inside a section.facet, its .facet-label ends
 * with "(n)" when the module shows product counts, active filters are
 * a.js-search-link in #js-active-search-filters, and the counter sits in
 * .total-products. Labels are translated: values are compared by what the
 * page shows, never by a hardcoded name. Price sliders are not read.
 */
class Page extends BasePage
{
    public string $url = '{index}-category';

    public const NO_PURCHASABLE_ON_LISTING = 'No product of this category can be added to the cart as it is.';

    public const NO_FACETED_CATEGORY = 'No category of this shop shows filters (is ps_facetedsearch hooked on the left column?): set PRESTAFLOW_CATEGORY to a category that does.';

    public const NO_NARROWING_FACET = 'No filter value of this category narrows its list without emptying it: set PRESTAFLOW_CATEGORY to a category with more varied products.';

    public function defineSelectors()
    {
        return [
            ...parent::defineSelectors(),
            'facetValueInput' => 'section.facet input[data-search-url]',
            'activeFilterLink' => '#js-active-search-filters a.js-search-link',
            'clearAllButton' => '.js-search-filters-clear-all',
            'totalProducts' => '#js-product-list-top .total-products',
        ];
    }

    /**
     * Text as a shopper reads it: icon-font glyphs (Material Icons ligatures
     * are Private Use Area characters, e.g. the check mark of a Classic
     * checkbox or the cross of an active filter) removed, spaces collapsed.
     */
    public static function cleanText(string $text): string
    {
        $text = (string) preg_replace('/\p{Co}+/u', '', $text);

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    public static function parseCount(string $label): ?int
    {
        return preg_match('/\((\d+)\)\s*$/u', trim($label), $matches) === 1 ? (int) $matches[1] : null;
    }

    public static function stripCount(string $label): string
    {
        return trim((string) preg_replace('/\s*\(\d+\)\s*$/u', '', trim($label)));
    }

    public static function parseTotal(string $text): ?int
    {
        return preg_match('/\d+/', $text, $matches) === 1 ? (int) $matches[0] : null;
    }

    /**
     * The first value that is not applied yet and narrows the list without
     * emptying it (0 < count < total), null when there is none.
     */
    public static function pickFacetValue(array $values, int $total): ?array
    {
        foreach ($values as $value) {
            $count = $value['count'] ?? null;
            if (empty($value['active']) && is_int($count) && $count > 0 && $count < $total) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Category $categoryId when given, otherwise the first discovered category
     * that lists products AND shows filters. Skips the rest of the suite when
     * there is none.
     */
    public function goToFacetedCategory(mixed $categoryId = null): void
    {
        if ($categoryId !== null && $categoryId !== '') {
            $this->goToCategory($categoryId);
            if (!$this->hasFacets()) {
                throw new SkipTestException(self::NO_FACETED_CATEGORY, skipRemaining: true);
            }

            return;
        }

        foreach ($this->discoverListingUrls(allProducts: false) as $url) {
            try {
                $this->goToUrlInPlace($url);
                $this->waitForPageLoaded();
            } catch (\Throwable) {
                continue;
            }

            if ($this->countProducts() > 0 && $this->hasFacets()) {
                return;
            }
        }

        throw new SkipTestException(self::NO_FACETED_CATEGORY, skipRemaining: true);
    }

    public function hasFacets(): bool
    {
        return $this->elementIsVisible($this->getSelector('facetValueInput'), 3000)
            || $this->countElements($this->getSelector('facetValueInput')) > 0;
    }

    /**
     * Every checkbox or radio filter value, as
     * ['id', 'facet', 'label', 'count' (null without counts), 'url', 'active'].
     */
    public function getFacetValues(): array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(i){'
            . 'var s=i.closest("section.facet");var l=i.closest(".facet-label")||i.parentElement;'
            . 'var t=s?(s.getAttribute("data-name")||((s.querySelector(".facet-title,.accordion-button")||{}).textContent)||""):"";'
            . 'return {id:i.id,facet:t.replace(/\s+/g," ").trim(),text:(l?l.textContent:"").replace(/\s+/g," ").trim(),'
            . 'url:i.getAttribute("data-search-url"),active:!!i.checked};}));})(%s)',
            json_encode($this->getSelector('facetValueInput'))
        ))->getReturnValue();

        $values = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($values)) {
            return [];
        }

        return array_map(static fn (array $value): array => [
            'id' => (string) $value['id'],
            'facet' => (string) $value['facet'],
            'label' => self::stripCount(self::cleanText((string) $value['text'])),
            'count' => self::parseCount(self::cleanText((string) $value['text'])),
            'url' => (string) $value['url'],
            'active' => (bool) $value['active'],
        ], $values);
    }

    public function hasQuantities(): bool
    {
        foreach ($this->getFacetValues() as $value) {
            if ($value['count'] !== null) {
                return true;
            }
        }

        return false;
    }

    /** pickFacetValue() on this page, or a skip of the rest of the suite. */
    public function pickNarrowingFacetValue(): array
    {
        $value = self::pickFacetValue($this->getFacetValues(), $this->getTotalProducts());
        if ($value === null) {
            throw new SkipTestException(self::NO_NARROWING_FACET, skipRemaining: true);
        }

        return $value;
    }

    /**
     * Tick a filter value as a shopper does. The theme's JavaScript reloads
     * the list and pushes the filters to the URL (q=): true once both the URL
     * and the active filters show it.
     */
    public function applyFacetValue(array $value): bool
    {
        $this->getPage()->evaluate(sprintf(
            '(function(){var i=document.getElementById(%s);if(i){i.click();}})()',
            json_encode((string) ($value['id'] ?? ''))
        ));

        return $this->waitForJsCondition(sprintf(
            'location.search.indexOf("q=")>=0 && document.querySelectorAll(%s).length>0',
            json_encode($this->getSelector('activeFilterLink'))
        ), 15000);
    }

    /** Labels of the active filters ("Couleur : Blanc"), as the page shows them. */
    public function getActiveFilters(): array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(a){'
            . 'var li=a.closest("li")||a;return li.textContent.replace(/\s+/g," ").trim();}));})(%s)',
            json_encode($this->getSelector('activeFilterLink'))
        ))->getReturnValue();

        $labels = is_string($json) ? json_decode($json, true) : null;

        return is_array($labels)
            ? array_values(array_map([self::class, 'cleanText'], array_filter($labels, 'is_string')))
            : [];
    }

    /** "Clear all": true once the URL and the page carry no filter. */
    public function clearAllFilters(): bool
    {
        $this->getPage()->evaluate(sprintf(
            '(function(sel){var b=[].slice.call(document.querySelectorAll(sel));'
            . 'var v=b.find(function(e){return e.offsetParent!==null;})||b[0];if(v){v.click();}})(%s)',
            json_encode($this->getSelector('clearAllButton'))
        ));

        return $this->waitForJsCondition(sprintf(
            'location.search.indexOf("q=")<0 && document.querySelectorAll(%s).length===0',
            json_encode($this->getSelector('activeFilterLink'))
        ), 15000);
    }

    /** Products of the whole (filtered) list, read from the counter above it. */
    public function getTotalProducts(): int
    {
        $text = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.textContent:"";})()',
            json_encode($this->getSelector('totalProducts'))
        ))->getReturnValue();

        return self::parseTotal(is_string($text) ? $text : '') ?? $this->countProducts();
    }

    public function currentUrl(): string
    {
        $href = $this->getPage()->evaluate('location.href')->getReturnValue();

        return is_string($href) ? $href : '';
    }

    private function countElements(string $selector): int
    {
        $count = $this->getPage()->evaluate(sprintf('document.querySelectorAll(%s).length', json_encode($selector)))->getReturnValue();

        return is_int($count) ? $count : 0;
    }
}
