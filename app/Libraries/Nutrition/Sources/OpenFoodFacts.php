<?php

namespace App\Libraries\Nutrition\Sources;

use App\Libraries\Nutrition\Engine\Additives;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\Micronutrients;

/**
 * Open Food Facts (https://world.openfoodfacts.org) -> our label fields.
 * Pure mapping, so it is unit-testable against saved API payloads.
 *
 * OFF normalises nutriments to grams per 100 g/ml (`*_100g`); we store
 * sodium/cholesterol in mg and vitamins/minerals in the units of Micronutrients.
 */
class OpenFoodFacts
{
    /** Fields requested from the OFF API (keeps responses small). */
    public const FIELDS = 'code,product_name,product_name_en,brands,image_front_url,serving_quantity,categories_tags,countries_tags,nutriments,ingredients_text,ingredients_text_en,additives_tags,allergens_tags,nova_group,nutriscore_grade';

    /**
     * OFF category tags -> ours; first match wins, so the more processed
     * categories come first.
     */
    private const FOOD_CATEGORIES = [
        ['SWEET', ['en:confectioneries', 'en:chocolates', 'en:candies', 'en:desserts', 'en:ice-creams', 'en:indian-sweets']],
        ['BAKERY', ['en:biscuits', 'en:cookies', 'en:cakes', 'en:breads', 'en:pastries', 'en:biscuits-and-cakes']],
        ['BREAKFAST_CEREAL', ['en:breakfast-cereals']],
        ['SNACK', ['en:salty-snacks', 'en:chips-and-fries', 'en:crisps', 'en:snacks']],
        ['READY_MEAL', ['en:meals', 'en:prepared-meals', 'en:instant-noodles', 'en:noodles']],
        ['PROCESSED_MEAT', ['en:sausages', 'en:hams', 'en:prepared-meats', 'en:cured-meats']],
        ['SUPPLEMENT', ['en:dietary-supplements', 'en:bodybuilding-supplements', 'en:protein-powders']],
        ['OIL_FAT', ['en:fats', 'en:vegetable-oils', 'en:ghee', 'en:butters']],
        ['DAIRY', ['en:dairies', 'en:milks', 'en:yogurts', 'en:cheeses', 'en:paneer']],
        ['BEVERAGE', ['en:beverages']],
        ['EGG', ['en:eggs']],
        ['FISH', ['en:fishes', 'en:seafood']],
        ['MEAT', ['en:meats', 'en:poultries']],
        ['NUT_SEED', ['en:nuts', 'en:seeds']],
        ['LEGUME', ['en:legumes', 'en:pulses']],
        ['FRUIT', ['en:fruits']],
        ['VEGETABLE', ['en:vegetables']],
        ['WHOLE_GRAIN', ['en:whole-grain-flours', 'en:oat-flakes', 'en:millets']],
        ['REFINED_GRAIN', ['en:rices', 'en:flours', 'en:pastas', 'en:cereals-and-their-products']],
    ];

    public static function foodCategory(?array $tags): ?string
    {
        $tags = $tags ?? [];
        foreach (self::FOOD_CATEGORIES as [$category, $match]) {
            if (array_intersect($match, $tags)) return $category;
        }
        return null;
    }

    private const ALLERGENS = [
        'en:gluten' => 'GLUTEN',
        'en:milk' => 'MILK',
        'en:eggs' => 'EGG',
        'en:peanuts' => 'PEANUT',
        'en:nuts' => 'TREE_NUT',
        'en:soybeans' => 'SOY',
        'en:fish' => 'FISH',
        'en:crustaceans' => 'CRUSTACEAN',
        'en:sulphur-dioxide-and-sulphites' => 'SULPHITE',
    ];

    private const MICRONUTRIENTS = [
        'vitaminA' => 'vitamin-a',
        'vitaminD' => 'vitamin-d',
        'vitaminE' => 'vitamin-e',
        'vitaminC' => 'vitamin-c',
        'thiamine' => 'vitamin-b1',
        'riboflavin' => 'vitamin-b2',
        'niacin' => 'vitamin-pp',
        'vitaminB6' => 'vitamin-b6',
        'folate' => 'vitamin-b9',
        'vitaminB12' => 'vitamin-b12',
        'vitaminK' => 'vitamin-k',
        'pantothenicAcid' => 'pantothenic-acid',
        'biotin' => 'biotin',
        'choline' => 'choline',
        'calcium' => 'calcium',
        'iron' => 'iron',
        'zinc' => 'zinc',
        'magnesium' => 'magnesium',
        'potassium' => 'potassium',
        'phosphorus' => 'phosphorus',
        'iodine' => 'iodine',
        'selenium' => 'selenium',
        'copper' => 'copper',
        'manganese' => 'manganese',
    ];

