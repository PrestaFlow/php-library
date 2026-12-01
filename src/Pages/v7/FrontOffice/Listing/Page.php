<?php

namespace PrestaFlow\Library\Pages\v7\FrontOffice\Listing;

use PrestaFlow\Library\Pages\v9\FrontOffice\Listing\Page as V9Page;

class Page extends V9Page
{
    /** How long the modal, then the toast, may take to show (ms). */
    public const WISHLIST_MODAL_TIMEOUT = 5000;
    public const WISHLIST_TOAST_TIMEOUT = 10000;

    /**
     * Same steps as PrestaShop 9, with blockwishlist 2.x on PrestaShop 1.7:
     * - the list is chosen with a JS click on its item (the Vue @click
     *   handler fires wherever the item is), not a mouse click at the
     *   coordinates of a modal still sliding in;
     * - the toast is waited for longer: the add request is slower on a 1.7
     *   shop, where it ran after the default one-second wait.
     */
    public function addToWishList($index)
    {
        if ($this->isAddedToWishlist($index)) {
            return $this->message('addedToWishlist');
        }

        $this->click($this->selector('productAddToWishlist', ['index' => $index]));
        $this->elementIsVisible($this->selector('wishlistModalListItem'), self::WISHLIST_MODAL_TIMEOUT);
        $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);if(e){e.click();}})()',
            json_encode($this->selector('wishlistModalListItem'))
        ));
        $this->elementIsVisible($this->selector('wishlistToast'), self::WISHLIST_TOAST_TIMEOUT);
        $message = $this->getTextContent($this->selector('wishlistToast'));

        // The heart turns to "favorite" a moment AFTER the toast: wait for it,
        // so isAddedToWishlist() right after reads the final state.
        $this->waitForJsCondition(sprintf(
            '(function(){var e=document.querySelector(%s);return !!e&&e.textContent.trim()==="favorite";})()',
            json_encode($this->selector('productAddToWishlist', ['index' => $index]))
        ), self::WISHLIST_TOAST_TIMEOUT);

        return $message;
    }
}
