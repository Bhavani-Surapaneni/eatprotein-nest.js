<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * EatProtein Score: a transparent 0-100 health score for one product,
 * plus everything the product screen shows next to it (grade colour,
 * Nutri-Score, NOVA, additives, allergens, traffic lights, protein quality).
 *
 * Pure function over per-100 g facts. Every point added or removed is
 * returned with its reason so the app can explain the grade.
 *
 * Health input (all values per 100 g, per 100 ml for beverages):
 *   per100 (macros), saturatedFat, transFat, addedSugar, sodium (mg),
 *   cholesterol (mg), micronutrients, ingredients, additives, allergens,
 *   novaGroup, nutriScoreDeclared, fruitVegLegumePct, isBeverage,
 *   proteinSource, pdcaas, servingGrams, foodCategory,
 *   provenance { source, verified, needsReview }.
 */
class HealthScore
{
    /**
     * Bump when the formula changes; stored with every score in history.
     * EP-NUT-2.0: WHO SEARO nutrient profile thresholds cap the score; missing
     * sugar / saturated fat / sodium is "Not yet rated"; Nutri-Score calculated
     * from the label values, a stored grade only shown when verified.
     * EP-NUT-3.0: Indian standards decide the verdict. FSSAI HFSS (energy from
     * sugar or saturated fat over 10%, sodium over 1 mg/kcal) caps processed
     * foods; a food within every ICMR-NIN, WHO and FSSAI limit is never
     * "Limit"; refined grains are flagged as ICMR-NIN advises.
     * EP-NUT-3.1 (proposed, not live): vitamins and minerals worth 20 points
     * through the Micronutrient Density Score, vitamin K added.
     */
    public const SCORE_VERSION = 'EP-NUT-3.0';
    /** Scored side by side with the live version until the nutrition team approves it. */
    public const NEXT_SCORE_VERSION = 'EP-NUT-3.1';

    /** Typical PDCAAS and completeness per protein source (FAO/WHO values). */
    public const PROTEIN_SOURCES = [
        'DAIRY' => ['pdcaas' => 1, 'complete' => true],
        'EGG' => ['pdcaas' => 1, 'complete' => true],
        'MEAT_FISH' => ['pdcaas' => 0.92, 'complete' => true],
        'SOY' => ['pdcaas' => 0.91, 'complete' => true],
        'MIXED_PLANT' => ['pdcaas' => 0.8, 'complete' => true],
        'LEGUME' => ['pdcaas' => 0.7, 'complete' => false, 'limiting' => 'methionine'],
        'NUT_SEED' => ['pdcaas' => 0.5, 'complete' => false, 'limiting' => 'lysine'],
        'CEREAL' => ['pdcaas' => 0.45, 'complete' => false, 'limiting' => 'lysine'],
        'NONE' => ['pdcaas' => null, 'complete' => null],
    ];

    /** ICMR-NIN 2020 adult protein RDA: 0.83 g/kg x 65 kg reference man. */
    public const REFERENCE_DAILY_PROTEIN_G = 54;

    public const TONE_COLORS = [
        'DARK_GREEN' => '#0B7A3E',
        'GREEN' => '#34A853',
        'LIGHT_GREEN' => '#9CC43B',
        'AMBER' => '#F4A100',
        'RED' => '#D93025',
        'GREY' => '#9AA0A6',
    ];

    /**
     * The plain conclusion customers read first. Labels say "choice" and
     * "limit", never "unhealthy": a food score is guidance, not a medical claim.
     */
    private const VERDICTS = [
        'HEALTHY' => ['label' => 'Good choice', 'fallback' => 'a good everyday choice'],
        'MODERATE' => ['label' => 'Moderate choice', 'fallback' => 'fine in limited portions'],
        'UNHEALTHY' => ['label' => 'Limit', 'fallback' => 'little nutrition for its calories'],
        'UNKNOWN' => ['label' => 'Not enough information', 'fallback' => 'some nutrition details are still missing'],
    ];

    public const GRADES = [
        // Codes say what they mean (were PLATINUM / GOLD / SILVER / BRONZE / RED); `label` is what customers read.
        ['grade' => 'EXCELLENT', 'min' => 90, 'tone' => 'DARK_GREEN', 'label' => 'Excellent Choice', 'advice' => 'Great for everyday eating', 'verdict' => 'HEALTHY'],
        ['grade' => 'VERY_GOOD', 'min' => 80, 'tone' => 'GREEN', 'label' => 'Very Good Choice', 'advice' => 'Good for everyday eating', 'verdict' => 'HEALTHY'],
        ['grade' => 'GOOD', 'min' => 65, 'tone' => 'LIGHT_GREEN', 'label' => 'Good Choice', 'advice' => 'Fine as part of a balanced diet', 'verdict' => 'HEALTHY'],
        ['grade' => 'MODERATE', 'min' => 50, 'tone' => 'AMBER', 'label' => 'Eat in Moderation', 'advice' => 'Best a few times a week', 'verdict' => 'MODERATE'],
        ['grade' => 'LIMIT', 'min' => 0, 'tone' => 'RED', 'label' => 'Eat Occasionally', 'advice' => 'Keep it an occasional treat', 'verdict' => 'UNHEALTHY'],
    ];

    /** Shown instead of a grade while sugar, saturated fat or sodium is unknown. */
    public const UNRATED = [
        'grade' => 'UNRATED',
        'tone' => 'GREY',
        'label' => 'Not yet rated',
        'advice' => 'Some nutrition details are still missing',
        'verdict' => 'UNKNOWN',
    ];

    /**
     * Shown to customers instead of the grade until an admin has verified the
     * values or a nutrition expert has approved them.
     */
    public const PENDING_VERIFICATION = [
        'grade' => 'UNRATED',
        'color' => '#9AA0A6',
        'label' => 'Being verified',
        'advice' => "Our nutrition team is checking this product's details",
        'verdict' => 'UNKNOWN',
    ];

    public static function gradeFor($score): array
    {
        foreach (self::GRADES as $g) {
            if ($score >= $g['min']) return $g;
        }
        return self::GRADES[count(self::GRADES) - 1];
    }

    /** UK FSA front-of-pack thresholds per 100 g / 100 ml: [low <=, high >]. */
    public const TRAFFIC_LIGHTS = [
        'food' => ['fat' => [3, 17.5], 'saturatedFat' => [1.5, 5], 'sugar' => [5, 22.5], 'salt' => [0.3, 1.5]],
        'beverage' => ['fat' => [1.5, 8.75], 'saturatedFat' => [0.75, 2.5], 'sugar' => [2.5, 11.25], 'salt' => [0.3, 0.75]],
    ];
    private const LIGHT_NAMES = ['fat' => 'fat', 'saturatedFat' => 'saturated fat', 'sugar' => 'sugar', 'salt' => 'salt'];
    private const LEVEL_TONE = ['LOW' => 'GREEN', 'MEDIUM' => 'AMBER', 'HIGH' => 'RED', 'UNKNOWN' => 'GREY'];

    private const ADDITIVE_STATUS = [
        'NONE' => ['tone' => 'GREEN', 'label' => 'No additives'],
        'LOW_CONCERN' => ['tone' => 'LIGHT_GREEN', 'label' => 'Only mild additives'],
        'MODERATE_CONCERN' => ['tone' => 'AMBER', 'label' => 'Contains additives best limited'],
        'HIGH_CONCERN' => ['tone' => 'RED', 'label' => 'Contains high-concern additives'],
        'UNKNOWN' => ['tone' => 'GREY', 'label' => 'Ingredients not available'],
    ];

