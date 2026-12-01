<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\CustomerService;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Customers > Customer Service (AdminCustomerThreads), a legacy list in 1.7,
 * 8 and 9: the messages customers send through the contact form.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Customer Service';
    public string $menuSelector = '#subtab-AdminCustomerThreads';
    public string $parentMenuSelector = '#subtab-AdminParentCustomerThreads';

    public function defineSelectors()
    {
        return [
            // HelperList of the customer_thread table, newest thread first.
            'threadRows' => '#table-customer_thread tbody tr',
            // A thread's view: one element per message.
            'messageText' => '.message-item-text',
        ];
    }

    public function goTo(): void
    {
        $this->goToSubMenu($this->parentMenuSelector, $this->menuSelector);
    }

    /**
     * Whether a thread from $email is listed on the first page of the list
     * (newest first, so a message just sent is there).
     */
    public function hasThreadFrom(string $email): bool
    {
        try {
            $this->getPage()->waitUntilContainsElement($this->getSelector('threadRows'), 5000);
        } catch (\Throwable) {
            return false;
        }

        return $this->getPage()->evaluate(sprintf(
            '(function(){var m=%s.toLowerCase();return [].slice.call(document.querySelectorAll(%s))'
            . '.some(function(r){return r.textContent.toLowerCase().indexOf(m)!==-1;});})()',
            json_encode($email),
            json_encode($this->getSelector('threadRows'))
        ))->getReturnValue() === true;
    }

    /** The contact (subject) of the newest thread from $email, null when none. */
    public function threadContactOf(string $email): ?string
    {
        $row = $this->rowFrom($email);

        return $row !== null ? trim($row['contact']) : null;
    }

    /** Open the newest thread from $email. False when the list has none. */
    public function openThreadFrom(string $email): bool
    {
        $row = $this->rowFrom($email);
        if ($row === null || $row['view'] === '') {
            return false;
        }

        $this->goToUrl($row['view']);

        return $this->elementIsVisible($this->getSelector('messageText'), 10000);
    }

    /** Whether the open thread shows a message containing $text. */
    public function threadContains(string $text): bool
    {
        return $this->getPage()->evaluate(sprintf(
            '(function(t){return [].slice.call(document.querySelectorAll(%s)).some(function(e){return e.textContent.indexOf(t)!==-1;});})(%s)',
            json_encode($this->getSelector('messageText')),
            json_encode($text)
        ))->getReturnValue() === true;
    }

    /**
     * Delete the threads from $email listed on the first page; with $prefix,
     * the threads whose e-mail STARTS WITH $email (case-insensitive). A no-op
     * (true) when there is none; true when the list is on the page and no
     * longer shows one.
     */
    public function deleteThreadFrom(string $email, bool $prefix = false): bool
    {
        for ($i = 0; $i < 10; $i++) {
            $this->goTo();
            $row = $this->rowFrom($email, $prefix);
            $url = $row !== null ? self::confirmLinkUrl($row['delete']) : null;
            if ($url === null) {
                break;
            }
            $this->goToUrl(self::resolveAdminUrl((string) $this->getGlobals()['BO']['URL'], $url));
            $this->waitForPageLoaded();
        }

        $this->goTo();

        // An absent list proves nothing: it must be there to show no thread.
        return $this->elementIsVisible('#table-customer_thread', 5000)
            && $this->rowFrom($email, $prefix) === null;
    }

    /**
     * Newest thread from $email (or, with $prefix, whose e-mail starts with
     * it). Reads the first page of the list only, which is enough on a demo shop.
     *
     * @return array{view: string, delete: string, contact: string}|null
     */
    private function rowFrom(string $email, bool $prefix = false): ?array
    {
        try {
            $this->getPage()->waitUntilContainsElement($this->getSelector('threadRows'), 5000);
        } catch (\Throwable) {
            return null;
        }

        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel,m,p){m=m.toLowerCase();var r=[].slice.call(document.querySelectorAll(sel)).find(function(tr){'
            . 'var c=tr.querySelector("td.column-email");var t=c?c.textContent.trim().toLowerCase():null;return t!==null&&(p?t.indexOf(m)===0:t===m);});if(!r)return null;'
            . 'var v=r.querySelector(\'a[href*="viewcustomer_thread"]\'),d=r.querySelector(\'a[onclick*="deletecustomer_thread"]\'),c=r.querySelector("td.column-contact");'
            . 'return JSON.stringify({view:v?v.href:"",delete:d?(d.getAttribute("onclick")||""):"",contact:c?c.textContent:""});})(%s,%s,%s)',
            json_encode($this->getSelector('threadRows')),
            json_encode($email),
            json_encode($prefix)
        ))->getReturnValue();

        $row = is_string($json) ? json_decode($json, true) : null;

        return is_array($row)
            ? ['view' => (string) $row['view'], 'delete' => (string) $row['delete'], 'contact' => (string) $row['contact']]
            : null;
    }
}
