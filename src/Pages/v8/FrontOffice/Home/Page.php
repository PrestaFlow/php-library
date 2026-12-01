<?php

namespace PrestaFlow\Library\Pages\v8\FrontOffice\Home;

use PrestaFlow\Library\Pages\v9\FrontOffice\Home\Page as V9Page;

class Page extends V9Page
{
    public function defineSelectors()
    {
        return array_merge(parent::defineSelectors(), [
            // Classic of PrestaShop 8 has no data-type="popularproducts" on the
            // ps_featuredproducts block. New products, best sellers and
            // specials reuse section.featured-products but add `mt-3`: the
            // featured block is the one without it.
            'featuredProduct' => 'section.featured-products:not(.mt-3) article',
        ]);
    }
}
