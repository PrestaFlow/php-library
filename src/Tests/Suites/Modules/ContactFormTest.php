<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\FrontOffice\Contact\Page as ContactPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Scenarios\Scenario;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Contact form (contactform): a contact the merchant creates becomes a
 * subject of the contact form, and what a visitor sends with it lands in
 * Customer Service.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the merchant creates the contact "PrestaFlow demo", with its messages
 *    saved (a leftover of an interrupted run is removed first);
 * 3. the contact page offers it as a subject; a visitor sends a message with
 *    it, from an address unique to the run;
 * 4. Customer Service lists the thread under that contact, and the thread
 *    shows the message;
 * 5. the thread and the contact are deleted: the subject is gone from the
 *    contact page.
 *
 * Re-runnable and anonymous. The contact has no e-mail address, so nothing
 * is mailed; the merchant's other contacts and threads are never touched.
 */
class ContactFormTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'contactform'];

    private const CONTACT = 'PrestaFlow demo';

    public function init()
    {
        $locale = $this->getLocale();
        $email = Scenario::pfUniqueEmail('pf-contact-demo');
        $message = 'PrestaFlow demo message ' . Scenario::pfUniqueSuffix() . ': automated test, please ignore.';

        $this
        ->describe('Contact form module: a contact created in the back office, a message received in Customer Service')
        ->scenario(EnsureModule::class, ['module' => 'contactform', 'locale' => $locale]);

        $this->importPage('BackOffice\Contacts');
        $this->importPage('BackOffice\CustomerService');
        $this->importPage('FrontOffice\Contact');

        extract($this->pages);

        $this
        ->it('create the contact "' . self::CONTACT . '"', function () use ($backOfficeContactsPage, $backOfficeCustomerServicePage) {
            // The back-office session opened by EnsureModule is still valid.
            $backOfficeContactsPage->goToPage('index');
            $backOfficeCustomerServicePage->goTo();
            Expect::that($backOfficeCustomerServicePage->deleteThreadFrom('pf-contact-demo-', true))->equals(true, 'fils d\'un run précédent retirés');

            $backOfficeContactsPage->goTo();
            Expect::that($backOfficeContactsPage->deleteContact(self::CONTACT))->equals(true, 'contact d\'un run précédent retiré');

            Expect::that($backOfficeContactsPage->addContact(self::CONTACT))->equals(true, 'contact ' . self::CONTACT . ' créé');
        })
        ->it('the contact page offers it as a subject', function () use ($frontOfficeContactPage) {
            $frontOfficeContactPage->goToPage($frontOfficeContactPage);
            $frontOfficeContactPage->requireContactForm();

            $subjectId = ContactPage::subjectId($frontOfficeContactPage->getSubjects(), self::CONTACT);
            Expect::that($subjectId)->isNotNull('sujet ' . self::CONTACT . ' proposé');
            $this->store('subjectId', $subjectId);
        })
        ->it('send a message with that subject', function () use ($frontOfficeContactPage, $email, $message) {
            $from = $frontOfficeContactPage->sendMessage($email, $message, $this->retrieve('subjectId'));

            Expect::that($frontOfficeContactPage->hasSentConfirmation())->equals(true);
            Expect::that($from)->equals($email);
        })
        ->it('Customer Service shows the thread and its message', function () use ($backOfficeCustomerServicePage, $email, $message) {
            $backOfficeCustomerServicePage->goToPage('index');
            $backOfficeCustomerServicePage->goTo();

            Expect::that($backOfficeCustomerServicePage->threadContactOf($email))->equals(self::CONTACT);
            Expect::that($backOfficeCustomerServicePage->openThreadFrom($email))->equals(true);
            Expect::that($backOfficeCustomerServicePage->threadContains($message))->equals(true);
        })
        ->it('delete the thread and the contact', function () use ($backOfficeCustomerServicePage, $backOfficeContactsPage, $email) {
            Expect::that($backOfficeCustomerServicePage->deleteThreadFrom($email))->equals(true, 'fil supprimé');

            $backOfficeContactsPage->goTo();
            Expect::that($backOfficeContactsPage->deleteContact(self::CONTACT))->equals(true, 'contact supprimé');
        })
        ->it('the subject is gone from the contact page', function () use ($frontOfficeContactPage) {
            $frontOfficeContactPage->goToPage($frontOfficeContactPage);
            $frontOfficeContactPage->requireContactForm();

            Expect::that(ContactPage::subjectId($frontOfficeContactPage->getSubjects(), self::CONTACT))->isNull();
        });
    }
}
