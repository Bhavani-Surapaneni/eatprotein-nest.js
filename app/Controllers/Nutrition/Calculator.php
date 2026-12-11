<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\Engine\ProteinCalculator;

/**
 * The standalone protein calculator (public): daily protein target and BMI
 * for one person, by life stage. The Family Protein Planner builds on this.
 */
class Calculator extends NutritionController
{
    /**
     * POST nutrition/protein-calculator { category, gender, age, weightKg, heightCm }
     * No login: anyone can check their protein. Saving needs PUT /me/profile.
     */
    public function calculate()
    {
        return $this->handle(function () {
            return ProteinCalculator::forCalculator(Dto::proteinCalculator($this->body()));
        });
    }
}
