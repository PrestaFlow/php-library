<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\ShopParameters\Search;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Shop Parameters > Search > Aliases.
 *
 * PrestaShop 9 groups aliases by search term: one grid row per term, and a
 * form that posts the term's WHOLE collection of aliases. Hence:
 * - adding an alias to a term that already has some goes through that term's
 *   edit form, so the merchant's other aliases are posted back untouched;
 * - removing an alias removes that entry only, and the row itself only when
 *   it was the term's last alias.
 *
 * The grid is filtered on the alias to find its row, then the filter is reset:
 * grid filters are stored for the employee, and must not stay behind.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Search';
    public string $menuSelector = '#subtab-AdminParentSearchConf';
    public string $parentMenuSelector = '#subtab-ShopParameters';

    public function defineSelectors()
    {
        return [
            'aliasesTab' => '#subtab-AdminAliases',
            'grid' => '#alias_grid_table',
            'gridRow' => '#alias_grid_table tbody tr',
            'gridFilter' => '#alias_${column}',
            'gridFilterButton' => '#alias_grid_table .grid-search-button',
            'gridResetButton' => '#alias_grid_table .js-reset-search',
            'addLink' => '#page-header-desc-configuration-add',
            'formSearchTerm' => '#search_term_search',
            'formAliasInput' => 'input[name^="search_term[aliases]"][name$="[alias]"]',
            'formAddAliasButton' => '.js-btn-add-alias',
            'formSaveButton' => '#save-button',
            'confirmModalSubmit' => '.modal.show .btn-confirm-submit',
        ];
    }

    public static function validateAlias(string $alias): string
    {
        $alias = strtolower(trim($alias));
        if (!preg_match('/^[a-z0-9]+$/', $alias)) {
            throw new \InvalidArgumentException(sprintf('Alias de recherche invalide (lettres et chiffres seulement) : %s', $alias));
        }

        return $alias;
    }

    /** @return list<string> */
    public static function splitAliases(string $cell): array
    {
        $aliases = array_map(
            static fn (string $alias): string => mb_strtolower(trim($alias)),
            explode(',', $cell)
        );

        return array_values(array_filter($aliases, static fn (string $alias): bool => $alias !== ''));
    }

    /**
     * A search term as PrestaShop stores it: lowercase, without accents
     * ("Imprimé" is saved as "imprime"). Without the intl extension, accents
     * are kept.
     */
    public static function normalizeTerm(string $term): string
    {
        $term = mb_strtolower(trim($term));
        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($term, \Normalizer::FORM_D);
            if (is_string($decomposed)) {
                $term = (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
            }
        }

        return $term;
    }

    public static function sameTerm(string $a, string $b): bool
    {
        return self::normalizeTerm($a) === self::normalizeTerm($b);
    }

    public function goTo(): void
    {
        $this->goToSubMenu($this->parentMenuSelector, $this->menuSelector);
        $this->waitForPageLoaded();
        $this->clickAndWaitReload($this->getSelector('aliasesTab'));
        $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des alias introuvable');
    }

    /** The search term the alias points to, null when no row carries it. */
    public function findTermOf(string $alias): ?string
    {
        $row = $this->rowOfAlias(self::validateAlias($alias), keepFilter: false);

        return $row['search'] ?? null;
    }

    public function hasAlias(string $alias): bool
    {
        return $this->findTermOf($alias) !== null;
    }

    /**
     * Make $alias an active alias of $searchTerm, keeping the term's other
     * aliases. True when the grid then lists it.
     */
    public function addAlias(string $alias, string $searchTerm): bool
    {
        $alias = self::validateAlias($alias);

        $row = $this->rowOfTerm($searchTerm);
        if ($row !== null) {
            $this->goToUrl($row['edit']);
            $this->waitVisible($this->getSelector('formSearchTerm'), 10000, 'Formulaire d\'alias introuvable');
            $this->click($this->getSelector('formAddAliasButton'));
        } else {
            $this->goToUrl($this->readHref($this->getSelector('addLink')));
            $this->waitVisible($this->getSelector('formSearchTerm'), 10000, 'Formulaire d\'alias introuvable');
            $this->setValue($this->getSelector('formSearchTerm'), $searchTerm);
        }

        $this->fillLastAlias($alias);
        $this->clickAndWaitReload($this->getSelector('formSaveButton'));

        $this->goTo();

        return $this->hasAlias($alias);
    }

    /**
     * Remove $alias only. A no-op (true) when no term carries it. True when
     * the grid no longer lists it.
     */
    public function removeAlias(string $alias): bool
    {
        $alias = self::validateAlias($alias);

        $row = $this->rowOfAlias($alias, keepFilter: true);
        if ($row === null) {
            return true;
        }

        if (count($row['aliases']) <= 1) {
            // The term's last alias: the form cannot post an empty
            // collection, the row is deleted from the (still filtered) grid.
            $this->getPage()->evaluate(sprintf(
                '(function(sel){var r=[].slice.call(document.querySelectorAll(sel)).find(function(tr){'
                . 'var c=tr.querySelector("td.column-search");return c&&c.textContent.trim()===%s;});'
                . 'var a=r&&r.querySelector("a.grid-delete-row-link");if(a){a.click();}})(%s)',
                json_encode($row['search']),
                json_encode($this->getSelector('gridRow'))
            ));
            $this->waitVisible($this->getSelector('confirmModalSubmit'), 5000, 'Confirmation de suppression introuvable');
            $this->clickAndWaitReload($this->getSelector('confirmModalSubmit'));
        } else {
            $this->resetGridFilters();
            $this->goToUrl($row['edit']);
            $this->waitVisible($this->getSelector('formSearchTerm'), 10000, 'Formulaire d\'alias introuvable');
            $this->getPage()->evaluate(sprintf(
                '(function(sel,alias){var i=[].slice.call(document.querySelectorAll(sel)).find(function(e){'
                . 'return e.value.trim().toLowerCase()===alias;});if(!i)return;var n=i;'
                . 'while(n&&!(n.querySelector&&n.querySelector(".js-btn-delete-alias"))){n=n.parentElement;}'
                . 'var b=n&&n.querySelector(".js-btn-delete-alias");if(b){b.click();}})(%s,%s)',
                json_encode($this->getSelector('formAliasInput')),
                json_encode($alias)
            ));
            $this->clickAndWaitReload($this->getSelector('formSaveButton'));
        }

        $this->goTo();
        $this->resetGridFilters();

        return !$this->hasAlias($alias);
    }

    /** @return array{search: string, aliases: list<string>, edit: string}|null */
    private function rowOfAlias(string $alias, bool $keepFilter): ?array
    {
        $this->filterGrid('alias', $alias);
        $row = null;
        foreach ($this->readRows() as $candidate) {
            if (in_array($alias, $candidate['aliases'], true)) {
                $row = $candidate;
                break;
            }
        }
        if (!$keepFilter || $row === null) {
            $this->resetGridFilters();
        }

        return $row;
    }

    /** @return array{search: string, aliases: list<string>, edit: string}|null */
    private function rowOfTerm(string $searchTerm): ?array
    {
        $this->filterGrid('search', self::normalizeTerm($searchTerm));
        $row = null;
        foreach ($this->readRows() as $candidate) {
            if (self::sameTerm($candidate['search'], $searchTerm)) {
                $row = $candidate;
                break;
            }
        }
        $this->resetGridFilters();

        return $row;
    }

    private function filterGrid(string $column, string $value): void
    {
        $this->setValue($this->getSelector('gridFilter', ['column' => $column]), $value);
        $this->clickAndWaitReload($this->getSelector('gridFilterButton'));
        $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des alias introuvable');
    }

    private function resetGridFilters(): void
    {
        if ($this->elementIsVisible($this->getSelector('gridResetButton'), 500)) {
            $this->clickAndWaitReload($this->getSelector('gridResetButton'));
            $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des alias introuvable');
        }
    }

    /** @return list<array{search: string, aliases: list<string>, edit: string}> */
    private function readRows(): array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(tr){'
            . 'var s=tr.querySelector("td.column-search"),e=tr.querySelector("a.grid-edit-row-link");'
            . 'if(!s||!e)return null;'
            . 'return {search:s.textContent.trim(),'
            . 'aliases:[].slice.call(tr.querySelectorAll("td.column-aliases span")).map(function(x){return x.textContent;}).join(","),'
            . 'edit:e.href};}).filter(Boolean));})(%s)',
            json_encode($this->getSelector('gridRow'))
        ))->getReturnValue();

        $rows = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($rows)) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'search' => (string) $row['search'],
            'aliases' => self::splitAliases((string) $row['aliases']),
            'edit' => (string) $row['edit'],
        ], $rows);
    }

    private function readHref(string $selector): string
    {
        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.href:null;})()',
            json_encode($selector)
        ))->getReturnValue();
        if (!is_string($href) || $href === '') {
            throw new \RuntimeException(sprintf('Lien introuvable : %s', $selector));
        }

        return $href;
    }

    /** Fill the last alias entry of the form, and make it active. */
    private function fillLastAlias(string $alias): void
    {
        $this->getPage()->evaluate(sprintf(
            '(function(sel,alias){var all=document.querySelectorAll(sel);var i=all[all.length-1];if(!i)return;'
            . 'i.value=alias;i.dispatchEvent(new Event("input",{bubbles:true}));i.dispatchEvent(new Event("change",{bubbles:true}));'
            . 'var on=document.getElementById(i.id.replace(/_alias$/,"_active_1"));'
            . 'if(on){on.checked=true;on.dispatchEvent(new Event("change",{bubbles:true}));}})(%s,%s)',
            json_encode($this->getSelector('formAliasInput')),
            json_encode($alias)
        ));
    }
}
