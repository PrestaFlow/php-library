<?php

namespace PrestaFlow\Library\Pages\v9\FrontOffice\Wishlist;

use PrestaFlow\Library\Pages\Common\FrontOffice\Page as BasePage;

/**
 * "My wishlists" (blockwishlist), from the customer account.
 *
 * Both the lists and their products are rendered client-side by Vue, so
 * every read waits for the rendered nodes rather than for the page load.
 * The page is reached through the account link (#wishlist-link) rather than
 * a hand-built module URL, which depends on friendly-URL settings.
 */
class Page extends BasePage
{
    public string $pageTitle = 'My wishlists';

    public function defineSelectors()
    {
        return [
            'accountWishlistLink' => '#wishlist-link',
            'defaultListLink' => '.wishlist-list-item-default .wishlist-list-item-link',
            'productItem' => '.wishlist-products-item',
            'productTitle' => '.wishlist-products-item .wishlist-product-title',
            'productRemoveButton' => '.wishlist-products-item .wishlist-button-add',
            'deleteConfirmButton' => '.wishlist-delete .modal.show .modal-footer .btn-primary',
        ];
    }

    public function goTo(): void
    {
        $this->goToPage('my-account');
        $this->navigateTo($this->getSelector('accountWishlistLink'));
        $this->waitForPageReload();
    }

    public function openDefaultList(): void
    {
        $this->elementIsVisible($this->getSelector('defaultListLink'), 10000);
        $this->navigateTo($this->getSelector('defaultListLink'));
        $this->waitForPageReload();
        // Vue renders the products, or the "No products found" message, after load.
        $this->waitForJsCondition(
            '!!document.querySelector(".wishlist-products-container .wishlist-products-item, .wishlist-products-container .wishlist-list-empty, .wishlist-products-container p")',
            10000
        );
    }

    /** @return string[] */
    public function getListProducts(): array
    {
        $names = $this->getPage()->evaluate(sprintf(
            'Array.from(document.querySelectorAll(%s)).map(function(e){return e.textContent.trim();})',
            json_encode($this->getSelector('productTitle'))
        ))->getReturnValue();

        return is_array($names) ? array_values(array_filter($names)) : [];
    }

    /** Remove every product of the open list, one confirmation at a time. */
    public function clearDefaultList(): void
    {
        $remove = json_encode($this->getSelector('productRemoveButton'));

        for ($guard = 0; $guard < 50; ++$guard) {
            $count = (int) $this->getPage()->evaluate('document.querySelectorAll(' . $remove . ').length')->getReturnValue();
            if ($count === 0) {
                return;
            }

            $this->click($this->getSelector('productRemoveButton'));
            $this->elementIsVisible($this->getSelector('deleteConfirmButton'), 5000);
            $this->click($this->getSelector('deleteConfirmButton'));
            $this->waitForJsCondition('document.querySelectorAll(' . $remove . ').length < ' . $count, 10000);
        }
    }
}
