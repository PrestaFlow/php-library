<?php

namespace PrestaFlow\Library\Pages\v9\FrontOffice;

use PrestaFlow\Library\Pages\Common\FrontOffice\Page as BasePage;

class Page extends BasePage
{
    public function defineSelectors()
    {
        return [
            // Classic renders two submit buttons (desktop / mobile); the
            // desktop one is the visible one at the default viewport.
            'newsletterEmail' => '.block_newsletter input[name="email"]',
            'newsletterSubmit' => '.block_newsletter .hidden-xs-down[name="submitNewsletter"]',
            'newsletterAlert' => '.block_newsletter .alert',
        ];
    }

    public function defineMessages()
    {
        return [
            'newsletterSubscribed' => $this->translate('You have successfully subscribed to this newsletter.'),
            'newsletterAlreadyRegistered' => $this->translate('This email address is already registered.'),
        ];
    }

    /**
     * Subscribe from the footer block and return the message shown, or null.
     *
     * Classic submits over AJAX and prepends the alert in place; Hummingbird's
     * block lacks the class the module's script binds to, so it posts the
     * form and the alert comes back with the reloaded page. Waiting for the
     * alert covers both.
     */
    public function subscribeNewsletter(string $email): ?string
    {
        $this->setValue($this->getSelector('newsletterEmail'), $email);
        $this->click($this->getSelector('newsletterSubmit'));

        if ($this->getTheme() === 'hummingbird') {
            $this->waitForPageReload();
        }

        if (!$this->elementIsVisible($this->getSelector('newsletterAlert'), 10000)) {
            return null;
        }

        return trim((string) $this->getTextContent($this->getSelector('newsletterAlert')));
    }
}
