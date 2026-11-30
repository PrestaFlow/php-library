<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\FacetedSearch;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * ps_facetedsearch configuration, reached through
 * Modules\Page::openConfiguration('ps_facetedsearch').
 *
 * "Show the number of matching products" (PS_LAYERED_SHOW_QTIES) prints
 * "(n)" next to every filter value in the front office. Saving the settings
 * form also invalidates the module's filter block cache, so the front office
 * shows the change on the next page load.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Faceted search';

    public function defineSelectors()
    {
        return [
            'showQuantitiesOn' => '#ps_layered_show_qties_on',
            'showQuantitiesOff' => '#ps_layered_show_qties_off',
            'saveSettingsButton' => 'button[name="submitLayeredSettings"]',
            'successAlert' => '.alert-success',
        ];
    }

    public function isShowQuantities(): bool
    {
        $checked = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.checked:false;})()',
            json_encode($this->getSelector('showQuantitiesOn'))
        ))->getReturnValue();

        return $checked === true;
    }

    public function setShowQuantities(bool $on): void
    {
        $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);if(!e)return;e.checked=true;e.dispatchEvent(new Event("change",{bubbles:true}));})()',
            json_encode($this->getSelector($on ? 'showQuantitiesOn' : 'showQuantitiesOff'))
        ));
    }

    public function save(): bool
    {
        $this->clickAndWaitReload($this->getSelector('saveSettingsButton'));

        return $this->elementIsVisible($this->getSelector('successAlert'), 5000);
    }
}
