<?php

namespace PrestaFlow\Library\Pages\v8\BackOffice\ShopParameters\Search;

use PrestaFlow\Library\Pages\v9\BackOffice\ShopParameters\Search\Page as V9Page;

/**
 * Shop Parameters > Search of PrestaShop 8: the legacy AdminSearchConf page.
 *
 * Unlike PrestaShop 9 (one grid row per search term, see the v9 page), the
 * aliases are a HelperList with ONE ROW PER ALIAS (alias, search term,
 * status), on the Search page itself (no Aliases tab). The add/edit form
 * takes the term's aliases as one comma-separated field, and saving it
 * deletes the term's aliases missing from that field. So:
 * - adding an alias to a term that has some goes through the edit form of
 *   one of its rows, which comes pre-filled with ALL of the term's aliases,
 *   and appends to them;
 * - removing an alias deletes its own row, nothing else.
 *
 * The rows are read from the first page of the list (50 by default), which
 * holds every alias of a shop with a handful of them.
 */
class Page extends V9Page
{
    public function defineSelectors()
    {
        return array_merge(parent::defineSelectors(), [
            'grid' => '#table-alias',
            'gridRow' => '#table-alias tbody tr',
            'addLink' => '#page-header-desc-alias-new_alias',
            'formAlias' => '#alias',
            'formSearch' => '#search',
            'formSaveButton' => 'button[name="submitAddalias"]',
        ]);
    }

    public function goTo(): void
    {
        $this->goToSubMenu($this->parentMenuSelector, $this->menuSelector);
        $this->waitForPageLoaded();
        $this->waitVisible($this->getSelector('grid'), 10000, 'Grille des alias introuvable');
    }

    public function findTermOf(string $alias): ?string
    {
        $alias = self::validateAlias($alias);
        foreach ($this->readAliasRows() as $row) {
            if ($row['alias'] === $alias) {
                return $row['search'];
            }
        }

        return null;
    }

    public function addAlias(string $alias, string $searchTerm): bool
    {
        $alias = self::validateAlias($alias);

        $termRow = null;
        foreach ($this->readAliasRows() as $row) {
            if (self::sameTerm($row['search'], $searchTerm)) {
                $termRow = $row;
                break;
            }
        }

        if ($termRow !== null) {
            $this->goToUrl($termRow['edit']);
            $this->waitVisible($this->getSelector('formAlias'), 10000, 'Formulaire d\'alias introuvable');
            $current = self::splitAliases((string) $this->getInputValue($this->getSelector('formAlias')));
            if (!in_array($alias, $current, true)) {
                $current[] = $alias;
            }
            $this->setValueByJs($this->getSelector('formAlias'), implode(',', $current));
        } else {
            $this->goToUrl($this->absoluteHref($this->getSelector('addLink')));
            $this->waitVisible($this->getSelector('formAlias'), 10000, 'Formulaire d\'alias introuvable');
            $this->setValueByJs($this->getSelector('formAlias'), $alias);
            $this->setValueByJs($this->getSelector('formSearch'), $searchTerm);
        }

        $this->clickAndWaitReload($this->getSelector('formSaveButton'));
        $this->goTo();

        return $this->hasAlias($alias);
    }

    public function removeAlias(string $alias): bool
    {
        $alias = self::validateAlias($alias);

        foreach ($this->readAliasRows() as $row) {
            if ($row['alias'] === $alias && $row['delete'] !== '') {
                // The row's delete link sits behind a JS confirm(): its URL
                // (token included) is followed directly.
                $this->goToUrl($row['delete']);
                $this->waitForPageLoaded();
                $this->goTo();
                break;
            }
        }

        return !$this->hasAlias($alias);
    }

    /** @return list<array{alias: string, search: string, edit: string, delete: string}> */
    private function readAliasRows(): array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(tr){'
            . 'var a=tr.querySelector("td.column-alias"),s=tr.querySelector("td.column-search"),e=tr.querySelector("a.edit"),'
            . 'd=tr.querySelector("a.delete"),m=d&&(d.getAttribute("onclick")||"").match(/\'([^\']*deletealias[^\']*)\'/);'
            . 'if(!a||!s||!e)return null;'
            . 'var t=document.createElement("textarea");t.innerHTML=m?m[1]:"";'
            . 'return {alias:a.textContent.trim().toLowerCase(),search:s.textContent.trim(),edit:e.href,'
            . 'delete:m?new URL(t.value,location.href).href:""};}).filter(Boolean));})(%s)',
            json_encode($this->getSelector('gridRow'))
        ))->getReturnValue();

        $rows = is_string($json) ? json_decode($json, true) : null;

        return is_array($rows) ? $rows : [];
    }

    private function absoluteHref(string $selector): string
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
}
