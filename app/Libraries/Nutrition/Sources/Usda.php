<?php

namespace App\Libraries\Nutrition\Sources;

use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\Micronutrients;

/**
 * USDA FoodData Central (https://fdc.nal.usda.gov) search results -> our
 * label fields. Used for generic foods (chicken, dal, vegetables) and mixed
 * dishes (FNDDS has biryani, dal, curries) that have no barcode.
 */
class Usda
{
    /** Generic and survey foods; "Branded" is US packaged food, not useful here. */
    public const DATA_TYPES = ['Foundation', 'SR Legacy', 'Survey (FNDDS)'];

    // USDA nutrient numbers (SR "nutr_no")
    private const N = [
        'energyKcal' => '208',
        'energyAtwaterGeneral' => '957',
        'protein' => '203',
        'carbs' => '205',
        'fat' => '204',
        'fiber' => '291',
        'sugars' => '269',
        'saturatedFat' => '606',
        'transFat' => '605',
        'sodium' => '307',
        'cholesterol' => '601',
    ];

    private const MICRO_NUMBERS = [
        'vitaminA' => '320', // RAE, µg
        'vitaminD' => '328', // D2 + D3, µg
        'vitaminE' => '323', // alpha-tocopherol, mg
        'vitaminC' => '401',
        'thiamine' => '404',
        'riboflavin' => '405',
        'niacin' => '406',
        'vitaminB6' => '415',
        'folate' => '435', // DFE, µg
        'vitaminB12' => '418',
        'vitaminK' => '430', // phylloquinone (K1), µg
        'pantothenicAcid' => '410',
        'biotin' => '416',
        'choline' => '421', // total choline
        'calcium' => '301',
        'iron' => '303',
        'zinc' => '309',
        'magnesium' => '304',
        'potassium' => '306',
        'phosphorus' => '305',
        'iodine' => '314',
        'selenium' => '317',
        'copper' => '312',
        'manganese' => '315',
    ];

    /** Unit conversion to the unit we store (g, mg or µg). */
    private const FACTOR = [
        'g' => ['G' => 1, 'MG' => 1e-3, 'UG' => 1e-6],
        'mg' => ['G' => 1e3, 'MG' => 1, 'UG' => 1e-3],
        'µg' => ['G' => 1e6, 'MG' => 1e3, 'UG' => 1],
        'kcal' => ['KCAL' => 1, 'KJ' => 1 / 4.184],
    ];

    private const PROTEIN_SOURCE_BY_CATEGORY = [
        ['/poultry|beef|pork|lamb|veal|game|sausages|luncheon|finfish|shellfish|fish|chicken|meat/i', 'MEAT_FISH'],
        ['/egg/i', 'EGG'],
        ['/dairy|milk|cheese|yogurt/i', 'DAIRY'],
        ['/legume/i', 'LEGUME'],
        ['/nut and seed|nuts|seeds/i', 'NUT_SEED'],
        ['/cereal|grain|pasta|baked|bread|rice(?! mixed)/i', 'CEREAL'],
    ];

    /** USDA food category (SR Legacy / Foundation names, FNDDS groups) -> ours; first match wins. */
    private const FOOD_CATEGORY_BY_USDA = [
        ['/sausage|luncheon|cold cut|frankfurter|bacon/i', 'PROCESSED_MEAT'],
        ['/beverage|soft drink|coffee|\btea\b|drink/i', 'BEVERAGE'],
        ['/sweets|candy|confection|chocolate|ice cream|dessert/i', 'SWEET'],
        ['/snack|chips|crackers/i', 'SNACK'],
        ['/breakfast cereal|ready-to-eat cereal/i', 'BREAKFAST_CEREAL'],
        ['/baked|bread|cookie|biscuit|cake|pastr/i', 'BAKERY'],
        ['/mixed dish|sandwich|pizza|soup|entree|meal/i', 'READY_MEAL'],
        ['/fats and oils|\boils?\b|butter|margarine/i', 'OIL_FAT'],
        ['/finfish|shellfish|fish|seafood/i', 'FISH'],
        ['/poultry|beef|pork|lamb|veal|game|meat|chicken/i', 'MEAT'],
        ['/milk|cheese|yogurt|dairy|cream/i', 'DAIRY'],
        ['/egg/i', 'EGG'],
        ['/legume|beans|lentil/i', 'LEGUME'],
        ['/nut and seed|nuts|seeds/i', 'NUT_SEED'],
        ['/fruit/i', 'FRUIT'],
        ['/vegetable/i', 'VEGETABLE'],
        ['/cereal grain|grain|pasta|rice/i', 'REFINED_GRAIN'],
    ];

    private const WHOLE_GRAIN = '/whole|brown|\boats?\b|millet|bajra|jowar|ragi|barley|quinoa|buckwheat|bulgur/i';

