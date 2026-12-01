<?php

namespace PrestaFlow\Library\Pages\v7\BackOffice\Modules\Blockwishlist;

use PrestaFlow\Library\Pages\v9\BackOffice\Modules\Blockwishlist\Page as V9Page;

/**
 * blockwishlist 2.x on PrestaShop 1.7.
 *
 * The Statistics screen has no header tab: PrestaShop 1.7 only renders the
 * header tabs of a level-3 menu entry, and the module's parent tab is hidden.
 * The screen is reached from the Configuration page instead, on the module's
 * sibling route (blockwishlist/configuration → blockwishlist/statistics).
 * On 1.7 the _token of a Symfony admin URL is the employee's token, the same
 * for every route: the one the configuration URL carries is reused as is,
 * never computed.
 */
class Page extends V9Page
{
    public function openStatisticsTab(): void
    {
        $current = (string) $this->getPage()->evaluate('location.href')->getReturnValue();
        $url = self::statisticsUrlFrom($current);
        if ($url === null) {
            throw new \RuntimeException(sprintf('Page de configuration de blockwishlist attendue, pas : %s', $current));
        }

        $this->goToUrl($url);
        $this->elementIsVisible($this->getSelector('statisticsGrid'), 5000);
    }

    /** The Statistics URL next to a Configuration URL (query kept), null otherwise. */
    public static function statisticsUrlFrom(string $configurationUrl): ?string
    {
        $count = 0;
        $url = preg_replace('~/blockwishlist/configuration(?=[/?#]|$)~', '/blockwishlist/statistics', $configurationUrl, 1, $count);

        return $count === 1 ? $url : null;
    }
}
