<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Nutrition intelligence core: pure functions over per-100 g macro data.
 * No I/O here, so every rule is unit-testable.
 *
 * Macros are arrays: calories, protein, carbs, fat, fiber?, sugar?
 * A MacroProfile adds basisGrams (grams the values refer to, normally 100).
 */
class NutritionEngine
{
    public const KCAL_PER_GRAM = ['protein' => 4, 'carbs' => 4, 'fat' => 9];

    /**
     * Label thresholds, per 100 g. Protein claims follow the Codex / FSSAI
     * "% of energy" convention; the rest are per-100 g content limits.
     */
    public const THRESHOLDS = [
        'highProteinEnergyPct' => 20,
        'sourceOfProteinEnergyPct' => 12,
        'zeroCarbGrams' => 0.5,
        'lowCarbGrams' => 10,
        'highCarbGrams' => 50,
        'fatFreeGrams' => 0.5,
        'lowFatGrams' => 3,
        'highFatGrams' => 17.5,
        'lowCalorieKcal' => 40,
        'energyDenseKcal' => 400,
        'highFiberGrams' => 6,
        // Stated kcal may differ from 4/4/9 kcal by this share before we flag it.
        'calorieTolerance' => 0.2,
    ];

    public const LABELS = [
        'HIGH_PROTEIN', 'SOURCE_OF_PROTEIN', 'ZERO_CARB', 'LOW_CARB', 'HIGH_CARB',
        'FAT_FREE', 'LOW_FAT', 'HIGH_FAT', 'LOW_CALORIE', 'ENERGY_DENSE', 'HIGH_FIBER',
    ];

    public const QUALITY_CODES = ['CALORIES_MISMATCH', 'MACROS_EXCEED_WEIGHT', 'NO_MACROS', 'IMPLAUSIBLE_FOR_DRY_FOOD'];

    private static function r($value, int $dp = 1): float
    {
        return Js::roundTo($value, $dp);
    }

    /** Macros for `grams` of food, scaled from the profile basis. */
    public static function scaleMacros(array $profile, $grams): array
    {
        $factor = $grams / $profile['basisGrams'];
        $scale = function ($v) use ($factor) {
            return $v === null ? null : self::r($v * $factor);
        };

        return [
            'calories' => self::r($profile['calories'] * $factor, 0),
            'protein' => self::r($profile['protein'] * $factor),
            'carbs' => self::r($profile['carbs'] * $factor),
            'fat' => self::r($profile['fat'] * $factor),
            'fiber' => $scale($profile['fiber'] ?? null),
            'sugar' => $scale($profile['sugar'] ?? null),
        ];
    }

    /** Normalises a profile to per-100 g values. */
    public static function per100g(array $profile): array
    {
        return self::scaleMacros($profile, 100);
    }

    public static function sumMacros(array $items): array
    {
        $total = function (string $key) use ($items) {
            $sum = 0;
            foreach ($items as $m) $sum += $m[$key] ?? 0;
            return self::r($sum);
        };
        $calories = 0;
        foreach ($items as $m) $calories += $m['calories'];

        return [
            'calories' => self::r($calories, 0),
            'protein' => $total('protein'),
            'carbs' => $total('carbs'),
            'fat' => $total('fat'),
            'fiber' => $total('fiber'),
            'sugar' => $total('sugar'),
        ];
    }

    /** Calories implied by the macros (Atwater 4/4/9). */
    public static function macroCalories(array $m): float
    {
        return $m['protein'] * 4 + $m['carbs'] * 4 + $m['fat'] * 9;
    }

    /** Share of energy from each macro, in %, summing to ~100. */
    public static function energySplit(array $macros): array
    {
        $kcal = self::macroCalories($macros);
        if ($kcal == 0) {
            return ['proteinPct' => 0, 'carbsPct' => 0, 'fatPct' => 0];
        }
        return [
            'proteinPct' => self::r(($macros['protein'] * 4 * 100) / $kcal),
            'carbsPct' => self::r(($macros['carbs'] * 4 * 100) / $kcal),
            'fatPct' => self::r(($macros['fat'] * 9 * 100) / $kcal),
        ];
    }

    /**
     * Grams of protein per 100 kcal: how "protein-efficient" a food is.
     * Uses the larger of stated and macro-implied calories, so an
     * under-reported calorie value cannot inflate the score.
     */
    public static function proteinDensity(array $macros): float
    {
        $kcal = max($macros['calories'], self::macroCalories($macros));
        return $kcal > 0 ? self::r(($macros['protein'] * 100) / $kcal) : 0;
    }

    /**
     * 0-100 protein quality score for EatProtein rankings. 25 g protein per
     * 100 kcal (pure protein) scores 100.
     */
    public static function proteinScore(array $macros): float
    {
        return min(100, Js::round((self::proteinDensity($macros) / 25) * 100));
    }

