<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Nutri-Score (2023 algorithm), per 100 g: the "general foods" table, the
 * "fats, oils, nuts and seeds" table for nuts, seeds, oils and ghee, and
 * per 100 ml the "beverages" table (2023 update) for drinks, milk included.
 */
class NutriScore
{
    public const GRADES = ['A', 'B', 'C', 'D', 'E'];

    private const KJ_PER_KCAL = 4.184;

    // Points = number of thresholds strictly exceeded.
    private const ENERGY_KJ = [335, 670, 1005, 1340, 1675, 2010, 2345, 2680, 3015, 3350];
    private const SAT_FAT = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];
    private const SUGARS = [3.4, 6.8, 10, 14, 17, 20, 24, 27, 31, 34, 37, 41, 44, 48, 51];
    private const SALT = [0.2, 0.4, 0.6, 0.8, 1, 1.2, 1.4, 1.6, 1.8, 2, 2.2, 2.4, 2.6, 2.8, 3, 3.2, 3.4, 3.6, 3.8, 4];
    private const PROTEIN = [2.4, 4.8, 7.2, 9.6, 12, 14, 17];
    private const FIBER = [3, 4.1, 5.2, 6.3, 7.4];

    /** Protein only counts when negative points are below this (except for cheese). */
    private const PROTEIN_CAP_NEGATIVE = 11;
    /** 2023: red meat products earn at most this many protein points. */
    private const RED_MEAT_MAX_PROTEIN_POINTS = 2;

    /**
     * Fats, oils, nuts and seeds (2023): "energy from saturates" replaces
     * energy, the saturated fat / total fat ratio replaces saturated fat,
     * protein counts only below 7 negative points, and A ends at -6.
     */
    private const KJ_PER_G_SATURATES = 37;
    private const ENERGY_FROM_SATURATES_KJ = [120, 240, 360, 480, 600, 720, 840, 960, 1080, 1200];
    private const SAT_FAT_RATIO_PCT = [10, 16, 22, 28, 34, 40, 46, 52, 58, 64];
    private const FATS_PROTEIN_CAP_NEGATIVE = 7;
    private const FATS_A_MAX = -6;

    /**
     * Beverages (2023 update, per 100 ml): own energy, sugar and protein
     * steps, 4 points for non-nutritive sweeteners, protein always counts,
     * and only water is A (B up to 2, C up to 6, D up to 9, then E).
     */
    private const BEVERAGE_ENERGY_KJ = [30, 90, 150, 210, 240, 270, 300, 330, 360, 390];
    private const BEVERAGE_SUGARS = [0.5, 2, 3.5, 5, 6, 7, 8, 9, 10, 11];
    private const BEVERAGE_PROTEIN = [1.2, 1.5, 1.8, 2.1, 2.4, 2.7, 3.0];
    private const BEVERAGE_SWEETENER_POINTS = 4;
    /** Non-nutritive sweeteners: acesulfame K, aspartame, cyclamate, saccharin, sucralose, thaumatin, NHDC, steviol glycosides, neotame, aspartame-acesulfame salt, advantame. */
    private const SWEETENER_CODES = '/^INS (950|951|952|954|955|957|959|960[a-d]?|961|962|969)$/';
    private const SWEETENER_NAMES = '/acesulfame|aspartame|cyclamate|saccharin|sucralose|thaumatin|neohesperidin|stevia|steviol|neotame|advantame/i';
    /** Plain water, still or sparkling, with nothing else listed. */
    private const WATER_ONLY = '/^\s*((packaged|natural|mineral|spring|drinking|purified|carbonated|sparkling|soda)\s+)*water\.?\s*$/i';

    private static function points($value, array $thresholds): int
    {
        $n = 0;
        foreach ($thresholds as $t) if ($value > $t) $n++;
        return $n;
    }

    /** Bands that start at their threshold ("< 10", "10 to < 16"...): points = thresholds reached. */
    private static function pointsFrom($value, array $thresholds): int
    {
        $n = 0;
        foreach ($thresholds as $t) if ($value >= $t) $n++;
        return $n;
    }

    private static function fvlPoints($pct): int
    {
        if ($pct > 80) return 5;
        if ($pct > 60) return 2;
        if ($pct > 40) return 1;
        return 0;
    }

    public static function grade($score, bool $fatsNutsSeeds = false): string
    {
        if ($score <= ($fatsNutsSeeds ? self::FATS_A_MAX : 0)) return 'A';
        if ($score <= 2) return 'B';
        if ($score <= 10) return 'C';
        if ($score <= 18) return 'D';
        return 'E';
    }

    /** Salt (g) from sodium (mg). */
    public static function saltGrams($sodiumMg): float
    {
        return ($sodiumMg * 2.5) / 1000;
    }

    /**
     * Input: calories, protein, fiber?, sugar?, saturatedFat?, sodium? (mg),
     * fruitVegLegumePct?, fat?, fatsNutsSeeds?, cheese?, redMeat?.
     * Null when sugar, saturated fat or sodium is unknown.
     */
    public static function calculate(array $input): ?array
    {
        $sugar = $input['sugar'] ?? null;
        $saturatedFat = $input['saturatedFat'] ?? null;
        $sodium = $input['sodium'] ?? null;
        if ($sugar === null || $saturatedFat === null || $sodium === null) {
            return null;
        }

        // The fats table needs total fat for the saturated fat ratio.
        $fat = $input['fat'] ?? null;
        $fats = !empty($input['fatsNutsSeeds']) && $fat !== null;
        $energyPoints = $fats
            ? self::points($saturatedFat * self::KJ_PER_G_SATURATES, self::ENERGY_FROM_SATURATES_KJ)
            : self::points($input['calories'] * self::KJ_PER_KCAL, self::ENERGY_KJ);
        $satFatPoints = $fats
            ? self::pointsFrom($fat ? ($saturatedFat * 100) / $fat : 0, self::SAT_FAT_RATIO_PCT)
            : self::points($saturatedFat, self::SAT_FAT);
        $negative = $energyPoints + $satFatPoints + self::points($sugar, self::SUGARS) + self::points(self::saltGrams($sodium), self::SALT);

        $proteinCap = $fats ? self::FATS_PROTEIN_CAP_NEGATIVE : self::PROTEIN_CAP_NEGATIVE;
        $proteinCounts = $negative < $proteinCap || (!$fats && !empty($input['cheese']));
        $proteinPoints = $proteinCounts
            ? min(self::points($input['protein'], self::PROTEIN), !empty($input['redMeat']) ? self::RED_MEAT_MAX_PROTEIN_POINTS : PHP_INT_MAX)
            : 0;
        $positive = $proteinPoints
            + self::points($input['fiber'] ?? 0, self::FIBER)
            + self::fvlPoints($input['fruitVegLegumePct'] ?? 0);

        $score = $negative - $positive;
        return ['grade' => self::grade($score, $fats), 'points' => $score, 'negative' => $negative, 'positive' => $positive];
    }

    public static function beverageGrade($score, bool $water): string
    {
        if ($water) return 'A';
        if ($score <= 2) return 'B';
        if ($score <= 6) return 'C';
        if ($score <= 9) return 'D';
        return 'E';
    }

    /** Non-nutritive sweeteners by INS code (["INS 955"], "E955" typed by hand) or by name in the ingredient list. */
    public static function hasSweeteners(array $additives, ?string $ingredients): bool
    {
        foreach ($additives as $code) {
            $code = is_string($code) ? Additives::normalize($code) : null;
            if ($code !== null && preg_match(self::SWEETENER_CODES, $code)) return true;
        }
        return $ingredients !== null && preg_match(self::SWEETENER_NAMES, $ingredients) === 1;
    }

    /**
     * Beverages, per 100 ml. Input: calories, protein, fiber?, sugar?,
     * saturatedFat?, sodium? (mg), fruitVegLegumePct?, additives? (INS
     * codes), ingredients?. Null when sugar, saturated fat or sodium is unknown.
     */
    public static function calculateBeverage(array $input): ?array
    {
        $sugar = $input['sugar'] ?? null;
        $saturatedFat = $input['saturatedFat'] ?? null;
        $sodium = $input['sodium'] ?? null;
        if ($sugar === null || $saturatedFat === null || $sodium === null) {
            return null;
        }
        $ingredients = $input['ingredients'] ?? null;
        $sweeteners = self::hasSweeteners($input['additives'] ?? [], $ingredients);

        $negative = self::points($input['calories'] * self::KJ_PER_KCAL, self::BEVERAGE_ENERGY_KJ)
            + self::points($saturatedFat, self::SAT_FAT)
            + self::points($sugar, self::BEVERAGE_SUGARS)
            + self::points(self::saltGrams($sodium), self::SALT)
            + ($sweeteners ? self::BEVERAGE_SWEETENER_POINTS : 0);

        $fvl = $input['fruitVegLegumePct'] ?? 0;
        $positive = self::points($input['protein'], self::BEVERAGE_PROTEIN)
            + self::points($input['fiber'] ?? 0, self::FIBER)
            + ($fvl > 80 ? 6 : ($fvl > 60 ? 4 : ($fvl > 40 ? 2 : 0)));

        $score = $negative - $positive;
        // Only water is A: the ingredient list must say so, and nothing sweet or caloric is in it.
        $water = $ingredients !== null && preg_match(self::WATER_ONLY, $ingredients) === 1
            && $sugar <= 0.5 && $input['calories'] <= 1 && !$sweeteners;
        return ['grade' => self::beverageGrade($score, $water), 'points' => $score, 'negative' => $negative, 'positive' => $positive];
    }
}