    /**
     * Maximum points per component. Positives can add up to more than
     * 100 - base, so a food need not excel at everything to reach 100.
     */
    public const WEIGHTS = [
        'base' => 35,
        'proteinDensity' => 20,
        'proteinQuality' => 5,
        'fiber' => 10,
        'micronutrients' => 10,
        'processing' => 10,
        // Oils and fats only: share of the fat that is unsaturated.
        'fatQuality' => 25,
        'sugar' => 15,
        'sodium' => 15,
        'saturatedFat' => 10,
        'additives' => 10,
    ];

    /** 15 g protein per 100 kcal (60% of energy) earns the full protein-density points. */
    public const FULL_DENSITY = 15;
    /** Full fibre points at 6 g per 100 g (FSSAI "high in fibre") or 3 g per 100 kcal. */
    public const FULL_FIBER = ['per100g' => 6, 'per100kcal' => 3];
    /** Sum of %RDA (each nutrient capped at 100%) that earns the full micronutrient points. */
    public const FULL_MICRO_PCT = 150;
    /** Energy floor for per-100 kcal density, so near-zero-calorie foods do not explode. */
    private const MIN_DENSITY_KCAL = 20;
    /** EP-NUT-2.1 micronutrient points. Nutrition team to confirm. */
    public const MDS_POINTS = ['max' => 20, 'full' => 500, 'minKnown' => 6, 'partialMax' => 10];
    /** Juicing loses fibre and some vitamins: a juice's MDS counts half. */
    public const JUICE_MDS_FACTOR = 0.5;
    public const NOVA_POINTS = [1 => 10, 2 => 6, 3 => 3, 4 => 0];
    /** A juice earns this share of its fruit or vegetable food-group points. */
    public const JUICE_GROUP_FACTOR = 0.5;
    /** FSSAI claims: "source of" / "high in" protein, % of the reference daily protein per 100 g (100 ml). */
    public const PROTEIN_CLAIM_PCT = ['solid' => ['source' => 10, 'high' => 20], 'beverage' => ['source' => 5, 'high' => 10]];

    /** How an unprocessed food is introduced to customers. */
    private const WHOLE_FOOD_NAMES = [
        'FRUIT' => 'Whole fruit',
        'VEGETABLE' => 'Fresh vegetable',
        'LEGUME' => 'Whole pulse',
        'WHOLE_GRAIN' => 'Whole grain',
        'REFINED_GRAIN' => 'Plain grain',
        'NUT_SEED' => 'Plain nuts & seeds',
        'DAIRY' => 'Plain dairy',
        'EGG' => 'Whole egg',
        'MEAT' => 'Fresh meat',
        'FISH' => 'Fresh fish',
    ];

    /** Sources whose values come from the pack, a lab or ICMR-NIN, not a similar food in a database. */
    private const TRUSTED_SOURCES = ['PRODUCT_LABEL', 'LAB_TESTED', 'ICMR_NIN'];
    private const UNKNOWN_NOVA_POINTS = 3;
    /** WHO category 15 (fresh fruit, vegetables, legumes, nuts): permitted, not "within limits". */
    private const WHO_CATEGORY_PERMITTED = ['15'];
    /** Hard limits no amount of protein can buy back, and the whole-food floor. */
    public const LIMITS = [
        // FSSAI "trans-fat free" limit, g per 100 g; above it the score is capped.
        'transFatLimit' => 0.2,
        'transFatMaxScore' => 49,
        'highConcernAdditiveMaxScore' => 64,
        'ultraProcessedMaxScore' => 79,
        // Minimum score (Good) for unprocessed food with nothing to limit.
        'wholeFoodFloor' => 65,
        // Over one WHO SEARO threshold: "Moderate" at best.
        'whoOneExceededMaxScore' => 64,
        // Over two or more, or excluded by WHO (trans fat, non-sugar sweetener): "Limit".
        'whoManyExceededMaxScore' => 49,
        // FSSAI HFSS: one criterion met is "Moderate" at best, two or more "Limit".
        'hfssOneMaxScore' => 64,
        'hfssManyMaxScore' => 49,
        // Within every ICMR-NIN, WHO and FSSAI limit: never "Limit", whatever the points.
        'withinLimitsFloor' => 50,
    ];

    /**
     * FSSAI HFSS (high fat, sugar, salt) definition for processed packaged food:
     * energy from total sugar over 10%, energy from saturated fat over 10%, or
     * sodium over 1 mg per kcal. Not applied to unprocessed (NOVA 1) food.
     */
    public const FSSAI_HFSS = ['sugarEnergyPct' => 10, 'saturatedFatEnergyPct' => 10, 'sodiumMgPerKcal' => 1];
    /**
     * Categories whose saturated fat is judged differently: milk fat in milk, curd
     * and paneer (ICMR-NIN daily food groups), fat quality in nuts, seeds and oils.
     */
    private const HFSS_NO_SATFAT = ['DAIRY', 'NUT_SEED', 'OIL_FAT'];
    /** Lactose and fruit sugar are intrinsic: only added sugar counts here. */
    private const HFSS_ADDED_SUGAR_ONLY = ['DAIRY', 'FRUIT', 'VEGETABLE'];
    /** Caps at or under this mean a limit was crossed (Moderate or Limit). */
    private const LIMIT_CAP = 64;
    /**
     * A dish cooked fresh at home or in a restaurant from whole ingredients is
     * not "processed food" in NOVA's sense (that is canned, cured, factory
     * salted), and its dal or vegetables count fully towards the ICMR-NIN plate.
     */
    public const FRESH_DISH_PROCESSING_POINTS = 8;
    /**
     * WHO SEARO's ready-meal limits (8 g fat, 350 mg sodium per 100 g) were made
     * to restrict marketing to children; most Indian curries sit just above
     * them. For a freshly cooked dish they mean "Moderate", and "Limit" only
     * when a nutrient is this many times its limit (deep-fried snacks, cream gravies).
     */
    public const FRESH_DISH_WHO_LIMIT_FACTOR = 2;
    /**
     * Plant foods that are unprocessed (NOVA 1) cannot have more saturated fat
     * or sodium than this per 100 g: above it the food was fried, salted or
     * cooked with fat (banana chips, salted peanuts are not whole foods).
     * Coconut is a nut; avocado has about 2 g saturated fat.
     */
    private const WHOLE_PLANT_MAX = ['saturatedFat' => 5, 'sodium' => 400];
    private const WHOLE_PLANT_CATEGORIES = ['FRUIT', 'VEGETABLE', 'LEGUME', 'WHOLE_GRAIN', 'REFINED_GRAIN'];

    /**
     * Cooking fats the Indian way (ICMR-NIN Dietary Guidelines 2024): all
     * visible fat (oil, ghee, butter) about 20-30 g a day from a mix of oils;
     * go easy on ghee, butter and coconut oil; avoid vanaspati and other
     * hydrogenated fats. Every oil is 100% fat, so "high in fat" says nothing:
     * fat quality and the amount used decide.
     */
    public const COOKING_FAT = [
        // Saturated fat at most this % of the fat: mustard, groundnut, sesame, rice bran, sunflower oil.
        'unsaturatedMaxSatPct' => 25,
        'unsaturatedFloor' => 65,
        // Ghee, butter, coconut and palm oil: Moderate, never Limit, unless industrial trans fat.
        'saturatedFloor' => 50,
        'advice' => 'Use in small amounts: ICMR-NIN advises 20–30 g of oil, ghee and butter a day in all',
        'saturatedNote' => 'Mostly saturated fat (ICMR-NIN advises going easy on ghee, butter and coconut oil)',
        'industrialNote' => 'Hydrogenated fat such as vanaspati (ICMR-NIN advises avoiding it)',
    ];

