<?php

namespace App\Libraries\Nutrition\Sources;

use App\Libraries\Nutrition\Engine\Js;

/**
 * Label values from any external source, per 100 g/ml, in the shape of the
 * admin form and PUT /nutrition/products/:id:
 *   basisGrams (100), calories, protein, carbs, fat, fiber, sugar, servingGrams,
 *   label { saturatedFat, transFat, addedSugar, sodium, cholesterol,
 *           micronutrients, ingredients, allergens, additives, novaGroup,
 *           nutriScoreDeclared, isBeverage, proteinSource, foodCategory },
 *   brandName, barcode.
 */
class LabelValues
{
    /** Facts still needed for a grade (macros + sugar, saturated fat, sodium). */
    public static function missingFacts(array $v): array
    {
        $missing = [];
        foreach (['calories', 'protein', 'carbs', 'fat', 'sugar'] as $f) {
            if ($v[$f] === null) $missing[] = $f;
        }
        if ($v['label']['saturatedFat'] === null) $missing[] = 'saturatedFat';
        if ($v['label']['sodium'] === null) $missing[] = 'sodium';
        // Same order as the TypeScript list: calories, protein, carbs, fat, sugar, saturatedFat, sodium.
        return $missing;
    }

    /** Calories from macros (4/4/9) when a source gives macros but no energy. */
    public static function withCalories(array $v): array
    {
        if ($v['calories'] !== null || $v['protein'] === null || $v['carbs'] === null || $v['fat'] === null) return $v;
        $v['calories'] = Js::round($v['protein'] * 4 + $v['carbs'] * 4 + $v['fat'] * 9);
        return $v;
    }

    /** Stored JSON -> values with every key present. */
    public static function normalize($values): array
    {
        $v = is_array($values) ? $values : (json_decode((string) $values, true) ?: []);
        $label = $v['label'] ?? [];
        return [
            'basisGrams' => 100,
            'calories' => $v['calories'] ?? null,
            'protein' => $v['protein'] ?? null,
            'carbs' => $v['carbs'] ?? null,
            'fat' => $v['fat'] ?? null,
            'fiber' => $v['fiber'] ?? null,
            'sugar' => $v['sugar'] ?? null,
            'servingGrams' => $v['servingGrams'] ?? null,
            'label' => [
                'saturatedFat' => $label['saturatedFat'] ?? null,
                'transFat' => $label['transFat'] ?? null,
                'addedSugar' => $label['addedSugar'] ?? null,
                'sodium' => $label['sodium'] ?? null,
                'cholesterol' => $label['cholesterol'] ?? null,
                'micronutrients' => $label['micronutrients'] ?? [],
                'ingredients' => $label['ingredients'] ?? null,
                'allergens' => $label['allergens'] ?? [],
                'additives' => $label['additives'] ?? [],
                'novaGroup' => $label['novaGroup'] ?? null,
                'nutriScoreDeclared' => $label['nutriScoreDeclared'] ?? null,
                'isBeverage' => $label['isBeverage'] ?? false,
                'proteinSource' => $label['proteinSource'] ?? null,
                'foodCategory' => $label['foodCategory'] ?? null,
            ],
            'brandName' => $v['brandName'] ?? null,
            'barcode' => $v['barcode'] ?? null,
        ];
    }

    /** For JSON output: an empty micronutrients map is an object, not a list. */
    public static function toJson(array $v): array
    {
        if (isset($v['label']) && empty($v['label']['micronutrients'])) $v['label']['micronutrients'] = new \stdClass();
        return $v;
    }
}
