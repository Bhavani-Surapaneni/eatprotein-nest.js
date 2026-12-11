<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Food categories: the same nutrient amount means different things in
 * olive oil, almonds, paneer and a biscuit, so the score applies
 * category-specific rules (see rules()).
 *
 * Nutrition team: every number here needs review before launch.
 */
class FoodCategory
{
    public const ALL = [
        'FRUIT', 'VEGETABLE', 'LEGUME', 'WHOLE_GRAIN', 'REFINED_GRAIN', 'DAIRY', 'EGG', 'MEAT', 'FISH',
        'NUT_SEED', 'OIL_FAT', 'BEVERAGE', 'SNACK', 'BAKERY', 'BREAKFAST_CEREAL', 'READY_MEAL',
        'PROCESSED_MEAT', 'SWEET', 'SUPPLEMENT',
    ];

    /** Plant foods: no cholesterol. */
    public const PLANT = ['FRUIT', 'VEGETABLE', 'LEGUME', 'WHOLE_GRAIN', 'REFINED_GRAIN', 'NUT_SEED'];

    /** Foods with no fibre at all when sold as themselves. */
    public const NO_FIBER = ['MEAT', 'FISH', 'EGG', 'DAIRY', 'OIL_FAT'];

    public const NAMES = [
        'FRUIT' => 'Fruit',
        'VEGETABLE' => 'Vegetable',
        'LEGUME' => 'Pulses & legumes',
        'WHOLE_GRAIN' => 'Whole grain / millet',
        'REFINED_GRAIN' => 'Refined grain',
        'DAIRY' => 'Dairy',
        'EGG' => 'Egg',
        'MEAT' => 'Meat & poultry',
        'FISH' => 'Fish & seafood',
        'NUT_SEED' => 'Nuts & seeds',
        'OIL_FAT' => 'Oil, ghee & fat',
        'BEVERAGE' => 'Beverage',
        'SNACK' => 'Snack',
        'BAKERY' => 'Biscuit & bakery',
        'BREAKFAST_CEREAL' => 'Breakfast cereal',
        'READY_MEAL' => 'Ready meal',
        'PROCESSED_MEAT' => 'Processed meat',
        'SWEET' => 'Sweet & confectionery',
        'SUPPLEMENT' => 'Supplement',
    ];

    private const PLANT_WHOLE_FOOD = ['sugar', 'saturatedFat', 'sodium'];

    /**
     * Per category:
     * - foodGroup: points for a food group the dietary guidelines ask people
     *   to eat (ICMR-NIN 2024 "My Plate for the Day"; WHO healthy diet),
     *   scaled down by processing (foodGroupPoints).
     * - saturatedFat: PER_100G against the traffic lights, or RATIO (share of
     *   total fat, as Nutri-Score 2023 does for fats, oils, nuts and seeds).
     * - saturatedFatHigh: g/100 g at which the full penalty applies.
     * - cap: highest score this category can reach, with the reason.
     * - floor: minimum score when unprocessed with nothing to limit (default 65).
     * - naturallyLow: facts that may be missing for the unprocessed (NOVA 1)
     *   food without blocking a grade; never shown as 0.
     */
    public static function rules(): array
    {
        static $rules = null;
        if ($rules !== null) return $rules;

        $default = ['foodGroup' => 0, 'saturatedFat' => 'PER_100G'];
        $rules = array_fill_keys(self::ALL, $default);
        $whole = self::PLANT_WHOLE_FOOD;
        $rules['FRUIT'] = ['foodGroup' => 25, 'saturatedFat' => 'PER_100G', 'floor' => 80, 'naturallyLow' => $whole];
        $rules['VEGETABLE'] = ['foodGroup' => 25, 'saturatedFat' => 'PER_100G', 'floor' => 80, 'naturallyLow' => $whole];
        $rules['LEGUME'] = ['foodGroup' => 15, 'saturatedFat' => 'PER_100G', 'naturallyLow' => $whole];
        $rules['WHOLE_GRAIN'] = ['foodGroup' => 15, 'saturatedFat' => 'PER_100G', 'naturallyLow' => $whole];
        // Shellfish can be naturally salty: sodium is still needed.
        $rules['FISH'] = ['foodGroup' => 15, 'saturatedFat' => 'PER_100G', 'naturallyLow' => ['sugar']];
        // Raw nuts and seeds are low in sodium; coconut is not low in saturated fat.
        $rules['NUT_SEED'] = ['foodGroup' => 15, 'saturatedFat' => 'RATIO', 'naturallyLow' => ['sugar', 'sodium']];
        // Cereals are on the ICMR-NIN plate, but whole grains and millets are preferred.
        $rules['REFINED_GRAIN'] = ['foodGroup' => 5, 'saturatedFat' => 'PER_100G', 'naturallyLow' => $whole];
        // Milk/curd and eggs are daily groups on the ICMR-NIN plate. Fat in milk,
        // curd and paneer is judged less strictly than in snacks. Lactose is intrinsic sugar.
        $rules['DAIRY'] = ['foodGroup' => 15, 'saturatedFat' => 'PER_100G', 'saturatedFatHigh' => 20, 'naturallyLow' => ['sugar']];
        $rules['EGG'] = ['foodGroup' => 15, 'saturatedFat' => 'PER_100G', 'naturallyLow' => ['sugar', 'sodium']];
        // On the plate, but WHO advises limiting red meat. Raw meat has under
        // 100 mg sodium per 100 g; saturated fat varies by cut, so it is needed.
        $rules['MEAT'] = ['foodGroup' => 10, 'saturatedFat' => 'PER_100G', 'naturallyLow' => ['sugar', 'sodium']];
        $rules['OIL_FAT'] = ['foodGroup' => 0, 'saturatedFat' => 'RATIO'];
        // WHO/IARC 2015: processed meat is carcinogenic to humans; WHO advises limiting it.
        $rules['PROCESSED_MEAT'] = [
            'foodGroup' => 0,
            'saturatedFat' => 'PER_100G',
            'cap' => ['maxScore' => 49, 'reason' => 'Processed meat (WHO advises limiting it)'],
        ];
        return $rules;
    }