    /** Milk fat named in the ingredients: ghee, butter (not nut or cocoa butter), cream, malai. */
    private const DAIRY_FAT = '/\bghee\b|clarified butter|(?<!peanut |cocoa |nut |seed )\bbutter\b|\bcream\b|milk ?fat|\bmalai\b/i';
    private const INDUSTRIAL_FAT = '/hydrogenated|interesterified|vanaspati|dalda|margarine|shortening/i';
    /** Ruminant meat: chicken is not one, so trans fat on chicken comes from frying fat. */
    private const RUMINANT_MEAT = '/mutton|lamb|goat|beef|buffalo|carabeef|veal/i';
    /** Nutri-Score 2023 red meat: ruminants, pork and game. */
    private const RED_MEAT = '/mutton|lamb|goat|beef|buffalo|carabeef|veal|pork|\bham\b|bacon|venison/i';
    private const CHEESE = '/cheese|paneer|cottage|mozzarella|cheddar/i';
    /** Fruit, vegetables and legumes count towards Nutri-Score's fruit/veg/legume share. */
    private const FVL_CATEGORIES = ['FRUIT', 'VEGETABLE', 'LEGUME'];

    /** % of energy from protein for a food to count as a protein source. */
    public const PROTEIN_SOURCE_ENERGY_PCT = 12;

    private static function hasText($text): bool
    {
        return $text !== null && Additives::trim((string) $text) !== '';
    }

    /**
     * Cheese and paneer by their ingredients or, for loose paneer with none, by
     * what only a cheese is: a solid dairy food with protein >= 10 g and
     * carbohydrate < 10 g per 100 g.
     */
    private static function isCheese(?string $category, array $p, $ingredients, bool $beverage): bool
    {
        if ($category !== 'DAIRY' || $beverage) return false;
        return self::hasText($ingredients) ? preg_match(self::CHEESE, $ingredients) === 1 : ($p['protein'] >= 10 && $p['carbs'] < 10);
    }

    /**
     * Trans fat from milk or ruminant meat fat (ghee, butter, paneer, mutton) is
     * natural. WHO's and FSSAI's limits target industrial trans fat from partly
     * hydrogenated oils (vanaspati), so only that is capped.
     */
    public static function hasNaturalTransFat(?string $category, $ingredients, $nova = null): bool
    {
        $text = $ingredients ?? '';
        if (preg_match(self::INDUSTRIAL_FAT, $text)) return false;
        // Ghee or butter sold loose with no ingredient list: a fat that is not
        // ultra-processed (NOVA 1-2) was not hydrogenated, so its trans fat is natural.
        if ($category === 'OIL_FAT' && !self::hasText($ingredients) && ($nova === 1 || $nova === 2)) return true;
        if ($category === 'DAIRY') return true;
        if ($category === 'MEAT' || $category === 'PROCESSED_MEAT') return preg_match(self::RUMINANT_MEAT, $text) === 1;
        return $category === 'OIL_FAT' && preg_match(self::DAIRY_FAT, $text) === 1;
    }

    private static function round1($v): float
    {
        return Js::round($v * 10) / 10;
    }

    private static function clamp01($v)
    {
        return min(1, max(0, $v));
    }

    private static function ramp($value, $from, $to)
    {
        return self::clamp01(($value - $from) / ($to - $from));
    }

    private static function level($value, array $range): string
    {
        if ($value === null) return 'UNKNOWN';
        if ($value <= $range[0]) return 'LOW';
        return $value > $range[1] ? 'HIGH' : 'MEDIUM';
    }

    private static function lower(string $s): string
    {
        return str_replace('_', ' ', strtolower($s));
    }

    /** The verdict with its main reasons, e.g. "Limit: high in sugar and ultra-processed food." */
    private static function conclude(string $verdict, array $highlights, array $concerns, array $modest = []): array
    {
        $label = self::VERDICTS[$verdict]['label'];
        $fallback = self::VERDICTS[$verdict]['fallback'];
        // Not Good but nothing over a limit: say what holds it back instead of a generic line.
        $against = $concerns ?: $modest;
        $reasons = $verdict === 'UNKNOWN' ? [] : array_slice($verdict === 'HEALTHY' ? $highlights : $against, 0, 3);
        $because = $reasons ? Js::listJoin(array_map([Js::class, 'lowerFirst'], $reasons)) : $fallback;
        // A healthy food can still have something to keep an eye on.
        $watch = $verdict === 'HEALTHY' && $concerns
            ? ' Watch: ' . Js::listJoin(array_map([Js::class, 'lowerFirst'], array_slice($concerns, 0, 2))) . '.'
            : '';
        return ['code' => $verdict, 'label' => $label, 'summary' => "$label: $because.$watch"];
    }

    /**
     * FSSAI HFSS criteria met, for processed food (NOVA 2-4 or unknown).
     * @return array{applies: bool, isHfss: bool, over: list<string>}
     */
    public static function fssaiHfss(array $p, $saturatedFat, $addedSugar, $sodium, ?string $category, $nova, ?string $productForm = null): array
    {
        $kcal = $p['calories'] ?? 0;
        // FSSAI's HFSS definition is for pre-packaged food: a freshly cooked dish
        // or loose food is judged by WHO's limits and ICMR-NIN's salt advice instead.
        $fresh = $productForm === 'FRESH_PREPARED' || $productForm === 'LOOSE';
        if ($nova === 1 || $kcal <= 0 || $fresh) return ['applies' => false, 'isHfss' => false, 'over' => []];
        $t = self::FSSAI_HFSS;
        $over = [];
        $sugar = in_array($category, self::HFSS_ADDED_SUGAR_ONLY, true) ? $addedSugar : ($p['sugar'] ?? $addedSugar);
        if ($sugar !== null && $sugar * 400 / $kcal > $t['sugarEnergyPct']) {
            $over[] = 'sugar ' . Js::round($sugar * 400 / $kcal) . '% of energy';
        }
        if ($saturatedFat !== null && !in_array($category, self::HFSS_NO_SATFAT, true) && $saturatedFat * 900 / $kcal > $t['saturatedFatEnergyPct']) {
            $over[] = 'saturated fat ' . Js::round($saturatedFat * 900 / $kcal) . '% of energy';
        }
        if ($sodium !== null && $sodium / $kcal > $t['sodiumMgPerKcal']) {
            $over[] = 'sodium ' . Js::num(Js::round($sodium / $kcal * 10) / 10) . ' mg per kcal';
        }
        return ['applies' => true, 'isHfss' => (bool) $over, 'over' => $over];
    }

    /** Why a food within every limit is still only Moderate or less. */
    private static function modestReasons($nova, bool $isProteinSource, $fiber, bool $freshDish = false, $salt = null, $servingGrams = null): array
    {
        $reasons = [];
        // ICMR-NIN: under 5 g salt a day; 1 g per 100 g or more adds up fast.
        if ($salt !== null && $salt >= 1) {
            $reasons[] = 'Salty: ' . Js::num(Js::round($salt * 10) / 10) . ' g salt per 100 g'
                . ($servingGrams ? ', ' . Js::num(Js::round($salt * $servingGrams / 10) / 10) . ' g per serving' : '')
                . ' (ICMR-NIN advises under 5 g a day)';
        }
        if ($nova === 4) $reasons[] = 'Ultra-processed food';
        elseif ($nova === 3 && !$freshDish) $reasons[] = 'Processed food';
        if (!$isProteinSource && $fiber < 3) $reasons[] = 'Little protein or fibre';
        return $reasons;
    }

