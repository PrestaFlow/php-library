<?php

namespace PrestaFlow\Library\Pages\v7\FrontOffice\Home;

use PrestaFlow\Library\Pages\v9\FrontOffice\Home\Page as V9Page;

class Page extends V9Page
{
    public function defineSelectors()
    {
        return array_merge(parent::defineSelectors(), [
            // PrestaShop 1.7 Classic has no data-type on the product
            // sections: new products, specials, best sellers… all render
            // section.featured-products, with an extra mt-3 class that only
            // the ps_featuredproducts block lacks.
            'featuredProduct' => '#content section.featured-products:not(.mt-3) article',
        ]);
    }
}
