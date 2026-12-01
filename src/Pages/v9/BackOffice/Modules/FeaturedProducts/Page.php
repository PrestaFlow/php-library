<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\FeaturedProducts;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * ps_featuredproducts configuration, reached through
 * Modules\Page::openConfiguration('ps_featuredproducts').
 *
 * Only the number of products (HOME_FEATURED_NBR) is driven here: the
 * category and the random order are left as the merchant set them. The home
 * page shows min(number, products of the category); saving clears the block's
 * cache.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Featured products';

    public function defineSelectors()
    {
        return [
            'countInput' => 'input[name="HOME_FEATURED_NBR"]',
            'saveButton' => 'button[name="submitHomeFeatured"]',
            'successAlert' => '.alert-success',
        ];
    }

    public function getProductCount(): int
    {
        $value = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.value:"";})()',
            json_encode($this->getSelector('countInput'))
        ))->getReturnValue();

        return (int) $value;
    }

    public function setProductCount(int $count): void
    {
        $this->setValue($this->getSelector('countInput'), (string) $count);
    }

    public function save(): bool
    {
        $this->clickAndWaitReload($this->getSelector('saveButton'));

        return $this->elementIsVisible($this->getSelector('successAlert'), 5000);
    }
}
