<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\BackOffice\Modules\EmailSubscription\Page as EmailSubscriptionPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Newsletter (ps_emailsubscription): a visitor subscribes, the merchant sees it.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the merchant turns the verification e-mail off, so a subscription is
 *    immediate instead of waiting for a click in a mailbox;
 * 3. a visitor subscribes from the footer with an address unique to this run;
 * 4. the address is in the merchant's subscribers list;
 * 5. subscribing the same address again is refused.
 *
 * Re-runnable: the address is unique to each run. Anonymous: no customer
 * account is needed. The locale is the run's one, handed to the scenario.
 */
class NewsletterTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'newsletter'];

    public function init()
    {
        $email = EmailSubscriptionPage::uniqueEmail();

        $this
        ->describe('Newsletter module: subscribe from the footer, see it in the back office')
        ->scenario(EnsureModule::class, ['module' => 'ps_emailsubscription', 'locale' => $this->getLocale()]);

        $this->importPage('BackOffice\Login');
        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\EmailSubscription');
        $this->importPage('FrontOffice');

        extract($this->pages);

        $this
        ->it('turn the verification e-mail off', function () use ($backOfficeLoginPage, $backOfficeModulesPage, $backOfficeModulesEmailSubscriptionPage) {
            // EnsureModule left the browser on a back-office page with a
            // valid session: the menu is read from there.
            $backOfficeLoginPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_emailsubscription');
            Expect::that($backOfficeModulesPage->openConfiguration('ps_emailsubscription'))->equals(true);

            $backOfficeModulesEmailSubscriptionPage->setVerificationEmail(false);
            $backOfficeModulesEmailSubscriptionPage->save();

            Expect::that()->elementIsVisible('.alert-success', 5000);
        })
        ->it('subscribe from the footer', function () use ($frontOfficePage, $email) {
            $frontOfficePage->goToPage('home');

            Expect::that($frontOfficePage->subscribeNewsletter($email))
                ->equals($frontOfficePage->message('newsletterSubscribed'));
        })
        ->it('find the address in the subscribers list', function () use ($backOfficeLoginPage, $backOfficeModulesPage, $backOfficeModulesEmailSubscriptionPage, $email) {
            $backOfficeLoginPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_emailsubscription');
            $backOfficeModulesPage->openConfiguration('ps_emailsubscription');

            Expect::that($backOfficeModulesEmailSubscriptionPage->isSubscribed($email))->equals(true);
        })
        ->it('refuse the same address twice', function () use ($frontOfficePage, $email) {
            $frontOfficePage->goToPage('home');

            Expect::that($frontOfficePage->subscribeNewsletter($email))
                ->equals($frontOfficePage->message('newsletterAlreadyRegistered'));
        });
    }
}
