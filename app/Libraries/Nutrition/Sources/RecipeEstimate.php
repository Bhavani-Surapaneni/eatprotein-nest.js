<?php

namespace App\Libraries\Nutrition\Sources;

use App\Libraries\Nutrition\Engine\Additives;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\Micronutrients;

/**
 * Nutrition of a mixed product (masala, ready mix, home-style dish) worked
 * out from what goes into it: each ingredient's share of the weight times
 * its per-100 g values, added up. Shares come from the ingredient list
 * ("Rice 60%, Moong dal 30%, Ghee 5%, Salt") or weights ("Rice 600 g, ...").
 *
 * This is the product as mixed from raw ingredients: cooking changes water
 * and so every value per 100 g, so a cooked dish is an estimate an expert
 * must check. Pure; values per 100 g.
 */
class RecipeEstimate
{
    public const MAX_INGREDIENTS = 15;
    /** Shares may add up to a little more or less than 100 % (label rounding). */
    private const SHARE_TOLERANCE = 5;
    /** An ingredient this small lacking a value counts as 0 for it (salt, spices). */
    public const MINOR_SHARE = 0.05;

    private const PERCENT = '/(\d+(?:\.\d+)?)\s*%/';
    private const WEIGHT = '/(\d+(?:\.\d+)?)\s*(kg|g|gm|gms|grams?|ml|l|ltr|litres?)\b/i';
    private const GRAMS = ['kg' => 1000, 'l' => 1000, 'ltr' => 1000, 'litre' => 1000, 'litres' => 1000];

