<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * WHO Nutrient Profile Model for the South-East Asia Region (WHO SEARO,
 * New Delhi 2017, ISBN 978-92-9022-544-7), the WHO model that covers India.
 *
 * A product "must not exceed on a per 100 g/ml basis any one of the
 * relevant thresholds for that food product category" (section 2.4).
 * Thresholds are copied from the table in section 2.5; sodium is converted
 * from g to mg. Where the table gives a total sugars threshold but no added
 * sugars one, total sugars is the limit (footnote l).
 */
class WhoSearo
{
    public const NUTRIENT_NAMES = [
        'totalFat' => 'total fat',
        'saturatedFat' => 'saturated fat',
        'totalSugars' => 'total sugars',
        'addedSugars' => 'added sugars',
        'sodium' => 'sodium',
        'energy' => 'energy',
    ];

    public const NUTRIENT_UNITS = [
        'totalFat' => 'g',
        'saturatedFat' => 'g',
        'totalSugars' => 'g',
        'addedSugars' => 'g',
        'sodium' => 'mg',
        'energy' => 'kcal',
    ];

    /** Maximum per 100 g / 100 ml; g, except sodium (mg) and energy (kcal). */
    public const CATEGORIES = [
        '1' => ['code' => '1', 'name' => 'Confectionery', 'limits' => ['totalFat' => 8, 'totalSugars' => 6, 'energy' => 230]],
        '2' => ['code' => '2', 'name' => 'Fine bakery wares', 'limits' => ['totalFat' => 8, 'totalSugars' => 6, 'sodium' => 250, 'energy' => 230]],
        '3' => ['code' => '3', 'name' => 'Bread and ordinary bakery wares', 'limits' => ['totalFat' => 8, 'totalSugars' => 6, 'sodium' => 250]],
        '4' => ['code' => '4', 'name' => 'Cereals', 'limits' => ['totalFat' => 12, 'totalSugars' => 9, 'sodium' => 350]],
        '5a' => ['code' => '5a', 'name' => 'Savoury snacks', 'limits' => ['totalFat' => 8, 'addedSugars' => 0, 'sodium' => 250, 'energy' => 230]],
        '5b' => ['code' => '5b', 'name' => 'Processed nuts', 'limits' => ['addedSugars' => 0, 'sodium' => 50]],
        '6a' => ['code' => '6a', 'name' => 'Juices', 'limits' => ['totalSugars' => 6, 'addedSugars' => 0]],
        '6b' => ['code' => '6b', 'name' => 'Milk and dairy-based drinks', 'limits' => ['totalFat' => 7, 'addedSugars' => 0]],
        '6c' => ['code' => '6c', 'name' => 'Water-based flavoured drinks', 'limits' => ['totalSugars' => 2, 'sodium' => 300]],
        '6d' => ['code' => '6d', 'name' => 'Coffee, tea, herbal infusions', 'limits' => ['totalSugars' => 2]],
        '6e' => ['code' => '6e', 'name' => 'Cereal, grain and nut-based beverages', 'limits' => ['totalSugars' => 6, 'sodium' => 200]],
        '7' => ['code' => '7', 'name' => 'Frozen dairy desserts and edible ices', 'limits' => ['totalFat' => 8, 'totalSugars' => 12, 'sodium' => 100, 'energy' => 230]],
        '8' => ['code' => '8', 'name' => 'Curded dairy-based desserts', 'limits' => ['totalFat' => 7, 'totalSugars' => 6, 'sodium' => 100, 'energy' => 230]],
        '9' => ['code' => '9', 'name' => 'Cheese and analogues (incl. paneer)', 'limits' => ['totalFat' => 20, 'addedSugars' => 0, 'sodium' => 600]],
        '10' => ['code' => '10', 'name' => 'Composite foods (ready meals)', 'limits' => ['totalFat' => 8, 'saturatedFat' => 3.5, 'totalSugars' => 9, 'sodium' => 350]],
        '11' => ['code' => '11', 'name' => 'Fats, oils and fat emulsions', 'limits' => ['saturatedFat' => 35, 'sodium' => 100]],
        '12' => ['code' => '12', 'name' => 'Pasta, noodles and like products', 'limits' => ['totalFat' => 3, 'sodium' => 250]],
        '13' => ['code' => '13', 'name' => 'Fresh and frozen meat, poultry, fish and seafood', 'limits' => ['totalFat' => 15]],
        '14a' => ['code' => '14a', 'name' => 'Processed meat, poultry and game', 'limits' => ['totalFat' => 8, 'sodium' => 400]],
        '14b' => ['code' => '14b', 'name' => 'Processed fish and seafood', 'limits' => ['totalFat' => 8, 'saturatedFat' => 3, 'sodium' => 400]],
        '15' => ['code' => '15', 'name' => 'Fresh or frozen fruits, vegetables, legumes, nuts and seeds', 'limits' => [], 'permitted' => true],
        '16' => ['code' => '16', 'name' => 'Processed fruits and vegetables', 'limits' => ['addedSugars' => 0, 'sodium' => 400]],
        '17' => ['code' => '17', 'name' => 'Solid-form soybean products', 'limits' => ['totalFat' => 12, 'totalSugars' => 5, 'addedSugars' => 0, 'sodium' => 100]],
        '18' => ['code' => '18', 'name' => 'Sauces, dips and dressings', 'limits' => ['totalFat' => 12, 'totalSugars' => 10, 'sodium' => 300]],
    ];

    /**
     * Non-sugar sweeteners as the SEARO model's glossary defines them:
     * artificial, natural (steviol glycosides) and polyols. Any of them
     * excludes the product (section 2.3).
     */
    private const NON_SUGAR_SWEETENERS = '/^INS (420|421|950|951|952|953|954|955|960[a-d]?|961|962|965|966|967|968|969)/i';

