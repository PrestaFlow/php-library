<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\EmailSubscription;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Back-office configuration of ps_emailsubscription (newsletter).
 *
 * Reached through Modules\Page::openConfiguration('ps_emailsubscription').
 * Holds the options form (HelperForm, submit "submitUpdate"), the search form
 * ("Search for addresses": input searched_email, submit searchEmail) and the
 * subscribers list (HelperList, table "merged"). The list itself has no
 * filter row (every column is declared 'search' => false): the search form is
 * the only way to narrow it.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Newsletter';

    public function defineSelectors()
    {
        return [
            'verificationEmailOn' => '#NW_VERIFICATION_EMAIL_on',
            'verificationEmailOff' => '#NW_VERIFICATION_EMAIL_off',
            'confirmationEmailOn' => '#NW_CONFIRMATION_EMAIL_on',
            'confirmationEmailOff' => '#NW_CONFIRMATION_EMAIL_off',
            'saveButton' => 'button[name="submitUpdate"]',
            'emailFilter' => 'input[name="searched_email"]',
            'filterButton' => 'button[name="searchEmail"]',
            'listEmailCell' => 'table.merged tbody td',
        ];
    }

    /** A unique, valid address per call: re-runs never collide. */
    public static function uniqueEmail(): string
    {
        return sprintf('newsletter+%s-%s@prestaflow.test', date('Ymd-His'), bin2hex(random_bytes(3)));
    }

    public function setVerificationEmail(bool $enabled): void
    {
        $this->chooseSwitch($this->getSelector($enabled ? 'verificationEmailOn' : 'verificationEmailOff'));
    }

    public function setConfirmationEmail(bool $enabled): void
    {
        $this->chooseSwitch($this->getSelector($enabled ? 'confirmationEmailOn' : 'confirmationEmailOff'));
    }

    /**
     * Select one side of a HelperForm switch.
     *
     * A real click on the (invisible) radio lands on the switch's sliding
     * overlay, which TOGGLES the value instead of selecting a side: the same
     * call would flip the setting every other run. Checking the radio itself
     * is idempotent.
     */
    private function chooseSwitch(string $selector): void
    {
        $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);e.checked=true;e.dispatchEvent(new Event("change",{bubbles:true}));})()',
            json_encode($selector)
        ));
    }

    public function save(): void
    {
        $this->clickAndWaitReload($this->getSelector('saveButton'));
    }

    public function isSubscribed(string $email): bool
    {
        $this->setValue($this->getSelector('emailFilter'), $email);
        $this->clickAndWaitReload($this->getSelector('filterButton'));

        $cells = $this->getPage()->evaluate(sprintf(
            'Array.from(document.querySelectorAll(%s)).map(function(e){return e.textContent.trim();})',
            json_encode($this->getSelector('listEmailCell'))
        ))->getReturnValue();

        return is_array($cells) && in_array($email, $cells, true);
    }
}
