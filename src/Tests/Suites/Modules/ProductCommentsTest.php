<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\BackOffice\Modules\ProductComments\Page as ProductCommentsPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Scenarios\EnsureTestAccount;
use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Library\Utils\Env;

/**
 * Product reviews (productcomments): a customer's review goes online once
 * the merchant approves it.
 *
 * 1. the module is installed and enabled, and the suite's own customer
 *    exists (fixtures);
 * 2. a product that takes reviews is picked first: the suite skips there,
 *    before the shop's settings are touched;
 * 3. the merchant removes the reviews a failed run left behind (titles
 *    starting with "PrestaFlow review "), then turns moderation on (the
 *    module's default), after noting how it was;
 * 4. the customer posts a review on a product page: the shop says it waits
 *    for a moderator, and the product's list does not show it;
 * 5. the merchant finds it among the reviews waiting for approval and
 *    approves it;
 * 6. the product's list now shows it;
 * 7. the review is deleted and moderation put back as it was.
 *
 * Re-runnable: the review title is unique to each run, and the review is
 * deleted at the end. The module refuses a second review from the same
 * customer on the same product within PRODUCT_COMMENTS_MINIMAL_TIME (30 s by
 * default): two runs closer than that fail on step 3, with the module's own
 * message.
 *
 * The product is PRESTAFLOW_PRODUCT (a product page path or URL) when set,
 * otherwise the first product of the shop that can be bought.
 */
class ProductCommentsTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'productcomments'];

    private const CUSTOMER_EMAIL = 'pf-reviews-demo@prestaflow.test';

    private const CUSTOMER_PASSWORD = 'PrestaFlow2026!';

    public function init()
    {
        $locale = $this->getLocale();
        $product = Env::get('PRESTAFLOW_PRODUCT', null);
        $title = ProductCommentsPage::uniqueReviewTitle();

        $this
        ->describe('Product comments module: a review goes online once the merchant approves it')
        ->scenario(EnsureModule::class, ['module' => 'productcomments', 'locale' => $locale])
        ->scenario(EnsureTestAccount::class, [
            'locale' => $locale,
            'email' => self::CUSTOMER_EMAIL,
            'password' => self::CUSTOMER_PASSWORD,
            'firstName' => 'Reviews',
            'lastName' => 'Demo',
        ]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\ProductComments');
        $this->importPage('FrontOffice\Product');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            // The back-office session opened by EnsureModule is still valid;
            // the menu is read from a back-office page.
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('productcomments');

            Expect::that($backOfficeModulesPage->openConfiguration('productcomments'))->equals(true);
        };

        $this
        ->it('pick a product that takes reviews', function () use ($frontOfficeProductPage, $product) {
            // EnsureTestAccount left the customer signed in. Skips here, before any back-office change.
            $frontOfficeProductPage->goToPurchasableProduct($product);
            $frontOfficeProductPage->requireReviewForm();
            // Without the combination fragment (#/1-size-s): navigating to the
            // same URL with a fragment is a same-document navigation, whose
            // load event never fires.
            $this->store('productUrl', $frontOfficeProductPage->getPage()->evaluate('location.href.split("#")[0]')->getReturnValue());
        })
        ->it('turn moderation on in the module configuration', function () use ($openConfiguration, $backOfficeModulesProductCommentsPage) {
            $openConfiguration();
            Expect::that($backOfficeModulesProductCommentsPage->deleteReviewsTitled('PrestaFlow review '))
                ->equals(true, 'avis d\'un run précédent retirés');
            $this->store('initialModeration', $backOfficeModulesProductCommentsPage->isModerated());

            $backOfficeModulesProductCommentsPage->setModerated(true);
            Expect::that($backOfficeModulesProductCommentsPage->save())->equals(true);
            Expect::that($backOfficeModulesProductCommentsPage->isModerated())->equals(true);
        })
        ->it('post a review on a product page', function () use ($frontOfficeProductPage, $title) {
            $frontOfficeProductPage->goToUrl($this->retrieve('productUrl'));
            $frontOfficeProductPage->waitForPageLoaded();

            $posted = $frontOfficeProductPage->postReview($title, 'Posted by the PrestaFlow demo suite: automated test, please ignore.');
            Expect::that($posted)->equals(true, 'avis envoyé : ' . ($frontOfficeProductPage->getPostReviewError() ?? 'confirmation affichée'));
            Expect::that($frontOfficeProductPage->isReviewAwaitingModeration())->equals(true);
        })
        ->it('the review is not online yet', function () use ($frontOfficeProductPage, $title) {
            $frontOfficeProductPage->goToUrl($this->retrieve('productUrl'));
            $frontOfficeProductPage->waitForPageLoaded();

            Expect::that($frontOfficeProductPage->hasReview($title, 1500))->equals(false);
        })
        ->it('the merchant approves the review', function () use ($openConfiguration, $backOfficeModulesProductCommentsPage, $title) {
            $openConfiguration();

            Expect::that($backOfficeModulesProductCommentsPage->hasPendingReview($title))->equals(true, "avis « {$title} » en attente");
            Expect::that($backOfficeModulesProductCommentsPage->approveReview($title))->equals(true, "avis « {$title} » approuvé");
        })
        ->it('the review is online', function () use ($frontOfficeProductPage, $title) {
            $frontOfficeProductPage->goToUrl($this->retrieve('productUrl'));
            $frontOfficeProductPage->waitForPageLoaded();

            Expect::that($frontOfficeProductPage->hasReview($title, 10000))->equals(true);
        })
        ->it('delete the review and put moderation back as it was', function () use ($openConfiguration, $backOfficeModulesProductCommentsPage, $title) {
            $openConfiguration();
            Expect::that($backOfficeModulesProductCommentsPage->deleteReview($title))->equals(true, "avis « {$title} » supprimé");

            $initial = (bool) $this->retrieve('initialModeration', true);
            if (!$initial) {
                $openConfiguration();
                $backOfficeModulesProductCommentsPage->setModerated(false);
                Expect::that($backOfficeModulesProductCommentsPage->save())->equals(true);
            }

            Expect::that($backOfficeModulesProductCommentsPage->isModerated())->equals($initial);
        });
    }
}