    private static function cleanName(string $raw): string
    {
        $text = preg_replace(self::PERCENT, '', $raw, 1);
        $text = preg_replace(self::WEIGHT, '', $text, 1);
        $text = preg_replace('/\(.*?\)|\[.*?\]/', '', $text);
        $text = preg_replace('/^\s*ingredients?\s*:/i', '', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        return Additives::trim($text);
    }

    /**
     * "Rice 60%, Moong dal 30%, Ghee 5%, Salt" -> [{name, share}]. One
     * ingredient may be left without a share: it is the rest. Weights work
     * the same way, all or none. Throws RecipeError on a bad list.
     */
    public static function parse(string $text): array
    {
        $parts = [];
        foreach (Additives::splitTopLevel($text) as $raw) {
            $name = self::cleanName($raw);
            if ($name === '') continue;
            // A share inside brackets belongs to the ingredient: "Ghee (5%)".
            $percent = preg_match(self::PERCENT, $raw, $pct) ? (float) $pct[1] : null;
            $grams = preg_match(self::WEIGHT, $raw, $w) ? (float) $w[1] * (self::GRAMS[strtolower($w[2])] ?? 1) : null;
            $parts[] = ['name' => $name, 'percent' => $percent, 'grams' => $grams];
        }

        if (!$parts) throw new RecipeError('List the ingredients, e.g. "Rice 60%, Moong dal 30%, Ghee 5%, Salt"');
        if (count($parts) > self::MAX_INGREDIENTS) {
            throw new RecipeError('At most ' . self::MAX_INGREDIENTS . ' ingredients; group the spices as one "spices" line');
        }

        if (Js::every($parts, function ($p) { return $p['grams'] !== null; })) {
            $total = 0;
            foreach ($parts as $p) $total += $p['grams'];
            if ($total <= 0) throw new RecipeError('The weights add up to 0');
            return array_map(function ($p) use ($total) { return ['name' => $p['name'], 'share' => $p['grams'] / $total]; }, $parts);
        }

        $open = Js::filter($parts, function ($p) { return $p['percent'] === null; });
        $given = 0;
        foreach ($parts as $p) $given += $p['percent'] ?? 0;
        if (count($open) > 1) {
            throw new RecipeError('Give a % (or a weight) for every ingredient but one; missing for '
                . implode(', ', array_map(function ($p) { return $p['name']; }, $open)));
        }
        if (count($open) === 1 && $given >= 100) {
            throw new RecipeError('The other ingredients already make ' . Js::num($given) . "%: nothing is left for {$open[0]['name']}");
        }
        if (!$open && abs($given - 100) > self::SHARE_TOLERANCE) {
            throw new RecipeError('The percentages add up to ' . Js::num($given) . '%, not 100%');
        }
        $total = $open ? 100 : $given;
        return array_map(function ($p) use ($given, $total) {
            return ['name' => $p['name'], 'share' => ($p['percent'] ?? 100 - $given) / $total];
        }, $parts);
    }

    private const SUMMED = ['calories', 'protein', 'carbs', 'fat', 'fiber', 'sugar', 'saturatedFat', 'transFat', 'addedSugar', 'sodium', 'cholesterol'];

    /**
     * Adds up the parts ({name, share, values}) by share. Energy and macros
     * need every ingredient; a fact a small ingredient lacks counts as 0 for
     * it, one a larger ingredient lacks stays unknown.
     */
    public static function sum(array $parts, string $ingredientsText): array
    {
        $unfound = array_map(function ($p) { return $p['name']; }, Js::filter($parts, function ($p) { return !$p['values']; }));
        if ($unfound) throw new RecipeError('No nutrition found for ' . implode(', ', $unfound) . ': enter the values by hand');

        $flats = array_map(function ($p) { return Merge::flatten($p['values']); }, $parts);
        $fields = array_merge(self::SUMMED, array_map(function ($c) { return "micronutrients.$c"; }, Micronutrients::codes()));
        $totals = [];
        $assumed = [];
        $unknown = [];

        foreach ($fields as $field) {
            $lacking = [];
            foreach ($parts as $i => $p) if ($flats[$i][$field] === null) $lacking[] = $p;
            $core = in_array($field, ['calories', 'protein', 'carbs', 'fat'], true);
            if (Js::some($lacking, function ($p) use ($core) { return $core || $p['share'] >= self::MINOR_SHARE; })) {
                $totals[$field] = null;
                // Only report vitamins and minerals some ingredient actually has.
                if (count($lacking) < count($parts)) {
                    $unknown[] = ['field' => $field, 'missingIn' => array_map(function ($p) { return $p['name']; }, $lacking)];
                }
                continue;
            }
            if (count($lacking) === count($parts)) {
                $totals[$field] = null;
                continue;
            }
            foreach ($lacking as $p) $assumed[$p['name']][] = str_replace('micronutrients.', '', $field);
            $sum = 0;
            foreach ($parts as $i => $p) $sum += $p['share'] * ($flats[$i][$field] ?? 0);
            $totals[$field] = Js::roundTo($sum, 2);
        }

        $micronutrients = [];
        foreach (Micronutrients::codes() as $c) {
            $v = $totals["micronutrients.$c"];
            if (Js::isNumber($v)) $micronutrients[$c] = $v;
        }

        $whole = function ($v) { return $v === null ? null : Js::round($v); };
        $assumedZero = [];
        foreach ($assumed as $name => $list) $assumedZero[] = "$name: " . implode(', ', $list);

        return [
            'values' => [
                'basisGrams' => 100,
                'calories' => $whole($totals['calories']),
                'protein' => $totals['protein'],
                'carbs' => $totals['carbs'],
                'fat' => $totals['fat'],
                'fiber' => $totals['fiber'],
                'sugar' => $totals['sugar'],
                'servingGrams' => null,
                'label' => [
                    'saturatedFat' => $totals['saturatedFat'],
                    'transFat' => $totals['transFat'],
                    'addedSugar' => $totals['addedSugar'],
                    'sodium' => $whole($totals['sodium']),
                    'cholesterol' => $whole($totals['cholesterol']),
                    'micronutrients' => $micronutrients,
                    'ingredients' => Additives::trim($ingredientsText),
                    'allergens' => [],
                    'additives' => [],
                    // Mixed from several foods: the ingredient text decides (Derive).
                    'novaGroup' => null,
                    'nutriScoreDeclared' => null,
                    'isBeverage' => false,
                    'proteinSource' => null,
                    'foodCategory' => null,
                ],
                'brandName' => null,
                'barcode' => null,
            ],
            'assumedZero' => $assumedZero,
            'unknown' => $unknown,
        ];
    }
}