    private static function isNova($v): bool
    {
        return $v === 1 || $v === 2 || $v === 3 || $v === 4;
    }

    private static function isNutriGrade($v): bool
    {
        return is_string($v) && preg_match('/^[A-E]$/D', $v) === 1;
    }

    private static function additiveName(array $a): string
    {
        return $a['name'] ? "{$a['name']} ({$a['code']})" : $a['code'];
    }

    /**
     * Full health report. Sugar, saturated fat and sodium are needed for a
     * grade: the WHO SEARO thresholds and Nutri-Score cannot be applied without
     * them, so a product missing one (other than what an unprocessed food is
     * naturally low in) is "Not yet rated" rather than graded on what is left.
     */
    public static function report(array $input, string $version = self::SCORE_VERSION): array
    {
        $p = $input['per100'];
        $p['fiber'] = $p['fiber'] ?? null;
        $p['sugar'] = $p['sugar'] ?? null;
        $beverage = !empty($input['isBeverage']);
        $unit = $beverage ? '100 ml' : '100 g';
        $lights = self::TRAFFIC_LIGHTS[$beverage ? 'beverage' : 'food'];
        $ingredientsText = $input['ingredients'] ?? null;
        $inputAdditives = $input['additives'] ?? [];
        $saturatedFat = $input['saturatedFat'] ?? null;
        $transFat = $input['transFat'] ?? null;
        $addedSugar = $input['addedSugar'] ?? null;
        $sodium = $input['sodium'] ?? null;
        $proteinSourceType = $input['proteinSource'] ?? null;
        $servingGrams = $input['servingGrams'] ?? null;
        $inputNova = $input['novaGroup'] ?? null;
        if (is_float($inputNova) && $inputNova == (int) $inputNova) $inputNova = (int) $inputNova;

        // ---- Ingredients: additives, allergens, processing ----
        $additives = array_map([Additives::class, 'describe'], $inputAdditives);
        $worstConcern = null;
        foreach (['HIGH', 'MODERATE', 'LOW'] as $c) {
            if (Js::some($additives, function ($a) use ($c) { return $a['concern'] === $c; })) { $worstConcern = $c; break; }
        }
        $ingredientsKnown = self::hasText($ingredientsText);
        // "Unprocessed" must fit the values: a plant food with this much
        // saturated fat or sodium was fried or salted, whatever the record says.
        $notWhole = $inputNova === 1
            && in_array($input['foodCategory'] ?? null, self::WHOLE_PLANT_CATEGORIES, true)
            && (($saturatedFat ?? 0) > self::WHOLE_PLANT_MAX['saturatedFat'] || ($sodium ?? 0) > self::WHOLE_PLANT_MAX['sodium']);
        if ($notWhole) $inputNova = null;
        // Loose vegetables, fruit, meat and dal have no ingredient list: the
        // food itself is the only ingredient.
        $wholeFood = !$ingredientsKnown && $inputNova === 1;
        $additiveStatus = $worstConcern
            ? $worstConcern . '_CONCERN'
            : ($ingredientsKnown || $wholeFood ? 'NONE' : 'UNKNOWN');

        $declaredNova = self::isNova($inputNova) ? $inputNova : null;
        $novaGroup = $declaredNova ?? Additives::estimateNova($ingredientsText, $inputAdditives);

        // ---- Food category ----
        $declaredCategory = FoodCategory::isCategory($input['foodCategory'] ?? null) ? $input['foodCategory'] : null;
        $category = $declaredCategory
            ?? FoodCategory::infer(['fat' => $p['fat'], 'isBeverage' => $beverage, 'proteinSource' => $proteinSourceType, 'nova' => $novaGroup]);
        $rule = FoodCategory::rule($category);
        $categoryName = $category ? FoodCategory::NAMES[$category] : null;
        /** Fruit or vegetable juice: a fruit or vegetable sold as a drink. */
        $juice = $beverage && ($category === 'FRUIT' || $category === 'VEGETABLE');
        /** Per 100 g -> per 100 kcal multiplier. */
        $per100kcal = 100 / max($p['calories'], self::MIN_DENSITY_KCAL);

        // ---- Protein ----
        $source = $proteinSourceType ? (self::PROTEIN_SOURCES[$proteinSourceType] ?? null) : null;
        $pdcaas = $input['pdcaas'] ?? ($source['pdcaas'] ?? null);
        $proteinPct = NutritionEngine::energySplit($p)['proteinPct'];
        $isProteinSource = $proteinPct >= self::PROTEIN_SOURCE_ENERGY_PCT;
        $density = NutritionEngine::proteinDensity($p);
        $proteinPerServing = $servingGrams ? self::round1(($p['protein'] * $servingGrams) / 100) : null;

        // ---- Micronutrients ----
        $inputMicros = $input['micronutrients'] ?? null;
        $micronutrients = Micronutrients::describe($inputMicros, $beverage);
        $significant = Js::filter($micronutrients, function ($m) { return $m['significant']; });
        $microDensity = Micronutrients::density($inputMicros, $p['calories']);
        $mds = self::round1($microDensity['mds'] * ($juice ? self::JUICE_MDS_FACTOR : 1));
        $microComplete = $microDensity['known'] >= self::MDS_POINTS['minKnown'];

        // ---- Sugar considered for scoring ----
        // Sugar in unprocessed food (fruit, milk) is intrinsic, not added. WHO
        // counts all sugar in fruit juice as free sugar, even freshly pressed.
        if ($juice) {
            $scoredSugar = $p['sugar'] ?? $addedSugar;
        } else {
            $scoredSugar = $addedSugar ?? ($novaGroup === 1 ? ($p['sugar'] === null ? null : 0) : $p['sugar']);
        }
        $salt = $sodium === null ? null : NutriScore::saltGrams($sodium);

        // ---- Positive points ----
        $positives = [];
        $add = function (string $code, $points, string $reason) use (&$positives) {
            $positives[] = ['code' => $code, 'points' => self::round1($points), 'reason' => $reason];
        };

        $add('PROTEIN_DENSITY', self::WEIGHTS['proteinDensity'] * self::clamp01($density / self::FULL_DENSITY), Js::num($density) . ' g protein per 100 kcal');

        if (!$isProteinSource) {
            $add('PROTEIN_QUALITY', 0, 'Not a significant protein source');
        } elseif ($pdcaas === null) {
            $add('PROTEIN_QUALITY', self::WEIGHTS['proteinQuality'] / 2, 'Protein quality unknown (set the protein source)');
        } else {
            $add('PROTEIN_QUALITY', self::WEIGHTS['proteinQuality'] * self::clamp01($pdcaas), 'PDCAAS ' . Js::num($pdcaas));
        }

        $fiber = $p['fiber'] ?? 0;
        $add(
            'FIBER',
            self::WEIGHTS['fiber'] * self::clamp01(max($fiber / self::FULL_FIBER['per100g'], ($fiber * $per100kcal) / self::FULL_FIBER['per100kcal'])),
            Js::num($fiber) . " g fibre per $unit"
        );

        $significantNames = array_map(function ($m) { return $m['name']; }, $significant);
        $microReason = $significant
            ? 'Source of ' . Js::listJoin($significantNames)
            : ($micronutrients ? 'Some vitamins and minerals, none at 15% RDA' : 'No vitamins or minerals entered');
        if ($version === self::NEXT_SCORE_VERSION) {
            $max = $microComplete ? self::MDS_POINTS['max'] : self::MDS_POINTS['partialMax'];
            $add(
                'MICRONUTRIENTS',
                min($max, self::MDS_POINTS['max'] * self::clamp01($mds / self::MDS_POINTS['full'])),
                "$microReason (MDS " . Js::num($mds) . ', ' . $microDensity['known'] . ' of ' . count(Micronutrients::MDS_NUTRIENTS) . ' known'
                    . ($juice ? ', halved for juice' : '')
                    . ($microComplete ? '' : '; at most ' . $max . ' points until ' . self::MDS_POINTS['minKnown'] . ' are known') . ')'
            );
        } else {
            // Per 100 g or per 100 kcal, whichever is higher; each nutrient counts up
            // to 100% RDA so one fortified vitamin cannot carry the score.
            $microPct = 0;
            foreach ($micronutrients as $m) {
                if (in_array($m['code'], Micronutrients::DISPLAY_ONLY, true)) continue;
                $microPct += min(100, $m['rdaPct'] * max(1, $per100kcal));
            }
            $add('MICRONUTRIENTS', self::WEIGHTS['micronutrients'] * self::clamp01($microPct / self::FULL_MICRO_PCT), $microReason);
        }

        // Freshly cooked (restaurant, home food): made from whole ingredients
        // with oil and salt, no industrial processing or worrying additives.
        $freshDish = ($input['productForm'] ?? null) === 'FRESH_PREPARED' && !$juice
            && ($novaGroup === null || $novaGroup === 3) && $worstConcern !== 'HIGH' && $worstConcern !== 'MODERATE';
        $add(
            'PROCESSING',
            $freshDish ? self::FRESH_DISH_PROCESSING_POINTS : ($novaGroup ? self::NOVA_POINTS[$novaGroup] : self::UNKNOWN_NOVA_POINTS),
            $freshDish ? 'Freshly cooked from whole ingredients' : ($novaGroup ? "NOVA $novaGroup: " . Additives::NOVA_LABELS[$novaGroup] : 'Processing level unknown')
        );

        if ($category) {
            $add(
                'FOOD_GROUP',
                FoodCategory::foodGroupPoints($category, $freshDish ? 1 : $novaGroup) * ($juice ? self::JUICE_GROUP_FACTOR : 1),
                $juice
                    ? "$categoryName juice: counts towards " . strtolower($categoryName) . 's, less than the whole food (ICMR-NIN, WHO)'
                    : ($rule['foodGroup'] ? "$categoryName: a food group to eat regularly (ICMR-NIN, WHO)" : $categoryName)
            );
        }

        $satFat = $saturatedFat;
        $satFatRatio = $satFat !== null && $p['fat'] > 0 ? min(100, ($satFat * 100) / $p['fat']) : null;
        if ($category === 'OIL_FAT' && $satFatRatio !== null) {
            $add(
                'FAT_QUALITY',
                self::WEIGHTS['fatQuality'] * (1 - self::ramp($satFatRatio, FoodCategory::SAT_FAT_RATIO[0], FoodCategory::SAT_FAT_RATIO[1])),
                Js::num(Js::round(100 - $satFatRatio)) . '% of the fat is unsaturated'
            );
        }

        // ---- Penalties ----
        $penalties = [];
        $penalize = function (string $code, $points, string $reason) use (&$penalties) {
            if ($points > 0) $penalties[] = ['code' => $code, 'points' => self::round1($points), 'reason' => $reason];
        };

        if ($scoredSugar !== null) {
            $penalize(
                'SUGAR',
                self::WEIGHTS['sugar'] * self::ramp($scoredSugar, $lights['sugar'][0], $lights['sugar'][1]),
                $juice
                    ? Js::num($scoredSugar) . " g sugar per $unit (free sugar in juice, WHO)"
                    : Js::num($scoredSugar) . ' g ' . ($addedSugar !== null ? 'added ' : '') . "sugar per $unit"
            );
        }
        if ($salt !== null) {
            $penalize('SODIUM', self::WEIGHTS['sodium'] * self::ramp($salt, $lights['salt'][0], $lights['salt'][1]), Js::num($sodium) . " mg sodium per $unit");
        }
        if (($rule['saturatedFat'] ?? null) === 'RATIO' && $satFatRatio !== null) {
            // Oils, nuts and seeds: fat is the point of the food, so judge its quality.
            $penalize(
                'SATURATED_FAT',
                self::WEIGHTS['saturatedFat'] * self::ramp($satFatRatio, FoodCategory::SAT_FAT_RATIO[0], FoodCategory::SAT_FAT_RATIO[1]),
                Js::num($satFat) . " g saturated fat per $unit (" . Js::num(Js::round($satFatRatio)) . '% of the fat)'
            );
        } elseif ($satFat !== null) {
            $high = (!$beverage && !empty($rule['saturatedFatHigh'])) ? $rule['saturatedFatHigh'] : $lights['saturatedFat'][1] * 2;
            $penalize(
                'SATURATED_FAT',
                self::WEIGHTS['saturatedFat'] * self::ramp($satFat, $lights['saturatedFat'][0], $high),
                Js::num($satFat) . " g saturated fat per $unit"
            );
        }
        $additivePenalty = 0;
        foreach ($additives as $a) {
            $additivePenalty += $a['concern'] === 'HIGH' ? 5 : ($a['concern'] === 'MODERATE' ? 2 : 0);
        }
        $concerning = Js::filter($additives, function ($a) { return $a['concern'] !== 'LOW'; });
        $penalize(
            'ADDITIVES',
            min(self::WEIGHTS['additives'], $additivePenalty),
            'Additives: ' . Js::listJoin(array_map([self::class, 'additiveName'], $concerning))
        );

        // ---- Caps: hard limits no amount of protein can buy back ----
        $caps = [];
        $naturalTransFat = self::hasNaturalTransFat($category, $ingredientsText, $novaGroup)
            || ($freshDish && !preg_match(self::INDUSTRIAL_FAT, $ingredientsText ?? '')
                && preg_match('/' . trim(self::DAIRY_FAT, '/i') . '|\bpaneer\b|\bmilk\b|\bcurd\b|\bkhoa\b|' . trim(self::RUMINANT_MEAT, '/i') . '/i', $ingredientsText ?? '') === 1);
        $industrialTransFat = !$naturalTransFat && ($transFat ?? 0) > self::LIMITS['transFatLimit'];
        if ($industrialTransFat) {
            $caps[] = ['code' => 'TRANS_FAT', 'maxScore' => self::LIMITS['transFatMaxScore'], 'reason' => Js::num($transFat) . " g trans fat per $unit"];
        }
        if ($worstConcern === 'HIGH') {
            $caps[] = ['code' => 'HIGH_CONCERN_ADDITIVE', 'maxScore' => self::LIMITS['highConcernAdditiveMaxScore'], 'reason' => 'Contains a high-concern additive'];
        }
        if ($novaGroup === 4) {
            $caps[] = ['code' => 'ULTRA_PROCESSED', 'maxScore' => self::LIMITS['ultraProcessedMaxScore'], 'reason' => 'Ultra-processed food'];
        }
        if ($category && !empty($rule['cap'])) {
            $caps[] = array_merge(['code' => $category], $rule['cap']);
        }
        // ---- WHO SEARO nutrient profile: over a threshold is "excessive" (WHO) ----
        $who = WhoSearo::profile(
            [
                'calories' => $p['calories'],
                'fat' => $p['fat'],
                'sugar' => $p['sugar'],
                'saturatedFat' => $saturatedFat,
                'addedSugar' => $addedSugar,
                'sodium' => $sodium,
                'transFat' => $transFat,
                'naturalTransFat' => $naturalTransFat,
                'additives' => $inputAdditives,
                'servingGrams' => $servingGrams,
            ],
            $category,
            // Freshly cooked meat or fish (tandoori, fry) is not processed (cured,
            // smoked) meat: WHO's fresh meat and fish category applies.
            ['isBeverage' => $beverage, 'nova' => $freshDish && in_array($category, ['MEAT', 'FISH'], true) ? 1 : $novaGroup, 'proteinSource' => $proteinSourceType]
        );
        $whoExceeded = Js::filter($who['checks'], function ($c) { return $c['exceeds'] === true; });
        if ($who['status'] === 'FAIL') {
            $many = count($whoExceeded) >= 2 || count($who['exclusions']) > 0;
            if ($freshDish) {
                $many = Js::some($whoExceeded, function ($c) { return $c['value'] >= self::FRESH_DISH_WHO_LIMIT_FACTOR * $c['limit']; });
            }
            $caps[] = [
                'code' => 'WHO_SEARO',
                'maxScore' => $many ? self::LIMITS['whoManyExceededMaxScore'] : self::LIMITS['whoOneExceededMaxScore'],
                'reason' => 'Above WHO limits for ' . strtolower($who['category']['name']) . ': ' . Js::listJoin(array_merge(
                    array_map([WhoSearo::class, 'describeCheck'], $whoExceeded),
                    array_map([Js::class, 'lowerFirst'], $who['exclusions'])
                )),
            ];
        }
        // ---- FSSAI HFSS (processed food) ----
        $hfss = self::fssaiHfss($p, $saturatedFat, $addedSugar, $sodium, $category, $novaGroup, $input['productForm'] ?? null);
        if ($hfss['isHfss']) {
            $caps[] = [
                'code' => 'FSSAI_HFSS',
                'maxScore' => count($hfss['over']) >= 2 ? self::LIMITS['hfssManyMaxScore'] : self::LIMITS['hfssOneMaxScore'],
                'reason' => 'High in fat, sugar or salt by FSSAI (HFSS): ' . Js::listJoin($hfss['over']),
            ];
        }

        $unknownFacts = [];
        if ($p['sugar'] === null) $unknownFacts[] = 'sugar';
        if ($saturatedFat === null) $unknownFacts[] = 'saturatedFat';
        if ($sodium === null) $unknownFacts[] = 'sodium';
        // An unprocessed vegetable, fruit, dal or grain is graded without a pack
        // label: what it is naturally low in may be unmeasured (never shown as 0).
        // A juice's sugar is free sugar, so it must be known.
        $naturallyLow = $novaGroup === 1
            ? Js::filter($rule['naturallyLow'] ?? [], function ($f) use ($juice) { return !($juice && $f === 'sugar'); })
            : [];
        // Oil and ghee have no sugar, and no sodium unless salted (the label says so).
        if ($category === 'OIL_FAT' && $novaGroup !== 4) $naturallyLow = array_values(array_unique(array_merge($naturallyLow, ['sugar', 'sodium'])));
        $notMeasured = Js::filter($unknownFacts, function ($f) use ($naturallyLow) { return in_array($f, $naturallyLow, true); });
        $missingFacts = Js::filter($unknownFacts, function ($f) use ($naturallyLow) { return !in_array($f, $naturallyLow, true); });
        $rated = count($missingFacts) === 0;

        // Summed in the same order as the TypeScript engine, so float rounding
        // lands on the same whole score.
        $positiveSum = 0;
        foreach ($positives as $i) $positiveSum += $i['points'];
        $penaltySum = 0;
        foreach ($penalties as $i) $penaltySum += $i['points'];
        $raw = self::WEIGHTS['base'] + $positiveSum - $penaltySum;
        // An unprocessed food with nothing to limit is never "moderate"; whole
        // fruit and vegetables (WHO's first healthy-diet advice) at least Very Good.
        $floor = $rated && $novaGroup === 1 && !$juice && !$penalties && !$caps
            ? [
                'code' => 'WHOLE_FOOD',
                'minScore' => $rule['floor'] ?? self::LIMITS['wholeFoodFloor'],
                'reason' => !empty($rule['floor'])
                    ? 'Whole ' . strtolower($categoryName) . ' with nothing to limit'
                    : 'Unprocessed food with nothing to limit',
            ]
            : null;
        $maxScore = 100;
        foreach ($caps as $c) $maxScore = min($maxScore, $c['maxScore']);
        // Ghee, butter and oils are judged by fat quality and the amount used
        // (ICMR-NIN), not by being fat: only industrial trans fat makes them "Limit".
        $cookingFat = $category === 'OIL_FAT' && !$industrialTransFat;
        $unsaturatedOil = $cookingFat && $satFatRatio !== null && $satFatRatio <= self::COOKING_FAT['unsaturatedMaxSatPct'];
        if (!$floor && $cookingFat && $rated && $satFatRatio !== null && $worstConcern !== 'HIGH') {
            $floor = $unsaturatedOil
                ? ['code' => 'COOKING_FAT', 'minScore' => self::COOKING_FAT['unsaturatedFloor'], 'reason' => 'Mostly unsaturated cooking oil (ICMR-NIN)']
                : ['code' => 'COOKING_FAT', 'minScore' => self::COOKING_FAT['saturatedFloor'], 'reason' => 'Ghee, butter or coconut oil: fine in small amounts (ICMR-NIN)'];
        }
        // Indian standards decide what is "Limit": a food that crosses no
        // ICMR-NIN, WHO or FSSAI limit is at least "Moderate", even with few
        // points; so is one that crosses a single limit (a salty curry). "Limit"
        // takes two crossed limits, or a hard one (trans fat, processed meat).
        $crossed = Js::filter($caps, function ($c) { return $c['maxScore'] <= self::LIMIT_CAP; });
        if (!$floor && $rated && !$crossed) {
            $floor = ['code' => 'WITHIN_LIMITS', 'minScore' => self::LIMITS['withinLimitsFloor'], 'reason' => 'Within ICMR-NIN, WHO and FSSAI limits'];
        } elseif (!$floor && $rated && count($crossed) === 1 && $crossed[0]['maxScore'] > self::LIMITS['whoManyExceededMaxScore']) {
            $floor = ['code' => 'ONE_LIMIT', 'minScore' => self::LIMITS['withinLimitsFloor'], 'reason' => 'One limit crossed: Moderate'];
        }
        $score = (int) max($floor['minScore'] ?? 0, min($maxScore, Js::round($raw)));
        $gradeInfo = $rated ? self::gradeFor($score) : self::UNRATED;
        $dataCompleteness = self::completeness($input, $category, $inputNova);

        // ---- Traffic lights ----
        $light = function (string $nutrient, $value, $display) use ($lights) {
            $lvl = self::level($value, $lights[$nutrient]);
            return ['level' => $lvl, 'color' => self::TONE_COLORS[self::LEVEL_TONE[$lvl]], 'per100' => $display];
        };
        $trafficLights = [
            'fat' => $light('fat', $p['fat'], $p['fat']),
            'saturatedFat' => $light('saturatedFat', $saturatedFat, $saturatedFat),
            'sugar' => $light('sugar', $p['sugar'], $p['sugar']),
            'salt' => $light('salt', $salt, $salt === null ? null : Js::round($salt * 100) / 100),
        ];

        // ---- Nutri-Score ----
        $declared = self::isNutriGrade($input['nutriScoreDeclared'] ?? null) ? $input['nutriScoreDeclared'] : null;
        $nutriInput = [
            'calories' => $p['calories'],
            'protein' => $p['protein'],
            'carbs' => $p['carbs'],
            'fat' => $p['fat'],
            'fiber' => $p['fiber'],
            'sugar' => $p['sugar'],
            'saturatedFat' => $saturatedFat,
            'sodium' => $sodium,
            // A whole fruit, vegetable or pulse (or its fresh juice) is all fruit/vegetable/legume.
            'fruitVegLegumePct' => $input['fruitVegLegumePct']
                ?? ($novaGroup === 1 && $category && in_array($category, self::FVL_CATEGORIES, true) ? 100 : null),
        ];
        $calculated = $beverage
            // Drinks (milk included) use the 2023 beverages table, per 100 ml.
            ? NutriScore::calculateBeverage($nutriInput + [
                'additives' => $input['additives'] ?? [],
                'ingredients' => $ingredientsText,
            ])
            : NutriScore::calculate($nutriInput + [
                'fatsNutsSeeds' => $category === 'NUT_SEED' || $category === 'OIL_FAT',
                'cheese' => self::isCheese($category, $p, $ingredientsText, $beverage),
                // Red meat is known from the ingredient list; loose mutton has none.
                'redMeat' => ($category === 'MEAT' || $category === 'PROCESSED_MEAT') && preg_match(self::RED_MEAT, $ingredientsText ?? '') === 1,
            ]);
        // Calculated from the label values whenever they are complete. A stored
        // grade is only shown when the values were checked against the pack.
        $nutri = $calculated
            ? ['grade' => $calculated['grade'], 'basis' => 'CALCULATED', 'points' => $calculated['points']]
            : ($declared && !empty($input['provenance']['verified']) ? ['grade' => $declared, 'basis' => 'DECLARED', 'points' => null] : null);

        // ---- Plain-language summary ----
        $highlights = [];
        $warnings = [];

        // What the food is comes first: "Fresh vegetable", "Whole fruit"...
        if ($novaGroup === 1 && $juice) $highlights[] = 'Fresh ' . strtolower($categoryName) . ' juice, nothing added';
        elseif ($novaGroup === 1 && $category && isset(self::WHOLE_FOOD_NAMES[$category])) $highlights[] = self::WHOLE_FOOD_NAMES[$category];
        // Protein claims need both a real amount (FSSAI: 10% / 20% of the
        // reference daily protein per 100 g; half that per 100 ml) and a
        // protein-rich energy mix: spinach is 50% protein by energy but 2.9 g.
        $claim = self::PROTEIN_CLAIM_PCT[$beverage ? 'beverage' : 'solid'];
        $proteinOfReference = ($p['protein'] * 100) / self::REFERENCE_DAILY_PROTEIN_G;
        if ($isProteinSource && $proteinOfReference >= $claim['high']) $highlights[] = 'High in protein (' . Js::num($p['protein']) . " g per $unit)";
        elseif ($isProteinSource && $proteinOfReference >= $claim['source']) $highlights[] = 'Source of protein (' . Js::num($p['protein']) . " g per $unit)";
        if ($isProteinSource && $proteinOfReference >= $claim['source'] && !empty($source['complete'])) {
            $highlights[] = 'Complete protein (all essential amino acids)';
        }
        if (($p['fiber'] ?? 0) >= 6) $highlights[] = 'High in fibre';
        elseif (($p['fiber'] ?? 0) >= 3) $highlights[] = 'Source of fibre';
        if ($significant) $highlights[] = 'Source of ' . Js::listJoin($significantNames);
        if ($unsaturatedOil) $highlights[] = 'Mostly unsaturated fat';
        if ($novaGroup === 1 && !$juice && !($category && isset(self::WHOLE_FOOD_NAMES[$category]))) $highlights[] = 'Unprocessed or minimally processed';
        if ($additiveStatus === 'NONE') $highlights[] = 'No additives';
        foreach (self::LIGHT_NAMES as $nutrient => $name) {
            $lvl = $trafficLights[$nutrient]['level'];
            if ($lvl === 'LOW') $highlights[] = "Low in $name";
            // Every oil is high in fat: for ghee and oils the quality and amount matter instead.
            if ($lvl === 'HIGH' && !($category === 'OIL_FAT' && ($nutrient === 'fat' || $nutrient === 'saturatedFat'))) $warnings[] = "High in $name";
        }
        if ($category === 'OIL_FAT' && $industrialTransFat) $warnings[] = self::COOKING_FAT['industrialNote'];
        if ($cookingFat && $satFatRatio !== null && !$unsaturatedOil) $warnings[] = self::COOKING_FAT['saturatedNote'];
        if ($cookingFat) $warnings[] = self::COOKING_FAT['advice'];
        if ($notWhole) $warnings[] = 'Not an unprocessed food: too much saturated fat or salt (fried or salted)';
        if ($industrialTransFat) $warnings[] = 'Contains trans fat (' . Js::num($transFat) . " g per $unit)";
        if ($novaGroup === 4) $warnings[] = 'Ultra-processed food';
        if ($whoExceeded && !$cookingFat) {
            $warnings[] = 'Above WHO limit for ' . Js::listJoin(array_map(function ($c) { return WhoSearo::NUTRIENT_NAMES[$c['nutrient']]; }, $whoExceeded));
        }
        if ($who['status'] === 'FAIL' && $who['exclusions']) {
            $warnings[] = 'Not within WHO limits: ' . Js::listJoin(array_map([Js::class, 'lowerFirst'], $who['exclusions']));
        }
        if ($who['status'] === 'PASS' && !in_array($who['category']['code'] ?? '', self::WHO_CATEGORY_PERMITTED, true)) {
            $highlights[] = 'Within WHO limits for ' . strtolower($who['category']['name']);
        }
        if ($hfss['isHfss']) $warnings[] = 'High in fat, sugar or salt by FSSAI (' . Js::listJoin($hfss['over']) . ')';
        if (!empty($rule['cap'])) $warnings[] = $rule['cap']['reason'];
        if ($category === 'REFINED_GRAIN') $warnings[] = 'Refined grain (ICMR-NIN advises whole grains and millets)';
        if ($concerning) $warnings[] = 'Additives to watch: ' . Js::listJoin(array_map([self::class, 'additiveName'], $concerning));
        // Limits set by FSSAI, WHO and ICMR-NIN are the reasons shown first.
        $standard = function ($w) { return preg_match('/by FSSAI|WHO|ICMR-NIN|trans fat/', $w) === 1; };
        $warnings = array_merge(Js::filter($warnings, $standard), Js::filter($warnings, function ($w) use ($standard) { return !$standard($w); }));
        // Allergens matter to some people; they do not make a food unhealthy.
        $concerns = $warnings;
        $allergens = $input['allergens'] ?? [];
        if ($allergens) $warnings[] = 'Contains ' . Js::listJoin(array_map([self::class, 'lower'], $allergens));

        $notMeasuredReport = $notMeasured;
        return [
            'scoreVersion' => $version,
            // Null until sugar, saturated fat and sodium are known.
            'eatProteinScore' => $rated ? $score : null,
            'grade' => $gradeInfo['grade'],
            'color' => self::TONE_COLORS[$gradeInfo['tone']],
            'tone' => $gradeInfo['tone'],
            'label' => $gradeInfo['label'],
            'advice' => $gradeInfo['advice'],
            // Healthy / okay in moderation / unhealthy, with the main reasons.
            'verdict' => self::conclude($gradeInfo['verdict'], $highlights, $concerns, self::modestReasons($novaGroup, $isProteinSource, $p['fiber'] ?? 0, $freshDish, $salt, $servingGrams)),
            // What the product is made of, in pack order, flagged where best limited.
            'ingredients' => Additives::describeIngredients($ingredientsText),
            // Facts an admin must enter before the product can be graded.
            'missingFacts' => $missingFacts,
            // Facts not on record, left out of the score and Nutri-Score.
            'ignoredFacts' => [],
            // `score` is computed even when unrated, for admin previews.
            'breakdown' => [
                'score' => $score,
                'base' => self::WEIGHTS['base'],
                'positives' => $positives,
                'penalties' => $penalties,
                'caps' => $caps,
                'floor' => $floor,
            ],
            'highlights' => $highlights,
            'warnings' => $warnings,
            'trafficLights' => $trafficLights,
            'nutriScore' => $nutri,
            // WHO SEARO nutrient profile check, per nutrient.
            'who' => $who,
            // FSSAI HFSS check (processed food); `applies` false for unprocessed food.
            'fssaiHfss' => $hfss,
            'nova' => $novaGroup
                ? ['group' => $novaGroup, 'label' => Additives::NOVA_LABELS[$novaGroup], 'estimated' => $declaredNova === null]
                : null,
            'additives' => [
                'status' => $additiveStatus,
                'color' => self::TONE_COLORS[self::ADDITIVE_STATUS[$additiveStatus]['tone']],
                'label' => $wholeFood && !$juice && $additiveStatus === 'NONE' ? 'Whole food, no additives' : self::ADDITIVE_STATUS[$additiveStatus]['label'],
                'items' => $additives,
            ],
            'allergens' => array_values($allergens),
            'protein' => [
                'per100' => $p['protein'],
                'perServing' => $proteinPerServing,
                'density' => $density,
                'score' => NutritionEngine::proteinScore($p),
                'source' => $proteinSourceType,
                'pdcaas' => $pdcaas,
                'pdcaasEstimated' => ($input['pdcaas'] ?? null) === null && $pdcaas !== null,
                'isComplete' => $source['complete'] ?? null,
                'limitingAminoAcid' => $source['limiting'] ?? null,
                // % of the reference adult's daily protein in one serving (or 100 g).
                'dailyContributionPct' => Js::round((($proteinPerServing ?? $p['protein']) * 100) / self::REFERENCE_DAILY_PROTEIN_G),
            ],
            'micronutrients' => $micronutrients,
            // EP-NUT-2.1 Micronutrient Density Score; `complete` false = "Micronutrients incomplete".
            'micronutrientDensity' => [
                'mds' => $mds,
                'known' => $microDensity['known'],
                'of' => count(Micronutrients::MDS_NUTRIENTS),
                'complete' => $microComplete,
            ],
            'foodCategory' => $category
                ? ['code' => $category, 'name' => $categoryName, 'inferred' => $declaredCategory === null]
                : null,
            'dataCompleteness' => $dataCompleteness,
            // How far to trust the grade: data completeness and where the values came from.
            'confidence' => self::confidenceOf($dataCompleteness, $rated, $input['provenance'] ?? null, $notMeasured, $category),
            // Facts not measured but naturally low in this unprocessed food; not counted against it.
            'notMeasured' => $notMeasuredReport,
        ];
    }

