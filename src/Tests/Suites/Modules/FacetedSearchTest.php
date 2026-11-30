<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Library\Utils\Env;

/**
 * Faceted search (ps_facetedsearch): what the merchant sets shows on the
 * category filters, and the filters really narrow the list.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the merchant turns "Show the number of matching products" on;
 * 3. on a category with filters, every value shows its count "(n)";
 * 4. ticking a value narrows the list to exactly n products, shows the
 *    active filter and puts the filters in the URL;
 * 5. "Clear all" brings the whole list back;
 * 6. with the setting off, the counts are gone; the setting is then put
 *    back as it was before the run.
 *
 * The category is PRESTAFLOW_CATEGORY when set, otherwise the first category
 * of the shop that shows filters. Labels are the shop's own (translated):
 * the suite compares counts and what the page shows, never a hardcoded name.
 */
class FacetedSearchTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'facetedsearch'];

    public function init()
    {
        $locale = $this->getLocale();
        $category = Env::get('PRESTAFLOW_CATEGORY', null);

        $this
        ->describe('Faceted search module: product counts set in the back office, filters that narrow the list')
        ->scenario(EnsureModule::class, ['module' => 'ps_facetedsearch', 'locale' => $locale]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\FacetedSearch');
        $this->importPage('FrontOffice\Category');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_facetedsearch');

            Expect::that($backOfficeModulesPage->openConfiguration('ps_facetedsearch'))->equals(true);
        };

        $this
        ->it('turn the product counts on in the module configuration', function () use ($openConfiguration, $backOfficeModulesFacetedSearchPage) {
            $openConfiguration();
            $this->store('initialShowQuantities', $backOfficeModulesFacetedSearchPage->isShowQuantities());

            $backOfficeModulesFacetedSearchPage->setShowQuantities(true);
            Expect::that($backOfficeModulesFacetedSearchPage->save())->equals(true);
            Expect::that($backOfficeModulesFacetedSearchPage->isShowQuantities())->equals(true);
        })
        ->it('every filter value of a category shows its product count', function () use ($frontOfficeCategoryPage, $category) {
            $frontOfficeCategoryPage->goToFacetedCategory($category);
            $this->store('categoryUrl', $frontOfficeCategoryPage->currentUrl());
            $this->store('total', $frontOfficeCategoryPage->getTotalProducts());

            Expect::that(count($frontOfficeCategoryPage->getFacetValues()))->isGreaterThan(0);
            Expect::that($frontOfficeCategoryPage->hasQuantities())->equals(true);
            Expect::that($this->retrieve('total'))->isGreaterThan(1);
        })
        ->it('a filter narrows the list to its count', function () use ($frontOfficeCategoryPage) {
            $value = $frontOfficeCategoryPage->pickNarrowingFacetValue();

            Expect::that($frontOfficeCategoryPage->applyFacetValue($value))->equals(true, 'filtre appliqué (q= dans l\'URL)');
            Expect::that($frontOfficeCategoryPage->getTotalProducts())->equals($value['count']);

            $active = $frontOfficeCategoryPage->getActiveFilters();
            Expect::that(count($active))->equals(1);
            Expect::that($active[0])->contains($value['label']);
        })
        ->it('"Clear all" brings the whole list back', function () use ($frontOfficeCategoryPage) {
            Expect::that($frontOfficeCategoryPage->clearAllFilters())->equals(true);
            Expect::that($frontOfficeCategoryPage->getTotalProducts())->equals($this->retrieve('total'));
            Expect::that(count($frontOfficeCategoryPage->getActiveFilters()))->equals(0);
        })
        ->it('without the setting, the counts disappear', function () use ($openConfiguration, $backOfficeModulesFacetedSearchPage, $frontOfficeCategoryPage) {
            $openConfiguration();
            $backOfficeModulesFacetedSearchPage->setShowQuantities(false);
            Expect::that($backOfficeModulesFacetedSearchPage->save())->equals(true);

            $frontOfficeCategoryPage->goToUrl($this->retrieve('categoryUrl'));
            $frontOfficeCategoryPage->waitForPageLoaded();

            Expect::that(count($frontOfficeCategoryPage->getFacetValues()))->isGreaterThan(0);
            Expect::that($frontOfficeCategoryPage->hasQuantities())->equals(false);
        })
        ->it('put the setting back as it was', function () use ($openConfiguration, $backOfficeModulesFacetedSearchPage) {
            $initial = (bool) $this->retrieve('initialShowQuantities', true);

            $openConfiguration();
            if ($initial) {
                $backOfficeModulesFacetedSearchPage->setShowQuantities(true);
                Expect::that($backOfficeModulesFacetedSearchPage->save())->equals(true);
            }

            Expect::that($backOfficeModulesFacetedSearchPage->isShowQuantities())->equals($initial);
        });
    }
}
