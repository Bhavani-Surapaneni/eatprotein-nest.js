<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Auth;
use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\Review;

/** Nutrition experts: review queue, approve / reject. Admins can only view it. */
class Reviews extends NutritionController
{
    /** GET nutrition/admin/reviews?review=PENDING|APPROVED|REJECTED|ALL&source=USDA|FATSECRET|FSSAI|EATPROTEIN&categoryId=&q=&page=&limit= */
    public function index()
    {
        return $this->handle(function () {
            $this->requireAny(Auth::NUTRITION_REVIEW, Auth::PRODUCT_UPDATE);
            return Review::list(Dto::reviews($this->query()));
        });
    }

    /** GET nutrition/admin/reviews/:productId — every approve / reject, latest first. */
    public function history($productId)
    {
        return $this->handle(function () use ($productId) {
            $this->requireAny(Auth::NUTRITION_REVIEW, Auth::PRODUCT_UPDATE);
            return Review::history((int) $productId);
        });
    }

    /** POST nutrition/admin/reviews/:productId/approve { note? } */
    public function approve($productId)
    {
        return $this->handle(function () use ($productId) {
            $user = $this->user();
            Auth::requireReviewer($user);
            return Review::decide((int) $productId, 'APPROVED', Dto::reviewNote($this->body(), false), $user);
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** POST nutrition/admin/reviews/:productId/reject { note } — the note says why, for the catalog team. */
    public function reject($productId)
    {
        return $this->handle(function () use ($productId) {
            $user = $this->user();
            Auth::requireReviewer($user);
            return Review::decide((int) $productId, 'REJECTED', Dto::reviewNote($this->body(), true), $user);
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }
}
