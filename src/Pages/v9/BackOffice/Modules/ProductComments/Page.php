<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\ProductComments;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * productcomments configuration, reached through
 * Modules\Page::openConfiguration('productcomments').
 *
 * With moderation on (PRODUCT_COMMENTS_MODERATE, the module's default), a
 * customer's review waits in "Reviews waiting for approval" until the
 * merchant approves it; only then is it listed on the product page.
 *
 * Reviews are found by their title in the row's text. Approve links carry
 * their token; delete links are confirm_link(...) calls, followed by their URL
 * instead of a click that would open a JS confirm().
 */
class Page extends BasePage
{
    public string $pageTitle = 'Product Comments';

    public function defineSelectors()
    {
        return [
            'moderateOn' => '#PRODUCT_COMMENTS_MODERATE_on',
            'moderateOff' => '#PRODUCT_COMMENTS_MODERATE_off',
            'saveSettingsButton' => 'button[name="submitModerate"]',
            'successAlert' => '.alert-success',
            'pendingRows' => '#table-waiting-approval-productcomments-list tbody tr',
            'approvedRows' => '#table-approved-productcomments-list tbody tr',
        ];
    }

    /** A review title unique to the run (the module allows 64 characters). */
    public static function uniqueReviewTitle(): string
    {
        return sprintf('PrestaFlow review %s-%s', date('Ymd-His'), bin2hex(random_bytes(3)));
    }

    public function isModerated(): bool
    {
        return $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.checked:false;})()',
            json_encode($this->getSelector('moderateOn'))
        ))->getReturnValue() === true;
    }

    public function setModerated(bool $on): void
    {
        $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);if(!e)return;e.checked=true;e.dispatchEvent(new Event("change",{bubbles:true}));})()',
            json_encode($this->getSelector($on ? 'moderateOn' : 'moderateOff'))
        ));
    }

    public function save(): bool
    {
        $this->clickAndWaitReload($this->getSelector('saveSettingsButton'));

        return $this->elementIsVisible($this->getSelector('successAlert'), 5000);
    }

    public function hasPendingReview(string $title): bool
    {
        return $this->rowOf('pendingRows', $title) !== null;
    }

    public function isApprovedReview(string $title): bool
    {
        return $this->rowOf('approvedRows', $title) !== null;
    }

    /** Approve the waiting review titled $title. True when it is then approved. */
    public function approveReview(string $title): bool
    {
        $row = $this->rowOf('pendingRows', $title);
        if ($row === null || $row['approve'] === '') {
            return false;
        }

        $this->goToUrl($row['approve']);
        $this->waitForPageLoaded();

        return !$this->hasPendingReview($title) && $this->isApprovedReview($title);
    }

    /**
     * Delete the review titled $title, waiting or approved. A no-op (true)
     * when there is none; true when no list shows it afterwards (and the
     * lists are on the page: an absent list proves nothing).
     */
    public function deleteReview(string $title): bool
    {
        foreach (['pendingRows', 'approvedRows'] as $list) {
            $this->deleteRowOf($list, $title);
        }

        return $this->listsArePresent() && !$this->hasPendingReview($title) && !$this->isApprovedReview($title);
    }

    /**
     * Delete every review, waiting or approved, whose row contains $prefix
     * (leftovers of failed runs). Bounded; true when none is left and the
     * lists are on the page.
     */
    public function deleteReviewsTitled(string $prefix): bool
    {
        for ($i = 0; $i < 10; $i++) {
            $deleted = false;
            foreach (['pendingRows', 'approvedRows'] as $list) {
                $deleted = $this->deleteRowOf($list, $prefix) || $deleted;
            }
            if (!$deleted) {
                break;
            }
        }

        return $this->listsArePresent()
            && $this->rowOf('pendingRows', $prefix) === null
            && $this->rowOf('approvedRows', $prefix) === null;
    }

    /** Follow the delete link of the first row of $list containing $text. True when one was followed. */
    private function deleteRowOf(string $list, string $text): bool
    {
        $row = $this->rowOf($list, $text);
        $url = $row !== null ? self::confirmLinkUrl($row['delete']) : null;
        if ($url === null) {
            return false;
        }

        $this->goToUrl(self::resolveAdminUrl((string) $this->getGlobals()['BO']['URL'], $url));
        $this->waitForPageLoaded();

        return true;
    }

    /** Whether the module's review lists are on the page (a missing list proves nothing). */
    private function listsArePresent(): bool
    {
        return $this->getPage()->evaluate(
            '!!document.querySelector("#table-waiting-approval-productcomments-list")'
            . '||!!document.querySelector("#table-approved-productcomments-list")'
        )->getReturnValue() === true;
    }

    /**
     * First row of $list containing $title. Reads the first page of the list
     * only, which is enough on a demo shop.
     *
     * @return array{approve: string, delete: string}|null
     */
    private function rowOf(string $list, string $title): ?array
    {
        $json = $this->getPage()->evaluate(sprintf(
            '(function(sel,title){var r=[].slice.call(document.querySelectorAll(sel)).find(function(tr){'
            . 'return tr.textContent.indexOf(title)!==-1;});if(!r)return null;'
            . 'var a=r.querySelector(\'a[href*="approveComment="]\'),d=r.querySelector(\'a[onclick*="deleteproductcomments"]\');'
            . 'return JSON.stringify({approve:a?a.href:"",delete:d?(d.getAttribute("onclick")||""):""});})(%s,%s)',
            json_encode($this->getSelector($list)),
            json_encode($title)
        ))->getReturnValue();

        $row = is_string($json) ? json_decode($json, true) : null;

        return is_array($row) ? ['approve' => (string) $row['approve'], 'delete' => (string) $row['delete']] : null;
    }
}
