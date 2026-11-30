<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Scenarios\EnsureTestAccount;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Wishlist (blockwishlist): what a customer adds shows up for the merchant.
 *
 * 1. the module is installed and enabled, and the suite's own customer
 *    exists (fixtures);
 * 2. the merchant opens its configuration from the Module Manager;
 * 3. the customer empties their default list, then adds three products
 *    from the catalogue;
 * 4. "My wishlists" lists exactly those products;
 * 5. after a refresh, the merchant's Statistics tab lists them too.
 *
 * Re-runnable: the list is emptied first, so a second run starts from the
 * same state as the first.
 *
 * Self-sufficient: the customer is a dedicated account created on first run,
 * so the suite does not depend on the shop's demo customer. Its password is a
 * fixture, like the one of the Registration scenario: a throwaway account on
 * a test shop, strong enough for PrestaShop 9's default password policy
 * ("Strong" score), which rejects the FO_PASSWD default. The locale is the
 * run's one, handed to the scenarios so they do not fall back to their own
 * default.
 */
class WishlistTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'wishlist'];

    private const PRODUCTS = 3;

    private const CUSTOMER_EMAIL = 'pf-wishlist-demo@prestaflow.test';

    private const CUSTOMER_PASSWORD = 'PrestaFlow2026!';

    public function init()
    {
        $locale = $this->getLocale();

        $this
        ->describe('Wishlist module: what customers add, the merchant sees')
        ->scenario(EnsureModule::class, ['module' => 'blockwishlist', 'locale' => $locale])
        ->scenario(EnsureTestAccount::class, [
            'locale' => $locale,
            'email' => self::CUSTOMER_EMAIL,
            'password' => self::CUSTOMER_PASSWORD,
            'firstName' => 'Wishlist',
            'lastName' => 'Demo',
        ]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\Blockwishlist');
        $this->importPage('FrontOffice\Home');
        $this->importPage('FrontOffice\Login');
        $this->importPage('FrontOffice\Listing');
        $this->importPage('FrontOffice\Wishlist');

        extract($this->pages);

        $this
        ->it('open the module configuration from the Module Manager', function () use ($backOfficeModulesPage) {
            // The back-office session opened by EnsureModule is still valid,
            // but the browser is on the front office now: the menu is read
            // from a back-office page.
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('blockwishlist');

            Expect::that($backOfficeModulesPage->openConfiguration('blockwishlist'))->equals(true);
        })
        ->it('start from an empty wishlist', function () use ($frontOfficeLoginPage, $frontOfficeWishlistPage) {
            // EnsureTestAccount left this customer signed in: the account
            // pages are reachable and the header offers to sign out.
            $frontOfficeWishlistPage->goTo();
            Expect::that($frontOfficeLoginPage->isLoggedIn())->equals(true);

            $frontOfficeWishlistPage->openDefaultList();
            $frontOfficeWishlistPage->clearDefaultList();

            Expect::that(count($frontOfficeWishlistPage->getListProducts()))->equals(0);
        })
        ->it('go to all products', function () use ($frontOfficeHomePage, $frontOfficeListingPage) {
            $frontOfficeHomePage->goToPage('home');
            $frontOfficeHomePage->goToAllProducts();

            Expect::that($frontOfficeListingPage->getListingTitle())->isNotEmpty();
        });

        for ($i = 1; $i <= self::PRODUCTS; $i++) {
            $this->it("add product #{$i} to the wishlist", function () use ($frontOfficeListingPage, $i) {
                $message = $frontOfficeListingPage->addToWishList($i);

                Expect::that($message)->equals($frontOfficeListingPage->message('addedToWishlist'));
                Expect::that($frontOfficeListingPage->isAddedToWishlist($i))->equals(true);
            });
        }

        $this
        ->it('find the products in "My wishlists"', function () use ($frontOfficeWishlistPage) {
            $frontOfficeWishlistPage->goTo();
            $frontOfficeWishlistPage->openDefaultList();

            $products = $frontOfficeWishlistPage->getListProducts();
            $this->store('wishlistProducts', $products);

            Expect::that(count($products))->equals(self::PRODUCTS);
        })
        ->it('sign out', function () use ($frontOfficeLoginPage) {
            $frontOfficeLoginPage->logout();

            Expect::that($frontOfficeLoginPage->isLoggedIn())->equals(false);
        })
        ->it('see the products in the merchant statistics', function () use ($backOfficeModulesPage, $backOfficeModulesBlockwishlistPage) {
            // Statistics are computed per shop: the tab only fills its grids
            // in a single-shop context.
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesBlockwishlistPage->setSingleShopContext(1);
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('blockwishlist');
            $backOfficeModulesPage->openConfiguration('blockwishlist');

            $backOfficeModulesBlockwishlistPage->openStatisticsTab();
            $backOfficeModulesBlockwishlistPage->refreshStatistics();

            $products = $this->retrieve('wishlistProducts', []);
            Expect::that(count($products))->equals(self::PRODUCTS);

            $statistics = implode(' | ', $backOfficeModulesBlockwishlistPage->getStatisticsProducts());
            foreach ($products as $product) {
                Expect::that($statistics)->contains($product);
            }
        });
    }
}
