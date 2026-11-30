<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\Blockwishlist;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Back-office screens of the blockwishlist module (Configuration, Statistics).
 *
 * Reached through Modules\Page::openConfiguration('blockwishlist'): the
 * module's getContent() redirects to its Symfony route. The Statistics tab
 * is followed through its header tab link, which carries the token.
 *
 * Statistics are cached by the module; refreshStatistics() clears that cache
 * (the "Refresh" button) before reading. The grid read is the one in the tab
 * active on load (data-tab="1"); on an empty shop it only holds a
 * "No records found" row, hence an empty list.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Wishlist';

    public function defineSelectors()
    {
        return [
            'statisticsTab' => '#subtab-WishlistStatisticsAdminController',
            'refreshButton' => '.wishlist-stats .js-refresh',
            'statisticsGrid' => '.wishlist-stats',
            'statisticsProductName' => '.wishlist-tab.active td.column-name',
        ];
    }

    public function openStatisticsTab(): void
    {
        $this->goToMenu($this->getSelector('statisticsTab'));
        $this->elementIsVisible($this->getSelector('statisticsGrid'), 5000);
    }

    public function refreshStatistics(): void
    {
        $this->click($this->getSelector('refreshButton'));
        $this->waitForPageReload();
        $this->elementIsVisible($this->getSelector('statisticsGrid'), 5000);
    }

    /** @return string[] product names listed in the active statistics grid */
    public function getStatisticsProducts(): array
    {
        $names = $this->getPage()->evaluate(sprintf(
            'Array.from(document.querySelectorAll(%s)).map(function(e){return e.textContent;})',
            json_encode($this->getSelector('statisticsProductName'))
        ))->getReturnValue();

        return self::normalizeNames(is_array($names) ? $names : []);
    }

    /** @param array<mixed> $names */
    public static function normalizeNames(array $names): array
    {
        $clean = array_map(
            static fn ($name) => trim((string) preg_replace('/\s+/', ' ', (string) $name)),
            $names
        );

        return array_values(array_filter($clean, static fn (string $name) => $name !== ''));
    }
}
