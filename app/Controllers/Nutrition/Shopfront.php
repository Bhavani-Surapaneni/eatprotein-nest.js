<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\Storefront;

/** Customer shop screens; public, like catalog browsing. */
class Shopfront extends NutritionController
{
    /** GET nutrition/storefront/stores/:storeId/products — cards with macros, grade and cheapest pack; filter chips. */
    public function products($storeId)
    {
        return $this->handle(function () use ($storeId) {
            return Storefront::listProducts((int) $storeId, Dto::shopProducts($this->query()));
        });
    }

    /** GET nutrition/storefront/stores/:storeId/products/:productId?lat=&lng= — product and nutrition screens. */
    public function product($storeId, $productId)
    {
        return $this->handle(function () use ($storeId, $productId) {
            return Storefront::getProduct((int) $storeId, (int) $productId, Dto::shopProduct($this->query()));
        });
    }
}
