<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Auth;
use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\Recipes;

/** Recipe ideas on product screens; the content team manages them. */
class RecipeIdeas extends NutritionController
{
    /** GET nutrition/products/:productId/recipes?limit= — "View all" on the product screen. */
    public function forProduct($productId)
    {
        return $this->handle(function () use ($productId) {
            return Recipes::forProduct((int) $productId, Dto::productRecipes($this->query()));
        });
    }

    /** GET nutrition/recipes/:id */
    public function show($id)
    {
        return $this->handle(function () use ($id) {
            return Recipes::get((int) $id);
        });
    }

    /** GET nutrition/admin/recipes?q=&productId=&page=&limit= — including inactive recipes. */
    public function index()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return Recipes::list(Dto::listRecipes($this->query()));
        });
    }

    /** POST nutrition/admin/recipes */
    public function create()
    {
        return $this->handle(function () {
            $user = $this->requireAll(Auth::PRODUCT_UPDATE);
            return Recipes::create(Dto::recipe($this->body(), false), $user);
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** PATCH nutrition/admin/recipes/:id — productIds, when sent, replaces the linked products. */
    public function update($id)
    {
        return $this->handle(function () use ($id) {
            $user = $this->requireAll(Auth::PRODUCT_UPDATE);
            return Recipes::update((int) $id, Dto::recipe($this->body(), true), $user);
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** DELETE nutrition/admin/recipes/:id */
    public function remove($id)
    {
        return $this->handle(function () use ($id) {
            $user = $this->requireAll(Auth::PRODUCT_UPDATE);
            Recipes::remove((int) $id, $user);
            return null;
        }, self::RECORD_DELETED_SUCCESS);
    }
}
