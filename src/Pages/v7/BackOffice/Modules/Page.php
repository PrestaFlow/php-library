<?php

namespace PrestaFlow\Library\Pages\v7\BackOffice\Modules;

use PrestaFlow\Library\Pages\v9\BackOffice\Modules\Page as V9Page;

/**
 * Module Manager, PrestaShop 1.7.
 *
 * The cards carry the same data attributes as in PrestaShop 9; only the
 * search differs. #module-search-bar is turned into a tag input by the
 * jquery.pstagger plugin: the original field is hidden, the visible one is
 * .pstaggerAddTagInput, and the list is filtered when that input is
 * validated (Enter or focus out). The search button has no handler.
 *
 * The cards have no data-installed attribute: this "Modules" tab only lists
 * INSTALLED modules (uninstalled ones are not rendered at all), so a card
 * on it is the proof of installation. A module that is not installed is
 * therefore not listed either, and install() cannot reach it from here.
 */
class Page extends V9Page
{
    public function isInstalled(string $name): bool
    {
        return $this->isListed($name);
    }

    public function defineSelectors()
    {
        return array_merge(parent::defineSelectors(), [
            'searchInput' => '.pstaggerAddTagInput',
        ]);
    }

    public function searchModule(string $name): void
    {
        $card = $this->moduleCardSelector($name);
        $this->elementIsVisible($this->getSelector('searchInput'), 10000);
        $this->getPage()->evaluate(self::searchScript($this->getSelector('searchInput'), $name));
        $this->elementIsVisible($card, 5000);
    }

    /**
     * Fill the tag input and let pstagger validate it: focusout turns the
     * value into the only tag, replacing any earlier search.
     */
    public static function searchScript(string $inputSelector, string $name): string
    {
        return sprintf(
            '(function(sel,name){var i=window.jQuery&&window.jQuery(sel);if(!i||!i.length)return false;'
            . 'i.val(name);i.trigger("focusout");return true;})(%s,%s)',
            json_encode($inputSelector),
            json_encode($name)
        );
    }
}
