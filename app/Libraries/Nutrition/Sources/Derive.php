<?php

namespace App\Libraries\Nutrition\Sources;

use App\Libraries\Nutrition\Engine\Additives;
use App\Libraries\Nutrition\Engine\FoodCategory;
use App\Libraries\Nutrition\Engine\Js;

/**
 * Values that follow from what is already known, so an admin does not have
 * to type them: energy from the macros, nothing in a food that cannot have
 * it (no cholesterol in plants, no fibre in raw meat, no sugar without
 * carbohydrate), and what the ingredient text says (allergens, additives,
 * processing level, whether sugar was added).
 *
 * Only empty fields are filled, never a value a source or an admin gave.
 * Each filled field comes with the reason, shown to the admin as "calculated".
 */
class Derive
{
    /** Ingredients that are sugar added to the food (FSSAI "added sugars"). */
    private const ADDED_SUGAR = '/sugar|jaggery|\bgur\b|khandsari|misri|honey|syrup|molasses|treacle|dextrose|glucose|fructose|sucrose|maltose|invert|caramel|fruit juice concentrate/i';

    /** Ingredients that bring cholesterol into an otherwise plant food. */
    private const ANIMAL = '/ghee|butter|lard|tallow|\bmeat\b|chicken|mutton|beef|pork|gelatin/i';

    public const ENERGY_FORMULA = '4 × protein + 4 × carbohydrate + 9 × fat';

    /**
     * ctx: wholeFood (sold as the raw single food), form, foodCategory (the
     * store's category, else the source's). Returns values and calculated
     * (field -> why its value was calculated).
     */
    public static function values(array $input, array $ctx): array
    {
        $v = $input;
        $calculated = [];
        $text = Additives::trim((string) ($v['label']['ingredients'] ?? ''));
        $ingredients = !empty($ctx['wholeFood']) ? null : ($text !== '' ? $text : null);
        $category = ($ctx['foodCategory'] ?? null) ?? ($v['label']['foodCategory'] ?? null);

        $fill = function (string $field, $value, string $why) use (&$v, &$calculated) {
            if ($v[$field] !== null || $value === null) return;
            $v[$field] = $value;
            $calculated[$field] = $why;
        };
        $fillLabel = function (string $field, $value, string $why) use (&$v, &$calculated) {
            if ($v['label'][$field] !== null || $value === null) return;
            $v['label'][$field] = $value;
            $calculated[$field] = $why;
        };

        if ($v['protein'] !== null && $v['carbs'] !== null && $v['fat'] !== null) {
            $fill('calories', Js::round($v['protein'] * 4 + $v['carbs'] * 4 + $v['fat'] * 9), self::ENERGY_FORMULA);
        }

        // What the ingredient list says.
        if ($ingredients) {
            if (!$v['label']['allergens']) {
                $found = Additives::detectAllergens($ingredients);
                if ($found) {
                    $v['label']['allergens'] = $found;
                    $calculated['allergens'] = 'read from the ingredients';
                }
            }
            if (!$v['label']['additives']) {
                $found = Additives::extract($ingredients);
                if ($found) {
                    $v['label']['additives'] = $found;
                    $calculated['additives'] = 'INS numbers in the ingredients';
                }
            }
        }
        $fillLabel(
            'novaGroup',
            !empty($ctx['wholeFood']) ? 1 : Additives::estimateNova($ingredients, $v['label']['additives']),
            !empty($ctx['wholeFood']) ? 'sold as the whole, unprocessed food' : 'estimated from the ingredients'
        );
        $whole = !empty($ctx['wholeFood']) || $v['label']['novaGroup'] === 1;

        // Nothing to have: no carbohydrate means no sugar or fibre, no fat no saturated or trans fat.
        if ($v['carbs'] !== null && $v['carbs'] == 0) {
            $fill('sugar', 0, 'no carbohydrate');
            $fill('fiber', 0, 'no carbohydrate');
            $fillLabel('addedSugar', 0, 'no carbohydrate');
        }
        if ($v['fat'] !== null && $v['fat'] == 0) {
            $fillLabel('saturatedFat', 0, 'no fat');
            $fillLabel('transFat', 0, 'no fat');
        }

        $plant = $category !== null && in_array($category, FoodCategory::PLANT, true);
        $animalIngredient = $ingredients !== null && (
            preg_match(self::ANIMAL, $ingredients)
            || array_intersect(Additives::detectAllergens($ingredients), ['MILK', 'EGG', 'FISH', 'CRUSTACEAN'])
        );
        if ($plant && !$animalIngredient) $fillLabel('cholesterol', 0, 'plant food: no cholesterol');

        // Raw meat, fish, eggs, milk and oils have no fibre; a mix of them may.
        if ($category !== null && in_array($category, FoodCategory::NO_FIBER, true) && ($whole || $v['label']['novaGroup'] === 2)) {
            $fill('fiber', 0, 'animal food or oil: no fibre');
        }

        if ($whole) {
            $fillLabel('addedSugar', 0, 'whole food: nothing added');
            // Milk, meat and their fats have a little natural trans fat; plants none.
            if ($plant) $fillLabel('transFat', 0, 'unprocessed plant food: no trans fat');
        } elseif ($ingredients && !preg_match(self::ADDED_SUGAR, $ingredients)) {
            $fillLabel('addedSugar', 0, 'no sugar, jaggery, honey or syrup in the ingredients');
        }

        return ['values' => $v, 'calculated' => $calculated];
    }
}