    /** Claim-style labels from per-100 g values. */
    public static function classify(array $per100): array
    {
        $labels = [];
        $proteinPct = self::energySplit($per100)['proteinPct'];
        $t = self::THRESHOLDS;

        if ($proteinPct >= $t['highProteinEnergyPct']) $labels[] = 'HIGH_PROTEIN';
        elseif ($proteinPct >= $t['sourceOfProteinEnergyPct']) $labels[] = 'SOURCE_OF_PROTEIN';

        if ($per100['carbs'] <= $t['zeroCarbGrams']) $labels[] = 'ZERO_CARB';
        elseif ($per100['carbs'] <= $t['lowCarbGrams']) $labels[] = 'LOW_CARB';
        elseif ($per100['carbs'] >= $t['highCarbGrams']) $labels[] = 'HIGH_CARB';

        if ($per100['fat'] <= $t['fatFreeGrams']) $labels[] = 'FAT_FREE';
        elseif ($per100['fat'] <= $t['lowFatGrams']) $labels[] = 'LOW_FAT';
        elseif ($per100['fat'] >= $t['highFatGrams']) $labels[] = 'HIGH_FAT';

        if ($per100['calories'] <= $t['lowCalorieKcal']) $labels[] = 'LOW_CALORIE';
        elseif ($per100['calories'] >= $t['energyDenseKcal']) $labels[] = 'ENERGY_DENSE';

        if (($per100['fiber'] ?? 0) >= $t['highFiberGrams']) $labels[] = 'HIGH_FIBER';

        return $labels;
    }

    /** Dry foods (seeds, nuts, flours, pulses, grains, spices) are energy dense. */
    private const DRY_FOOD = '/seed|\bnuts?\b|dry fruit|flour|grain|cereal|cerals|lentil|pulse|millet|legume|spice|masala/i';
    private const MIN_DRY_FOOD_KCAL = 200;

    /** Category-aware plausibility: "Kalonji seeds, 20 kcal / 100 g" is impossible for a seed. */
    public static function checkPlausibility(array $per100, ?string $subCategoryName = null): array
    {
        if ($subCategoryName && preg_match(self::DRY_FOOD, $subCategoryName) && $per100['calories'] < self::MIN_DRY_FOOD_KCAL) {
            $first = trim(explode("\n", $subCategoryName)[0]);
            return [[
                'code' => 'IMPLAUSIBLE_FOR_DRY_FOOD',
                'message' => Js::num($per100['calories']) . " kcal per 100 g is too low for a dry product ($first); values look cooked or wrong",
            ]];
        }
        return [];
    }

    /** Sanity checks that catch bad data entry (common in the legacy catalog). */
    public static function checkQuality(array $per100): array
    {
        $issues = [];
        $implied = self::macroCalories($per100);

        if ($per100['protein'] + $per100['carbs'] + $per100['fat'] == 0) {
            return [['code' => 'NO_MACROS', 'message' => 'Protein, carbs and fat are all zero']];
        }

        if ($per100['protein'] + $per100['carbs'] + $per100['fat'] > 100.5) {
            $issues[] = ['code' => 'MACROS_EXCEED_WEIGHT', 'message' => 'Protein + carbs + fat exceed 100 g per 100 g'];
        }

        $gap = abs($per100['calories'] - $implied) / max($implied, 1);
        if ($gap > self::THRESHOLDS['calorieTolerance']) {
            $issues[] = [
                'code' => 'CALORIES_MISMATCH',
                'message' => 'Stated ' . Js::num($per100['calories']) . ' kcal vs ' . Js::num(Js::round($implied)) . ' kcal from macros',
            ];
        }

        return $issues;
    }

    /** Human-readable line, replacing the legacy hand-written `summary`. */
    public static function summarize(string $name, array $per100): string
    {
        $split = self::energySplit($per100);
        return 'There are ' . Js::num(Js::round($per100['calories'])) . " calories in 100 grams of $name. " .
            'Calories breakdown: ' . Js::num($split['fatPct']) . '% fat, ' . Js::num($split['carbsPct']) . '% carbs, ' .
            Js::num($split['proteinPct']) . '% protein.';
    }

    private const GRAMS_PER_UNIT = [
        'g' => 1, 'gm' => 1, 'gms' => 1, 'gram' => 1, 'grams' => 1, 'kg' => 1000,
        // Liquids are approximated at 1 g/ml.
        'ml' => 1, 'ltr' => 1000, 'l' => 1000, 'litre' => 1000, 'liter' => 1000,
    ];

    /**
     * Weight of a sellable pack. Weight/volume units convert directly; count
     * units (pcs, plate, pack, cup...) need the product's servingGrams.
     * Null when the weight cannot be known.
     */
    public static function packGrams($quantity, string $measure, $servingGrams = null): ?float
    {
        $unit = strtolower(trim($measure));
        if (array_key_exists($unit, self::GRAMS_PER_UNIT)) {
            return $quantity > 0 ? (float) ($quantity * self::GRAMS_PER_UNIT[$unit]) : null;
        }
        if ($servingGrams && $servingGrams > 0) {
            return (float) (($quantity > 0 ? $quantity : 1) * $servingGrams);
        }
        return null;
    }
}
