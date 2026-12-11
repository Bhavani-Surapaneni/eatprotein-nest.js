<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Auth;
use App\Libraries\Nutrition\Combos;
use App\Libraries\Nutrition\Dto;

/** Combos and weekly / monthly packs whose nutrition is summed from their contents. */
class ComboPacks extends NutritionController
{
    /** GET nutrition/admin/combo-products?search=&limit=&ready= — products to add, with packs and nutrition status. */
    public function products()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return Combos::searchProducts(Dto::comboProductSearch($this->query()));
        });
    }

    /** POST nutrition/admin/combos/preview { items } — nutrition of the items without saving. */
    public function preview()
    {
        return $this->handle(function () {
            $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return Combos::calculate(Dto::previewCombo($this->body()));
        });
    }

    /** GET nutrition/admin/combos/:productId */
    public function show($productId)
    {
        return $this->handle(function () use ($productId) {
            $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return Combos::get((int) $productId);
        });
    }

    /** PUT nutrition/admin/combos/:productId { items, days?, people? } — replace the contents and recalculate. */
    public function save($productId)
    {
        return $this->handle(function () use ($productId) {
            $user = $this->requireAll(Auth::PRODUCT_UPDATE);
            return Combos::save((int) $productId, Dto::saveCombo($this->body()), $user);
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** DELETE nutrition/admin/combos/:productId — stop calculating; the last values stay, editable by hand. */
    public function remove($productId)
    {
        return $this->handle(function () use ($productId) {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            Combos::remove((int) $productId);
            return null;
        }, self::RECORD_DELETED_SUCCESS);
    }
}
