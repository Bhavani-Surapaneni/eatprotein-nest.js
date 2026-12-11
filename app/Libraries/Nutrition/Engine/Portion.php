<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Complete nutrition for any amount: macros, label facts and vitamins /
 * minerals scaled from the profile basis to the grams asked for (a pack,
 * N servings, a whole kit, 37 g...). Null = not on record, never zero.
 */
class Portion
{
    private const LABEL_FACTS = ['saturatedFat', 'transFat', 'addedSugar', 'sodium', 'cholesterol'];
    /** Facts in mg are whole numbers on a label; grams keep one decimal. */
    private const WHOLE = ['sodium', 'cholesterol'];

    /** Small vitamin amounts (µg of B12) need more decimals than large ones. */
    private static function roundAmount($value): float
    {
        return Js::roundTo($value, $value < 1 ? 3 : ($value < 10 ? 2 : 1));
    }

    private static function micronutrientsOf(array $profile): array
    {
        $raw = $profile['micronutrients'] ?? null;
        return is_array($raw) ? $raw : [];
    }

    private static function micronutrientList(array $amounts): array
    {
        $list = [];
        foreach (Micronutrients::ALL as $code => $m) {
            if (!Js::isNumber($amounts[$code] ?? null)) continue;
            $amount = self::roundAmount($amounts[$code]);
            $list[] = [
                'code' => $code,
                'name' => $m['name'],
                'unit' => $m['unit'],
                'amount' => $amount,
                'rdaPct' => Js::round(($amount / $m['rda']) * 100),
            ];
        }
        return $list;
    }

    /** Everything known about `grams` of the food. */
    public static function scaleFacts(array $profile, $grams): array
    {
        $factor = $grams / $profile['basisGrams'];
        $macros = NutritionEngine::scaleMacros($profile, $grams);

        $label = [];
        foreach (self::LABEL_FACTS as $key) {
            $value = $profile[$key] ?? null;
            $label[$key] = $value === null ? null : Js::roundTo($value * $factor, in_array($key, self::WHOLE, true) ? 0 : 1);
        }

        $scaled = [];
        foreach (self::micronutrientsOf($profile) as $code => $v) {
            if (Js::isNumber($v)) $scaled[$code] = $v * $factor;
        }

        return array_merge(
            [
                'grams' => Js::roundTo($grams, 1),
                'calories' => $macros['calories'],
                'protein' => $macros['protein'],
                'carbs' => $macros['carbs'],
                'fat' => $macros['fat'],
                'fiber' => $macros['fiber'],
                'sugar' => $macros['sugar'],
            ],
            $label,
            ['micronutrients' => self::micronutrientList($scaled)]
        );
    }

    /** Totals for a meal or cart. A fact missing for some items is summed over the rest and listed. */
    public static function sumFacts(array $items): array
    {
        $incomplete = [];
        $total = function (string $key, int $dp) use ($items, &$incomplete) {
            $known = [];
            foreach ($items as $i) if (($i[$key] ?? null) !== null) $known[] = $i[$key];
            if (count($known) < count($items) && count($known) > 0) $incomplete[$key] = true;
            if (!$known) return null;
            $sum = 0;
            foreach ($known as $v) $sum += $v;
            return Js::roundTo($sum, $dp);
        };

        $micros = [];
        foreach (Micronutrients::codes() as $code) {
            $known = [];
            foreach ($items as $i) {
                foreach ($i['micronutrients'] as $m) if ($m['code'] === $code) $known[] = $m['amount'];
            }
            if (!$known) continue;
            if (count($known) < count($items)) $incomplete[$code] = true;
            $sum = 0;
            foreach ($known as $v) $sum += $v;
            $micros[$code] = $sum;
        }

        $sum = function (string $key, int $dp) use ($items) {
            $s = 0;
            foreach ($items as $i) $s += $i[$key];
            return Js::roundTo($s, $dp);
        };

        $result = [
            'grams' => $sum('grams', 1),
            'calories' => $sum('calories', 0),
            'protein' => $sum('protein', 1),
            'carbs' => $sum('carbs', 1),
            'fat' => $sum('fat', 1),
            'fiber' => $total('fiber', 1),
            'sugar' => $total('sugar', 1),
            'saturatedFat' => $total('saturatedFat', 1),
            'transFat' => $total('transFat', 1),
            'addedSugar' => $total('addedSugar', 1),
            'sodium' => $total('sodium', 0),
            'cholesterol' => $total('cholesterol', 0),
            'micronutrients' => self::micronutrientList($micros),
        ];
        $result['incompleteFacts'] = array_map('strval', array_keys($incomplete));
        return $result;
    }
}
