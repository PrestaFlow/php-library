<?php

namespace PrestaFlow\Library\Pages\v8\BackOffice\Modules;

use PrestaFlow\Library\Pages\v9\BackOffice\Modules\Page as V9Page;

/**
 * Module Manager of PrestaShop 8.
 *
 * Same cards as PrestaShop 9, but the manager's script keeps only the first
 * six cards of each category in the page ("See more" brings the others back)
 * — PrestaShop 9 dropped that folding. A module further down its category is
 * therefore NOT in the DOM until the list is filtered, so the search has to
 * really run.
 *
 * The search box is a "pstagger" widget: it hides #module-search-bar behind
 * its own input and only filters when that input receives Enter (keypress,
 * keyCode 13). Typed keys and a click on the search button do not reach it,
 * so the tag is added through the page's jQuery, the way the widget listens.
 */
class Page extends V9Page
{
    public function defineSelectors()
    {
        return array_merge(parent::defineSelectors(), [
            'searchTagInput' => '.pstaggerAddTagInput',
        ]);
    }

    public function searchModule(string $name): void
    {
        $card = $this->moduleCardSelector($name);
        $this->elementIsVisible($this->getSelector('searchTagInput'), 5000);

        $this->getPage()->evaluate(sprintf(
            '(function(){var $=window.jQuery;if(!$){return;}var i=$(%s).first();'
            . 'i.val(%s);i.trigger($.Event("keypress",{keyCode:13,which:13}));})()',
            json_encode($this->getSelector('searchTagInput')),
            json_encode($name)
        ));

        $this->elementIsVisible($card, 5000);
    }
}
