<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\FrontOffice\Home\Page as HomePage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Featured products (ps_featuredproducts): the number of products set in the
 * back office is the number the home page shows.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the home page shows at least two featured products; the setting and the
 *    shown count are remembered;
 * 3. the setting is lowered to one product fewer than shown: the home shows
 *    exactly that many;
 * 4. the setting is put back: the home shows the remembered count again.
 *
 * Only the number is changed, never the category or the random order. The
 * last step runs even when an earlier one failed, once the number was read. A
 * run interrupted between steps 3 and 4 leaves the lower number in place: the
 * suite cannot tell it from a merchant's choice.
 */
class FeaturedProductsTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'featuredproducts'];

    public function init()
    {
        $locale = $this->getLocale();

        $this
        ->describe('Featured products module: the number set in the back office is the number shown on the home page')
        // A failing step must not skip the last one, which restores the shop.
        ->skipWhenFailed(false)
        ->scenario(EnsureModule::class, ['module' => 'ps_featuredproducts', 'locale' => $locale]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\FeaturedProducts');
        $this->importPage('FrontOffice\Home');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_featuredproducts');

            Expect::that($backOfficeModulesPage->openConfiguration('ps_featuredproducts'))->equals(true);
        };

        $this
        ->it('the home page shows several featured products', function () use ($openConfiguration, $backOfficeModulesFeaturedProductsPage, $frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            $shown = $frontOfficeHomePage->countFeaturedProducts();
            $target = HomePage::pickTargetCount($shown);
            if ($target === null) {
                $this->skipWithReason(sprintf('The home page shows %d featured product(s): at least 2 are needed to see the number change.', $shown), skipRemaining: true);
            }
            $this->store('shown', $shown);
            $this->store('target', $target);

            $openConfiguration();
            $this->store('initialCount', $backOfficeModulesFeaturedProductsPage->getProductCount());
            Expect::that($this->retrieve('initialCount'))->isGreaterThanOrEqualTo($shown);
        })
        ->it('show one product fewer', function () use ($backOfficeModulesFeaturedProductsPage) {
            if ($this->retrieve('initialCount') === null) {
                // Never change what could not be read, so cannot be put back.
                $this->skipWithReason('The current number of featured products could not be read: nothing is changed.');
            }
            $backOfficeModulesFeaturedProductsPage->setProductCount($this->retrieve('target'));
            Expect::that($backOfficeModulesFeaturedProductsPage->save())->equals(true);
            Expect::that($backOfficeModulesFeaturedProductsPage->getProductCount())->equals($this->retrieve('target'));
        })
        ->it('the home page shows exactly that many products', function () use ($frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            Expect::that($frontOfficeHomePage->countFeaturedProducts())->equals($this->retrieve('target'));
        })
        ->it('put the number back as it was', function () use ($openConfiguration, $backOfficeModulesFeaturedProductsPage, $frontOfficeHomePage) {
            $initialCount = $this->retrieve('initialCount');
            if ($initialCount === null) {
                return; // the number was never read, so never changed
            }

            $openConfiguration();
            $backOfficeModulesFeaturedProductsPage->setProductCount($initialCount);
            Expect::that($backOfficeModulesFeaturedProductsPage->save())->equals(true);

            $frontOfficeHomePage->goToPage('home');
            Expect::that($frontOfficeHomePage->countFeaturedProducts())->equals($this->retrieve('shown'));
        });
    }
}