    /** Compact form for list screens. */
    public static function badge(array $report): array
    {
        return [
            'eatProteinScore' => $report['eatProteinScore'],
            'grade' => $report['grade'],
            'color' => $report['color'],
            'label' => $report['label'],
            'verdict' => $report['verdict']['code'],
            'missingFacts' => $report['missingFacts'],
            // Not on record and left out of the grade: it is based on partial data.
            'ignoredFacts' => $report['ignoredFacts'],
            'nutriScore' => $report['nutriScore']['grade'] ?? null,
            'novaGroup' => $report['nova']['group'] ?? null,
            'additiveStatus' => $report['additives']['status'],
            'confidence' => $report['confidence']['level'],
        ];
    }

    /** Share (0-100) of the facts that make a grade trustworthy. */
    private static function completeness(array $input, ?string $category, $nova): int
    {
        $checks = [
            $category !== null,
            ($input['per100']['sugar'] ?? null) !== null,
            ($input['saturatedFat'] ?? null) !== null,
            ($input['sodium'] ?? null) !== null,
            ($input['per100']['fiber'] ?? null) !== null,
            ($input['transFat'] ?? null) !== null,
            // A whole food's only ingredient is itself.
            self::hasText($input['ingredients'] ?? null) || $nova === 1,
            !empty($input['proteinSource']) || ($input['pdcaas'] ?? null) !== null,
            count((array) ($input['micronutrients'] ?? [])) > 0,
            !empty($input['servingGrams']),
        ];
        return (int) Js::round((count(array_filter($checks)) * 100) / count($checks));
    }

