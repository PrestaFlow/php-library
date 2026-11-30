<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\BackOffice\ShopParameters\Search\Page as SearchAliasesPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Search (ps_searchbar): a search alias set by the merchant is understood by
 * the shop's search field.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. a purchasable product is picked, with a word of its name;
 * 3. the alias "pfdemoalias" is removed if an interrupted run left it, and
 *    the header search does not find the product with it;
 * 4. the merchant adds "pfdemoalias" as an alias of that word (Shop
 *    Parameters > Search > Aliases);
 * 5. the header search for "pfdemoalias" now finds the product;
 * 6. the alias is removed, and the search no longer finds it.
 *
 * Re-runnable and harmless: only the suite's own alias is added and removed,
 * the merchant's other aliases of the same word are kept (PrestaShop posts a
 * term's aliases all together, see BackOffice\ShopParameters\Search).
 */
class SearchTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'search'];

    public const ALIAS = 'pfdemoalias';

    public function init()
    {
        $locale = $this->getLocale();

        $this
        ->describe('Search module: an alias set in the back office finds the product')
        ->scenario(EnsureModule::class, ['module' => 'ps_searchbar', 'locale' => $locale]);

        $this->importPage('BackOffice\ShopParameters\Search');
        $this->importPage('FrontOffice\Product');
        $this->importPage('FrontOffice\Search');

        extract($this->pages);

        $searchAlias = function (bool $expectFound) use ($frontOfficeSearchPage) {
            $frontOfficeSearchPage->goToPage('index');
            $frontOfficeSearchPage->requireHeaderSearch();
            $frontOfficeSearchPage->searchFromHeader(self::ALIAS);

            Expect::that($frontOfficeSearchPage->isSearchPage())->equals(true);
            Expect::that($frontOfficeSearchPage->hasResultProduct($this->retrieve('productId')))
                ->equals($expectFound, $expectFound ? 'l\'alias trouve le produit' : 'l\'alias ne trouve pas le produit');
        };

        $this
        ->it('pick a product and a word of its name', function () use ($frontOfficeProductPage, $frontOfficeSearchPage) {
            $frontOfficeProductPage->goToPurchasableProduct();

            $this->store('productId', $frontOfficeProductPage->getProductId());
            $this->store('searchWord', $frontOfficeSearchPage->pickSearchWord($frontOfficeProductPage->getProductName()));

            Expect::that($this->retrieve('productId'))->isGreaterThan(0);
            Expect::that($this->retrieve('searchWord'))->isNotEmpty();
        })
        ->it('start without the alias', function () use ($backOfficeShopParametersSearchPage) {
            $backOfficeShopParametersSearchPage->goToPage('index');
            $backOfficeShopParametersSearchPage->goTo();

            Expect::that($backOfficeShopParametersSearchPage->removeAlias(self::ALIAS))->equals(true);
        })
        ->it('the alias finds nothing yet', fn () => $searchAlias(false))
        ->it('add the alias in Shop Parameters > Search', function () use ($backOfficeShopParametersSearchPage) {
            $backOfficeShopParametersSearchPage->goToPage('index');
            $backOfficeShopParametersSearchPage->goTo();

            Expect::that($backOfficeShopParametersSearchPage->addAlias(self::ALIAS, $this->retrieve('searchWord')))
                ->equals(true, 'alias ' . self::ALIAS . ' présent dans la grille');
            // PrestaShop stores the term lowercase and without accents.
            Expect::that($backOfficeShopParametersSearchPage->findTermOf(self::ALIAS))
                ->equals(SearchAliasesPage::normalizeTerm($this->retrieve('searchWord')));
        })
        ->it('the header search finds the product through the alias', fn () => $searchAlias(true))
        ->it('remove the alias', function () use ($backOfficeShopParametersSearchPage) {
            $backOfficeShopParametersSearchPage->goToPage('index');
            $backOfficeShopParametersSearchPage->goTo();

            Expect::that($backOfficeShopParametersSearchPage->removeAlias(self::ALIAS))->equals(true);
        })
        ->it('the alias finds nothing again', fn () => $searchAlias(false));
    }
}
