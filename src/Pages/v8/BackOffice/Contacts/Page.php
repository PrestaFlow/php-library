<?php

namespace PrestaFlow\Library\Pages\v8\BackOffice\Contacts;

use PrestaFlow\Library\Pages\v9\BackOffice\Contacts\Page as V9Page;

class Page extends V9Page
{
    /**
     * PrestaShop 8 differs from 9 on the grid's delete action in two ways:
     * - the link's class is built from the TRANSLATED label
     *   ("grid-supprimer-row-link" in French), so it is found by its role,
     *   `.js-submit-row-action`, the only submit action of a contact row;
     * - without a modal title, the action asks through window.confirm(),
     *   which would block the page: it is answered "yes" beforehand. When a
     *   modal does show up instead, it is confirmed as on PrestaShop 9.
     */
    protected function clickRowDelete(int $index): void
    {
        $this->getPage()->evaluate(sprintf(
            '(function(sel,i){var r=document.querySelectorAll(sel)[i];var a=r&&r.querySelector("a.js-submit-row-action");'
            . 'if(a){window.confirm=function(){return true;};a.click();}})(%s,%d)',
            json_encode($this->getSelector('gridRow')),
            $index
        ));

        if ($this->elementIsVisible($this->getSelector('confirmModalSubmit'), 1500)) {
            $this->clickAndWaitReload($this->getSelector('confirmModalSubmit'));

            return;
        }

        $this->waitForPageReload();
    }
}