    private const FACT_NAMES = ['sugar' => 'sugar', 'saturatedFat' => 'saturated fat', 'sodium' => 'sodium'];
    private const CONFIDENCE_ORDER = ['LOW', 'MEDIUM', 'HIGH'];

    /**
     * HIGH needs most facts, with values from the pack, a lab or ICMR-NIN, or
     * checked by an admin or expert. Database values for a similar food stay
     * MEDIUM at best; an unchecked name match is LOW.
     */
    private static function confidenceOf(int $dataCompleteness, bool $rated, ?array $provenance, array $notMeasured, ?string $category): array
    {
        $reasons = [];
        $level = $dataCompleteness >= 75 ? 'HIGH' : ($dataCompleteness >= 50 ? 'MEDIUM' : 'LOW');
        if ($level !== 'HIGH') $reasons[] = "Only $dataCompleteness% of the nutrition details are known";
        $atMost = function (string $max, string $reason) use (&$level, &$reasons) {
            if (array_search($level, self::CONFIDENCE_ORDER, true) > array_search($max, self::CONFIDENCE_ORDER, true)) $level = $max;
            $reasons[] = $reason;
        };

        if (!$rated) $atMost('LOW', 'Sugar, saturated fat or sodium is missing');
        if ($notMeasured && $category) {
            $names = implode(' and ', array_map(function ($f) { return self::FACT_NAMES[$f]; }, $notMeasured));
            $atMost('MEDIUM', 'Graded as unprocessed ' . strtolower(FoodCategory::NAMES[$category]) . "; $names not measured (naturally low)");
        }
        $source = $provenance['source'] ?? null;
        $verified = !empty($provenance['verified']);
        $needsReview = !empty($provenance['needsReview']);
        if ($needsReview) {
            $atMost('LOW', 'Matched by name from a food database, not yet checked against the pack');
        } elseif (!$verified && !in_array($source ?? '', self::TRUSTED_SOURCES, true)) {
            $atMost('MEDIUM', $source ? 'Values from ' . self::lower($source) . ', not yet verified' : 'Values not yet verified');
        }
        return ['level' => $level, 'reasons' => $reasons];
    }
}