    private const GRAMS_TO_UNIT = ['mg' => 1e3, 'µg' => 1e6];
    private const KJ_PER_KCAL = 4.184;

    /** A non-negative number, or null; a blank must stay unknown, not become "0 g". */
    public static function num($value): ?float
    {
        if (is_string($value)) {
            $t = trim($value);
            if ($t === '' || !is_numeric($t)) return null;
            $value = (float) $t;
        }
        return (is_int($value) || is_float($value)) && is_finite($value) && $value >= 0 ? (float) $value : null;
    }

    /** name, imageUrl, url, values, missing */
    public static function map(array $product): array
    {
        $n = $product['nutriments'] ?? [];
        $raw = function (string $key) use ($n) { return self::num($n["{$key}_100g"] ?? null); };
        // Open Food Facts keeps per-100 g values unrounded; grams only are rounded here.
        $g = function (string $key) use ($raw) {
            $v = $raw($key);
            return $v === null ? null : Js::roundTo($v, 2);
        };

        $kcal = $g('energy-kcal') ?? ($g('energy') === null ? null : Js::roundTo($g('energy') / self::KJ_PER_KCAL, 0));
        $sodiumG = $raw('sodium') ?? ($raw('salt') === null ? null : $raw('salt') / 2.5);
        $cholesterolG = $raw('cholesterol');

        $micronutrients = [];
        foreach (self::MICRONUTRIENTS as $code => $offKey) {
            $grams = $raw($offKey);
            if ($grams !== null) {
                $micronutrients[$code] = Js::roundTo($grams * self::GRAMS_TO_UNIT[Micronutrients::ALL[$code]['unit']], 2);
            }
        }

        $nova = self::num($product['nova_group'] ?? null);
        $grade = isset($product['nutriscore_grade']) && is_string($product['nutriscore_grade']) ? strtoupper($product['nutriscore_grade']) : null;
        $ingredients = Additives::trim((string) (($product['ingredients_text_en'] ?? '') ?: ($product['ingredients_text'] ?? '') ?: ''));

        $allergens = [];
        foreach ($product['allergens_tags'] ?? [] as $tag) {
            if (isset(self::ALLERGENS[$tag])) $allergens[] = self::ALLERGENS[$tag];
        }
        $additives = [];
        foreach ($product['additives_tags'] ?? [] as $tag) {
            $code = Additives::normalize(preg_replace('/^en:e/i', '', $tag));
            if ($code !== null) $additives[] = $code;
        }

        $categories = $product['categories_tags'] ?? [];
        $values = LabelValues::withCalories([
            'basisGrams' => 100,
            'calories' => $kcal,
            'protein' => $g('proteins'),
            'carbs' => $g('carbohydrates'),
            'fat' => $g('fat'),
            'fiber' => $g('fiber'),
            'sugar' => $g('sugars'),
            'servingGrams' => self::num($product['serving_quantity'] ?? null) ?: null,
            'label' => [
                'saturatedFat' => $g('saturated-fat'),
                'transFat' => $g('trans-fat'),
                'addedSugar' => $g('added-sugars'),
                'sodium' => $sodiumG === null ? null : Js::roundTo($sodiumG * 1000, 1),
                'cholesterol' => $cholesterolG === null ? null : Js::roundTo($cholesterolG * 1000, 1),
                'micronutrients' => $micronutrients,
                'ingredients' => $ingredients !== '' ? $ingredients : null,
                'allergens' => Js::unique($allergens),
                'additives' => Js::sortStrings(Js::unique($additives)),
                'novaGroup' => $nova !== null && $nova >= 1 && $nova <= 4 ? (int) $nova : null,
                'nutriScoreDeclared' => $grade && preg_match('/^[A-E]$/D', $grade) ? $grade : null,
                'isBeverage' => in_array('en:beverages', $categories, true),
                'proteinSource' => null,
                'foodCategory' => self::foodCategory($categories),
            ],
            'brandName' => self::brandOf($product),
            'barcode' => $product['code'] ?? null,
        ]);

        return [
            'name' => ($product['product_name_en'] ?? '') ?: (($product['product_name'] ?? '') ?: null),
            'imageUrl' => $product['image_front_url'] ?? null,
            'url' => !empty($product['code']) ? "https://world.openfoodfacts.org/product/{$product['code']}" : null,
            'values' => $values,
            // Facts needed for a grade that the admin still has to enter
            'missing' => LabelValues::missingFacts($values),
        ];
    }

    private static function brandOf(array $product): ?string
    {
        $brands = $product['brands'] ?? null;
        if ($brands === null) return null;
        $list = is_array($brands) ? $brands : explode(',', (string) $brands);
        $first = Additives::trim((string) ($list[0] ?? ''));
        return $first !== '' ? $first : null;
    }
}