    /** Section 2.3: trans fat over 1 % of energy, or 0.5 g in one serving. */
    private const TRANS_FAT_PER_SERVING_G = 0.5;

    /** Ruminant fat in milk, cheese and meat is natural trans fat, not industrial. */
    private const NATURAL_TRANS_FAT = ['6b', '9', '13'];

    /** The SEARO category for an EatProtein food category; null when the model does not cover it. */
    public static function categoryFor(string $category, array $hints): ?string
    {
        $isBeverage = !empty($hints['isBeverage']);
        $nova = $hints['nova'] ?? null;
        $proteinSource = $hints['proteinSource'] ?? null;
        $processed = $nova === 3 || $nova === 4;
        switch ($category) {
            case 'FRUIT':
            case 'VEGETABLE':
                return $isBeverage ? '6a' : ($nova === 1 ? '15' : '16');
            case 'LEGUME':
                if ($isBeverage) return '6e';
                if ($nova === 1) return '15';
                return $proteinSource === 'SOY' ? '17' : '16';
            case 'WHOLE_GRAIN':
            case 'REFINED_GRAIN':
            case 'BREAKFAST_CEREAL':
                return $isBeverage ? '6e' : '4';
            case 'NUT_SEED':
                return $isBeverage ? '6e' : ($nova === 1 ? '15' : '5b');
            case 'DAIRY':
                return $isBeverage ? '6b' : '9';
            case 'MEAT':
                return $processed ? '14a' : '13';
            case 'FISH':
                return $processed ? '14b' : '13';
            case 'OIL_FAT':
                return '11';
            case 'BEVERAGE':
                return '6c';
            case 'SNACK':
                return '5a';
            case 'BAKERY':
                return '2';
            case 'READY_MEAL':
                return '10';
            case 'PROCESSED_MEAT':
                return '14a';
            case 'SWEET':
                return '1';
            default:
                // EGG, SUPPLEMENT
                return null;
        }
    }

    /**
     * Checks a product (values per 100 g / 100 ml) against its SEARO category thresholds.
     * Input: calories, fat, sugar?, saturatedFat?, addedSugar?, sodium? (mg),
     * transFat?, naturalTransFat?, additives?, servingGrams?.
     * Status: PASS, FAIL, INCOMPLETE, NOT_COVERED or UNKNOWN_CATEGORY.
     */
    public static function profile(array $input, ?string $category, array $hints): array
    {
        if (!$category) return ['status' => 'UNKNOWN_CATEGORY', 'category' => null, 'checks' => [], 'exclusions' => []];
        $code = self::categoryFor($category, $hints);
        if (!$code) return ['status' => 'NOT_COVERED', 'category' => null, 'checks' => [], 'exclusions' => []];
        $who = self::CATEGORIES[$code];

        // Unprocessed food has no added sugar.
        $addedSugar = $input['addedSugar'] ?? (($hints['nova'] ?? null) === 1 ? 0 : null);
        $values = [
            'totalFat' => $input['fat'],
            'saturatedFat' => $input['saturatedFat'] ?? null,
            'totalSugars' => $input['sugar'] ?? null,
            'addedSugars' => $addedSugar,
            'sodium' => $input['sodium'] ?? null,
            'energy' => $input['calories'],
        ];
        $checks = [];
        foreach ($who['limits'] as $nutrient => $limit) {
            $value = $values[$nutrient];
            $checks[] = ['nutrient' => $nutrient, 'limit' => $limit, 'value' => $value, 'exceeds' => $value === null ? null : $value > $limit];
        }

        $exclusions = [];
        // More than 1% of energy, or 0.5 g a serving, from industrially produced trans fat.
        $transFat = $input['transFat'] ?? 0;
        if (!in_array($code, self::NATURAL_TRANS_FAT, true) && empty($input['naturalTransFat'])) {
            $serving = $input['servingGrams'] ?? null;
            $perServing = $serving ? ($transFat * $serving) / 100 : 0;
            if ($transFat * 9 > $input['calories'] * 0.01) {
                $exclusions[] = 'Trans fat above 1% of energy (' . Js::num($input['transFat'] ?? null) . ' g per 100 g)';
            } elseif ($perServing > self::TRANS_FAT_PER_SERVING_G) {
                $exclusions[] = 'Trans fat above ' . Js::num(self::TRANS_FAT_PER_SERVING_G) . ' g a serving (' . Js::num(Js::round($perServing * 100) / 100) . ' g)';
            }
        }
        $sweeteners = Js::filter($input['additives'] ?? [], function ($a) {
            return preg_match(self::NON_SUGAR_SWEETENERS, $a) === 1;
        });
        if ($sweeteners) $exclusions[] = 'Contains non-sugar sweetener (' . implode(', ', $sweeteners) . ')';

        $exceeds = Js::some($checks, function ($c) { return $c['exceeds'] === true; });
        $missing = Js::some($checks, function ($c) { return $c['exceeds'] === null; });
        if (!empty($who['permitted'])) {
            $status = $exclusions ? 'FAIL' : 'PASS';
        } else {
            $status = ($exclusions || $exceeds) ? 'FAIL' : ($missing ? 'INCOMPLETE' : 'PASS');
        }

        return ['status' => $status, 'category' => ['code' => $who['code'], 'name' => $who['name']], 'checks' => $checks, 'exclusions' => $exclusions];
    }

    /** "sodium 520 mg (WHO limit 350 mg)" */
    public static function describeCheck(array $check): string
    {
        $unit = self::NUTRIENT_UNITS[$check['nutrient']];
        return self::NUTRIENT_NAMES[$check['nutrient']] . ' ' . Js::num($check['value']) . " $unit (WHO limit " . Js::num($check['limit']) . " $unit)";
    }
}
