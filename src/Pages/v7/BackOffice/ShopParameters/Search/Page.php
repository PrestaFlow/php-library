<?php

namespace PrestaFlow\Library\Pages\v7\BackOffice\ShopParameters\Search;

use PrestaFlow\Library\Pages\v9\BackOffice\ShopParameters\Search\Page as V9Page;

/**
 * Shop Parameters > Search, PrestaShop 1.7.
 *
 * The aliases are a legacy list (AdminSearchConf, table "alias") on the
 * Search page itself, with no Aliases tab: ONE ROW PER ALIAS, so adding or
 * removing an alias never touches the merchant's other aliases, even those of
 * the same term.
 *
 * - Add: the "Add new alias" header link (token included), fields alias and
 *   search. PrestaShop 1.7 stores the term as typed; it is saved normalized
 *   (lowercase, no accents), as PrestaShop 9 does, so findTermOf() returns the
 *   same value on both versions.
 * - Remove: the row's delete action is a confirm_link(...) call; its URL is
 *   read from the onclick and followed, instead of a click that would open a
 *   JS confirm().
 * - The list is filtered on the alias, then the filter is reset: legacy list
 *   filters are stored in the employee's cookie and must not stay behind.
 */
class Page extends V9Page
{
    public function defineSelectors()
    {
        return array_merge(parent::defineSelectors(), [
            'grid' => '#table-alias',
            'gridRow' => '#table-alias tbody tr',
            'gridFilter' => 'input[name="aliasFilter_${column}"]',
            'gridFilterButton' => '#submitFilterButtonalias',
            'gridResetButton' => 'button[name="submitResetalias"]',
            'addLink' => '#page-header-desc-alias-new_alias',
            'formAlias' => '#alias',
            'formSearchTerm' => '#search',
            'formSaveButton' => 'button[name="submitAddalias"]',
        ]);
    }

    public function goTo(): void
    {
        $this->goToSubMenu($this->parentMenuSelector, $this->menuSelector);
        $this->waitVisible($this->getSelector('grid'), 10000, 'Liste des alias introuvable');
    }

    public function findTermOf(string $alias): ?string
    {
        $alias = self::validateAlias($alias);
        $row = $this->rowOf($alias);

        return $row['search'] ?? null;
    }

    public function addAlias(string $alias, string $searchTerm): bool
    {
        $alias = self::validateAlias($alias);

        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.href:null;})()',
            json_encode($this->getSelector('addLink'))
        ))->getReturnValue();
        if (!is_string($href) || $href === '') {
            throw new \RuntimeException('Lien « Ajouter un alias » introuvable');
        }

        $this->goToUrl($href);
        $this->waitVisible($this->getSelector('formAlias'), 10000, 'Formulaire d\'alias introuvable');
        $this->setValue($this->getSelector('formAlias'), $alias);
        $this->setValue($this->getSelector('formSearchTerm'), self::normalizeTerm($searchTerm));
        $this->clickAndWaitReload($this->getSelector('formSaveButton'));

        $this->goTo();

        return $this->hasAlias($alias);
    }

    public function removeAlias(string $alias): bool
    {
        $alias = self::validateAlias($alias);

        // Bounded: a run interrupted twice may have left the alias twice.
        for ($i = 0; $i < 5; $i++) {
            $row = $this->rowOf($alias);
            if ($row === null) {
                break;
            }

            $url = self::confirmLinkUrl($row['deleteOnclick']);
            if ($url === null) {
                throw new \RuntimeException(sprintf('Lien de suppression de l\'alias %s introuvable', $alias));
            }
            $this->goToUrl(self::resolveAdminUrl((string) $this->getGlobals()['BO']['URL'], $url));
            $this->goTo();
        }

        return $this->elementIsVisible($this->getSelector('grid'), 5000) && !$this->hasAlias($alias);
    }

    /**
     * The row of $alias (filter, read, reset).
     *
     * @return array{alias: string, search: string, deleteOnclick: string}|null
     */
    private function rowOf(string $alias): ?array
    {
        $this->setValue($this->getSelector('gridFilter', ['column' => 'alias']), $alias);
        $this->clickAndWaitReload($this->getSelector('gridFilterButton'));
        $this->waitVisible($this->getSelector('grid'), 10000, 'Liste des alias introuvable');

        $found = null;
        foreach ($this->readRows() as $row) {
            if (mb_strtolower($row['alias']) === $alias) {
                $found = $row;
                break;
            }
        }

        if ($this->elementIsVisible($this->getSelector('gridResetButton'), 500)) {
            $this->clickAndWaitReload($this->getSelector('gridResetButton'));
            $this->waitVisible($this->getSelector('grid'), 10000, 'Liste des alias introuvable');
        }

        return $found;
    }

    /** @return list<array{alias: string, search: string, deleteOnclick: string}> */
    private function readRows(): array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel){return JSON.stringify([].slice.call(document.querySelectorAll(sel)).map(function(tr){'
            . 'var cells=[].slice.call(tr.querySelectorAll("td")).filter(function(td){'
            . 'return !td.querySelector("input[type=checkbox], .btn-group, a.delete, a.edit") && !td.querySelector("a.list-action-enable");});'
            . 'var d=tr.querySelector("a.delete");'
            . 'if(cells.length<2||!d)return null;'
            . 'return {alias:cells[0].textContent.trim(),search:cells[1].textContent.trim(),deleteOnclick:d.getAttribute("onclick")||""};'
            . '}).filter(Boolean));})(%s)',
            json_encode($this->getSelector('gridRow'))
        ))->getReturnValue();

        $rows = is_string($json) ? json_decode($json, true) : null;

        return is_array($rows) ? self::rowsFromList($rows) : [];
    }

    /**
     * @param array<mixed> $rows
     * @return list<array{alias: string, search: string, deleteOnclick: string}>
     */
    public static function rowsFromList(array $rows): array
    {
        $clean = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['alias'], $row['search'])) {
                continue;
            }
            $clean[] = [
                'alias' => trim((string) $row['alias']),
                'search' => trim((string) $row['search']),
                'deleteOnclick' => (string) ($row['deleteOnclick'] ?? ''),
            ];
        }

        return $clean;
    }
}
