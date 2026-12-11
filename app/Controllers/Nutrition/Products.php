<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Auth;
use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\Engine\Targets;
use App\Libraries\Nutrition\NutritionService;

/** Product nutrition for the apps, plus the admin save, preview and history. */
class Products extends NutritionController
{
    /** GET nutrition/products?ids=1,2,3 — list badges; products without nutrition are left out. */
    public function batch()
    {
        return $this->handle(function () {
            return NutritionService::getProducts(Dto::batchIds($this->query()));
        });
    }

    /**
     * GET nutrition/products/:id — full nutrition card with the health report
     * (grade hidden until verified); ?storeId= adds per-pack nutrition.
     */
    public function show($productId)
    {
        return $this->handle(function () use ($productId) {
            return NutritionService::getProduct((int) $productId, Dto::storeIdQuery($this->query()));
        });
    }

    /** GET nutrition/products/:id/portion — ?grams=, or ?priceId=&quantity= (packs), or ?quantity= (servings). */
    public function portion($productId)
    {
        return $this->handle(function () use ($productId) {
            return NutritionService::portion((int) $productId, Dto::portionQuery($this->query()));
        });
    }

    /** PUT nutrition/products/:id — admin / nutrition expert saves the full label; returns the new grade. */
    public function save($productId)
    {
        return $this->handle(function () use ($productId) {
            $user = $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return NutritionService::upsert((int) $productId, Dto::upsertProductNutrition($this->body()), $user);
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** GET nutrition/products/:id/score-history — how the score changed with each edit / algorithm version. */
    public function history($productId)
    {
        return $this->handle(function () use ($productId) {
            $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return NutritionService::scoreHistory((int) $productId);
        });
    }

    /** POST nutrition/score/preview — grade a label while it is being typed, without saving. */
    public function preview()
    {
        return $this->handle(function () {
            $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return NutritionService::previewScore(Dto::scorePreview($this->body()));
        });
    }

    /** GET nutrition/foods — discover / rank foods by category, store, labels, goal. */
    public function foods()
    {
        return $this->handle(function () {
            return NutritionService::listFoods(Dto::listFoods($this->query()));
        });
    }

    /** POST nutrition/meals/calculate */
    public function calculateMeal()
    {
        return $this->handle(function () {
            return NutritionService::calculateMeal(Dto::calculateMeal($this->body()));
        });
    }

    /** POST nutrition/targets — targets for any body profile (signed-in users: GET nutrition/me/targets). */
    public function targets()
    {
        return $this->handle(function () {
            return Targets::daily(Dto::targets($this->body()));
        });
    }
}