    /** The `foodCategory` of a search result: a string, or { description } on some endpoints. */
    private static function categoryText(array $food): string
    {
        $c = $food['foodCategory'] ?? '';
        return is_array($c) ? (string) ($c['description'] ?? '') : (string) $c;
    }

    public static function foodCategory(array $food): ?string
    {
        $description = (string) ($food['description'] ?? '');
        $usdaCategory = self::categoryText($food);
        // Fruit juice counts as a drink (WHO counts its sugar as free sugar).
        if (preg_match('/\bjuice\b/i', $description)) return 'BEVERAGE';
        if (preg_match('/dairy and egg/i', $usdaCategory)) return preg_match('/^egg/i', $description) ? 'EGG' : 'DAIRY';
        $category = null;
        foreach (self::FOOD_CATEGORY_BY_USDA as [$re, $c]) {
            if (preg_match($re, $usdaCategory)) { $category = $c; break; }
        }
        return $category === 'REFINED_GRAIN' && preg_match(self::WHOLE_GRAIN, $description) ? 'WHOLE_GRAIN' : $category;
    }

    private static function proteinSourceOf(array $food): ?string
    {
        $description = (string) ($food['description'] ?? '');
        $usdaCategory = self::categoryText($food);
        $text = "$usdaCategory $description";
        // Protein in a mixed dish comes from several sources; let the admin decide.
        if (preg_match('/mixed dish|sandwich|pizza|soup|salad/i', $usdaCategory)) return null;
        if (preg_match('/^soy|tofu|soybean/i', $description)) return 'SOY';
        if (preg_match('/^egg/i', $description)) return 'EGG';
        foreach (self::PROTEIN_SOURCE_BY_CATEGORY as [$re, $source]) {
            if (preg_match($re, $text)) return $source;
        }
        return null;
    }

    /** name, externalId, dataType, url, values, missing */
    public static function map(array $food): array
    {
        $byNumber = [];
        foreach ($food['foodNutrients'] ?? [] as $n) {
            $value = $n['value'] ?? null;
            if (!empty($n['nutrientNumber']) && (is_int($value) || is_float($value)) && $value >= 0) {
                $byNumber[(string) $n['nutrientNumber']] = $n;
            }
        }
        $amount = function (string $number, string $unit = 'g') use ($byNumber) {
            $n = $byNumber[$number] ?? null;
            if (!$n) return null;
            $factor = self::FACTOR[$unit][strtoupper((string) ($n['unitName'] ?? ''))] ?? null;
            return $factor === null ? null : Js::roundTo($n['value'] * $factor, 2);
        };

        $micronutrients = [];
        foreach (self::MICRO_NUMBERS as $code => $number) {
            $v = $amount($number, Micronutrients::ALL[$code]['unit']);
            if ($v !== null) $micronutrients[$code] = $v;
        }

        $description = (string) ($food['description'] ?? '');
        $dataType = $food['dataType'] ?? null;
        $generic = $dataType === 'Foundation' || $dataType === 'SR Legacy';
        $values = LabelValues::withCalories([
            'basisGrams' => 100,
            'calories' => $amount(self::N['energyKcal'], 'kcal') ?? $amount(self::N['energyAtwaterGeneral'], 'kcal'),
            'protein' => $amount(self::N['protein']),
            'carbs' => $amount(self::N['carbs']),
            'fat' => $amount(self::N['fat']),
            'fiber' => $amount(self::N['fiber']),
            'sugar' => $amount(self::N['sugars']),
            'servingGrams' => null,
            'label' => [
                'saturatedFat' => $amount(self::N['saturatedFat']),
                'transFat' => $amount(self::N['transFat']),
                'addedSugar' => null,
                'sodium' => $amount(self::N['sodium'], 'mg'),
                'cholesterol' => $amount(self::N['cholesterol'], 'mg'),
                'micronutrients' => $micronutrients,
                'ingredients' => null,
                'allergens' => [],
                'additives' => [],
                // A raw single food from the reference tables is unprocessed.
                'novaGroup' => $generic && preg_match('/\braw\b|\bfresh\b/i', $description) ? 1 : null,
                'nutriScoreDeclared' => null,
                'isBeverage' => preg_match('/beverage|juice|drink/i', self::categoryText($food)) === 1,
                'proteinSource' => self::proteinSourceOf($food),
                'foodCategory' => self::foodCategory($food),
            ],
            'brandName' => null,
            'barcode' => null,
        ]);

        return [
            'name' => $description,
            'externalId' => (string) $food['fdcId'],
            'dataType' => $dataType,
            'url' => "https://fdc.nal.usda.gov/food-details/{$food['fdcId']}/nutrients",
            'values' => $values,
            'missing' => LabelValues::missingFacts($values),
        ];
    }
}
