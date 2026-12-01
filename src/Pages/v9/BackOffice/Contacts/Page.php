<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Contacts;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Shop Parameters > Contact > Contacts (Symfony grid in PrestaShop 9).
 *
 * Every contact is a subject of the front office contact form; with "Save
 * messages" on, what is sent with it becomes a Customer Service thread.
 *
 * The grid is filtered on the title to find a row, then the filter is reset:
 * grid filters are stored for the employee and must not stay behind.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Contacts';
    public string $menuSelector = '#subtab-AdminParentStores';
    public string $parentMenuSelector = '#subtab-ShopParameters';

    public function defineSelectors()
    {
        return [
            'grid' => '#contact_grid_table',
            'gridRow' => '#contact_grid_table tbody tr',
            'nameFilter' => '#contact_name',
            'gridFilterButton' => '#contact_grid_table .grid-search-button',
            'gridResetButton' => '#contact_grid_table .js-reset-search',
            'addLink' => '#page-header-desc-configuration-add',
            'formTitleInputs' => 'input[name^="contact[title]"]',
            'formMessagesSavingOn' => '#contact_is_messages_saving_enabled_1',
            'formSaveButton' => '#save-button',
            'confirmModalSubmit' => '.modal.show .btn-confirm-submit',
            // Row delete link, inside its row. PrestaShop 1.7 derives the
            // class from the TRANSLATED action name ("grid-supprimer-row-link"
            // in French): the delete route in data-url is the stable part.
            'rowDeleteLink' => 'a.grid-delete-row-link, a.js-submit-row-action[data-url*="/delete"]',
        ];
    }

    public static function sameTitle(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    public function goTo(): void
    {
        $this->goToSubMenu($this->parentMenuSelector, $this->menuSelector);
        $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des contacts introuvable');
    }

    public function hasContact(string $title): bool
    {
        $this->filterByTitle($title);
        $found = $this->rowIndexOf($title) !== null;
        $this->resetGridFilters();

        return $found;
    }

    /**
     * Create the contact $title, in every language, with "Save messages" on
     * and no e-mail (nothing is mailed). True when the grid then lists it.
     */
    public function addContact(string $title): bool
    {
        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.href:null;})()',
            json_encode($this->getSelector('addLink'))
        ))->getReturnValue();
        if (!is_string($href) || $href === '') {
            throw new \RuntimeException('Lien « Ajouter un contact » introuvable');
        }

        $this->goToUrl($href);
        $this->waitVisible($this->getSelector('formSaveButton'), 10000, 'Formulaire de contact introuvable');
        $this->getPage()->evaluate(sprintf(
            '(function(sel,title,on){[].slice.call(document.querySelectorAll(sel)).forEach(function(i){'
            . 'i.value=title;i.dispatchEvent(new Event("input",{bubbles:true}));i.dispatchEvent(new Event("change",{bubbles:true}));});'
            . 'var s=document.querySelector(on);if(s){s.checked=true;s.dispatchEvent(new Event("change",{bubbles:true}));}})(%s,%s,%s)',
            json_encode($this->getSelector('formTitleInputs')),
            json_encode($title),
            json_encode($this->getSelector('formMessagesSavingOn'))
        ));
        $this->clickAndWaitReload($this->getSelector('formSaveButton'));

        $this->goTo();

        return $this->hasContact($title);
    }

    /**
     * Delete the contact $title, every duplicate of it (bounded). A no-op
     * (true) when there is none; true when the grid is on the page and no
     * longer lists it.
     */
    public function deleteContact(string $title): bool
    {
        for ($i = 0; $i < 5; $i++) {
            $this->filterByTitle($title);
            $index = $this->rowIndexOf($title);
            if ($index === null) {
                break;
            }

            $this->clickRowDelete($index);

            $this->goTo();
        }

        $this->resetGridFilters();

        // An absent grid proves nothing: it must be there to show no contact.
        return $this->elementIsVisible($this->getSelector('grid'), 5000) && !$this->hasContact($title);
    }

    /** Click the delete action of the grid row $index and confirm it. */
    protected function clickRowDelete(int $index): void
    {
        $this->getPage()->evaluate(sprintf(
            '(function(sel,i,del){var r=document.querySelectorAll(sel)[i];var a=r&&r.querySelector(del);if(a){a.click();}})(%s,%d,%s)',
            json_encode($this->getSelector('gridRow')),
            $index,
            json_encode($this->getSelector('rowDeleteLink'))
        ));
        $this->waitVisible($this->getSelector('confirmModalSubmit'), 5000, 'Confirmation de suppression introuvable');
        $this->clickAndWaitReload($this->getSelector('confirmModalSubmit'));
    }

    private function filterByTitle(string $title): void
    {
        $this->setValue($this->getSelector('nameFilter'), $title);
        $this->clickAndWaitReload($this->getSelector('gridFilterButton'));
        $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des contacts introuvable');
        $this->waitFilterValue($title);
    }

    private function resetGridFilters(): void
    {
        if ($this->elementIsVisible($this->getSelector('gridResetButton'), 500)) {
            $this->clickAndWaitReload($this->getSelector('gridResetButton'));
            $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des contacts introuvable');
            $this->waitFilterValue('');
        }
    }

    /** Wait for the reloaded grid: its name filter holds $value (not the old page's). */
    private function waitFilterValue(string $value): void
    {
        $this->waitForJsCondition(sprintf(
            '(function(){var e=document.querySelector(%s);return !!e&&e.value===%s;})()',
            json_encode($this->getSelector('nameFilter')),
            json_encode($value)
        ), 10000);
    }

    private function rowIndexOf(string $title): ?int
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(tr){'
            . 'var c=tr.querySelector("td.column-name");return c?c.textContent:null;}));})(%s)',
            json_encode($this->getSelector('gridRow'))
        ))->getReturnValue();

        foreach ((array) (is_string($json) ? json_decode($json, true) : []) as $i => $name) {
            if (is_string($name) && self::sameTitle($name, $title)) {
                return (int) $i;
            }
        }

        return null;
    }
}
