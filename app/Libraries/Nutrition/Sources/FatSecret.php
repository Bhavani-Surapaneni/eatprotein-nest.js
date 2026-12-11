<?php

namespace App\Libraries\Nutrition\Sources;

use App\Libraries\Nutrition\Engine\Js;

/**
 * FatSecret Platform API (https://platform.fatsecret.com) foods -> our label
 * fields. Generic foods and branded products, including many Indian dishes,
 * found by name. Basic tier: foods.search (v1) and food.get.v5, which gives
 * vitamin A, C, D, calcium and iron as amounts (v1 gave them as % daily value).
 * All numbers come back as strings.
 */
class FatSecret
{
    /** FatSecret returns a single item as an object instead of a one-item array. */
    public static function asArray($value): array
    {
        if ($value === null) return [];
        if (is_array($value) && (array_keys($value) === range(0, count($value) - 1) || $value === [])) return $value;
        return [$value];
    }

    private static function num($value): ?float
    {
        if ($value === null || $value === '') return null;
        if (!is_numeric($value)) return null;
        $n = (float) $value;
        return is_finite($n) && $n >= 0 ? $n : null;
    }

    private static function metricAmount(array $s): ?float
    {
        $unit = strtolower($s['metric_serving_unit'] ?? '');
        $amount = self::num($s['metric_serving_amount'] ?? null);
        return ($unit === 'g' || $unit === 'ml') && $amount ? $amount : null;
    }

    /**
     * The serving to scale to 100 g/ml: an exact 100 g/ml one if listed, else
     * the default serving, else any serving with a metric weight.
     */
    public static function pickServing(array $servings): ?array
    {
        $metric = Js::filter($servings, function ($s) { return self::metricAmount($s) !== null; });
        return Js::find($metric, function ($s) { return self::metricAmount($s) == 100; })
            ?? Js::find($metric, function ($s) { return ($s['is_default'] ?? null) === '1'; })
            ?? ($metric[0] ?? null);
    }

    /** name, externalId, brand, dataType, url, values, missing */
    public static function map(array $food): array
    {
        $servings = self::asArray($food['servings']['serving'] ?? null);
        $serving = self::pickServing($servings);
        $scale = $serving ? 100 / self::metricAmount($serving) : 0;
        $per100 = function ($value) use ($serving, $scale) {
            $n = $serving ? self::num($value) : null;
            return $n === null ? null : Js::roundTo($n * $scale, 2);
        };

        // v1 gives vitamins A/C, calcium and iron as % daily value: only potassium
        // is an absolute amount there. v5 gives them all as amounts.
        $micronutrients = [];
        $amounts = [['potassium', $serving['potassium'] ?? null]];
        if (($food['apiVersion'] ?? null) === 'v5') {
            $amounts = array_merge($amounts, [
                ['vitaminA', $serving['vitamin_a'] ?? null],
                ['vitaminC', $serving['vitamin_c'] ?? null],
                ['vitaminD', $serving['vitamin_d'] ?? null],
                ['calcium', $serving['calcium'] ?? null],
                ['iron', $serving['iron'] ?? null],
            ]);
        }
        foreach ($amounts as [$code, $value]) {
            $amount = $per100($value);
            if ($amount !== null) $micronutrients[$code] = $amount;
        }

        // A typical portion ("1 piece (45 g)") helps products not sold by weight.
        $portion = Js::find($servings, function ($s) {
            return ($s['is_default'] ?? null) === '1' && self::metricAmount($s) != 100;
        });
        $brandName = ($food['food_type'] ?? null) === 'Brand' ? (trim((string) ($food['brand_name'] ?? '')) ?: null) : null;

        $values = LabelValues::withCalories([
            'basisGrams' => 100,
            'calories' => $per100($serving['calories'] ?? null),
            'protein' => $per100($serving['protein'] ?? null),
            'carbs' => $per100($serving['carbohydrate'] ?? null),
            'fat' => $per100($serving['fat'] ?? null),
            'fiber' => $per100($serving['fiber'] ?? null),
            'sugar' => $per100($serving['sugar'] ?? null),
            'servingGrams' => $portion ? self::metricAmount($portion) : null,
            'label' => [
                'saturatedFat' => $per100($serving['saturated_fat'] ?? null),
                'transFat' => $per100($serving['trans_fat'] ?? null),
                'addedSugar' => $per100($serving['added_sugars'] ?? null),
                'sodium' => $per100($serving['sodium'] ?? null),
                'cholesterol' => $per100($serving['cholesterol'] ?? null),
                'micronutrients' => $micronutrients,
                'ingredients' => null,
                'allergens' => [],
                'additives' => [],
                'novaGroup' => null,
                'nutriScoreDeclared' => null,
                'isBeverage' => strtolower($serving['metric_serving_unit'] ?? '') === 'ml',
                'proteinSource' => null,
                'foodCategory' => null,
            ],
            'brandName' => $brandName,
            'barcode' => null,
        ]);

        return [
            'name' => $food['food_name'],
            'externalId' => (string) $food['food_id'],
            'brand' => $brandName,
            'dataType' => $food['food_type'] ?? null,
            'url' => $food['food_url'] ?? ('https://foods.fatsecret.com/calories-nutrition/search?q=' . Js::encodeURIComponent($food['food_name'])),
            'values' => $values,
            'missing' => LabelValues::missingFacts($values),
        ];
    }
}
