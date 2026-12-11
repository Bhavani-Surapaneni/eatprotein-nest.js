<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Auth;
use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\FamilyPacks;

/** The "Recommended Protein Packs" row on the Family Protein Planner, managed by admins. */
class FamilyPackAdmin extends NutritionController
{
    /** GET nutrition/admin/family-packs */
    public function index()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return FamilyPacks::all();
        });
    }

    /** PUT nutrition/admin/family-packs { packs: [...] } — replaces the list; order = list order. */
    public function save()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return FamilyPacks::replace(Dto::familyPacks($this->body()));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }
}