    public static function rule(?string $category): ?array
    {
        return $category ? self::rules()[$category] : null;
    }

    /** Processing scales the food-group points: fruit in a biscuit is not fruit. */
    private const GROUP_PROCESSING_FACTOR = [1 => 1, 2 => 1, 3 => 0.5, 4 => 0];
    private const UNKNOWN_PROCESSING_FACTOR = 0.5;

    public static function foodGroupPoints(?string $category, ?int $nova): float
    {
        if (!$category) return 0;
        $factor = $nova ? self::GROUP_PROCESSING_FACTOR[$nova] : self::UNKNOWN_PROCESSING_FACTOR;
        return self::rules()[$category]['foodGroup'] * $factor;
    }

    /** Saturated fat as % of total fat at which the ratio penalty starts / is full (Nutri-Score 2023). */
    public const SAT_FAT_RATIO = [10, 64];

    /** Total fat (g/100 g) above which a food is treated as an oil or fat. */
    private const OIL_FAT_MIN_FAT = 80;

    private const BY_PROTEIN_SOURCE = [
        'DAIRY' => 'DAIRY',
        'EGG' => 'EGG',
        'LEGUME' => 'LEGUME',
        'SOY' => 'LEGUME',
        'NUT_SEED' => 'NUT_SEED',
        // Fish earns more than meat; without knowing which, assume meat.
        'MEAT_FISH' => 'MEAT',
        // Could be a whole grain; without knowing, assume refined.
        'CEREAL' => 'REFINED_GRAIN',
    ];

    /**
     * Best guess when no category was set (hints: fat, isBeverage,
     * proteinSource, nova). Conservative: fruit and vegetables cannot be told
     * apart from nutrients alone, so they stay unknown.
     */
    public static function infer(array $hints): ?string
    {
        $proteinSource = $hints['proteinSource'] ?? null;
        $nova = $hints['nova'] ?? null;
        if (!empty($hints['isBeverage'])) return $proteinSource === 'DAIRY' && $nova !== 4 ? 'DAIRY' : 'BEVERAGE';
        // Above 100 g per 100 g the values are whole-pack totals, not an oil.
        if ($hints['fat'] >= self::OIL_FAT_MIN_FAT && $hints['fat'] <= 100) return 'OIL_FAT';
        // Processed (NOVA 3) paneer or canned beans keep their group; processed
        // meat does not count as meat, and ultra-processed foods are not guessed.
        if (!$nova || $nova === 4 || ($nova === 3 && $proteinSource === 'MEAT_FISH')) return null;
        return ($proteinSource ? (self::BY_PROTEIN_SOURCE[$proteinSource] ?? null) : null);
    }

    public static function isCategory($value): bool
    {
        return is_string($value) && in_array($value, self::ALL, true);
    }
}
