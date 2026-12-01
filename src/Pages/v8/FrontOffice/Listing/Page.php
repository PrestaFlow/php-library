<?php

namespace PrestaFlow\Library\Pages\v8\FrontOffice\Listing;

use PrestaFlow\Library\Pages\v9\FrontOffice\Listing\Page as V9Page;

class Page extends V9Page
{
    /**
     * Same flow as PrestaShop 9, framed by two waits.
     *
     * With the blockwishlist of PrestaShop 8 (3.0.1), the toast of the
     * previous action (an add, or the removals that empty the list) is still
     * `.isActive` when the next product is added. The toast wait then passes
     * at once: the text is read from a toast that is fading out, and the
     * heart before the AJAX call has updated it. So:
     * - wait for the previous toast to go away before clicking;
     * - click the list in the modal until the toast shows;
     * - after the add, wait for the heart to turn "favorite", the verdict.
     */
    public function addToWishList($index)
    {
        if ($this->isAddedToWishlist($index)) {
            return $this->message('addedToWishlist');
        }

        $this->waitForJsCondition('!document.querySelector(".wishlist-toast.isActive")', 10000);

        $heart = $this->selector('productAddToWishlist', ['index' => $index]);
        $this->click($heart);
        $this->elementIsVisible($this->selector('wishlistModal'));
        // The modal is `.show` while it still fades in: a click at that
        // moment can land on nothing. The toast tells whether it took.
        for ($try = 1; $try <= 3; ++$try) {
            $this->click($this->selector('wishlistModalListItem'));
            if ($this->elementIsVisible($this->selector('wishlistToast'), 3000)) {
                break;
            }
        }
        $message = $this->getTextContent($this->selector('wishlistToast'));

        $this->waitForJsCondition(sprintf(
            '(function(){var e=document.querySelector(%s);return !!e&&e.textContent.trim()==="favorite";})()',
            json_encode($heart)
        ), 10000);

        return $message;
    }
}
