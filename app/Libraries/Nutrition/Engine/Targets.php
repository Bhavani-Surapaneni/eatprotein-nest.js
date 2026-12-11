<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Daily calorie and macro targets for a body profile: weightKg, heightCm,
 * age, gender (MALE / FEMALE / OTHER...), activityLevel, goal.
 */
class Targets
{
    public const GENDERS = ['MALE', 'FEMALE', 'OTHER', 'PREFER_NOT_TO_SAY'];

    public const ACTIVITY_FACTOR = [
        'SEDENTARY' => 1.2,
        'LIGHTLY_ACTIVE' => 1.375,
        'MODERATELY_ACTIVE' => 1.55,
        'VERY_ACTIVE' => 1.725,
        'EXTRA_ACTIVE' => 1.9,
    ];

    /** Calorie adjustment applied to maintenance energy (TDEE). */
    public const GOAL_CALORIE_FACTOR = ['WEIGHT_LOSS' => 0.8, 'MAINTENANCE' => 1, 'MUSCLE_GAIN' => 1.1];

    /** Protein g per kg body weight; higher when cutting to keep muscle. */
    private const GOAL_PROTEIN_PER_KG = ['WEIGHT_LOSS' => 1.8, 'MAINTENANCE' => 1.2, 'MUSCLE_GAIN' => 2.0];

    /**
     * Mifflin-St Jeor and these goal factors are validated for adults only, so
     * no calorie or macro targets are given below this age (POST /targets
     * rejects it; saved profiles get null targets and TARGETS_UNAVAILABLE_UNDER_18).
     */
    public const MIN_AGE = 18;

    /** Why a saved person has no calorie targets, or null when they can have them. */
    public static function unavailableFor(?int $age): ?array
    {
        if ($age === null || $age >= self::MIN_AGE) return null;
        return [
            'code' => 'TARGETS_UNAVAILABLE_UNDER_18',
            'message' => 'Calorie and macro targets are only calculated for people aged ' . self::MIN_AGE . ' or older.',
        ];
    }

    private const FAT_ENERGY_SHARE = 0.25;
    private const FIBER_PER_1000_KCAL = 14;
    private const MIN_CALORIES = 1200;

    /** Mifflin-St Jeor basal metabolic rate, kcal/day. */
    public static function bmr(array $p): float
    {
        $base = 10 * $p['weightKg'] + 6.25 * $p['heightCm'] - 5 * $p['age'];
        $offset = $p['gender'] === 'MALE' ? 5 : ($p['gender'] === 'FEMALE' ? -161 : -78);
        return $base + $offset;
    }

    public static function daily(array $profile): array
    {
        $basal = self::bmr($profile);
        $tdee = $basal * self::ACTIVITY_FACTOR[$profile['activityLevel']];
        $calories = max(self::MIN_CALORIES, Js::round($tdee * self::GOAL_CALORIE_FACTOR[$profile['goal']]));

        $proteinPerKg = self::GOAL_PROTEIN_PER_KG[$profile['goal']];
        $protein = Js::round($profile['weightKg'] * $proteinPerKg);
        $fat = Js::round(($calories * self::FAT_ENERGY_SHARE) / 9);
        $carbs = max(0, Js::round(($calories - $protein * 4 - $fat * 9) / 4));

        return [
            'bmr' => Js::round($basal),
            'tdee' => Js::round($tdee),
            'calories' => $calories,
            'protein' => $protein,
            'carbs' => $carbs,
            'fat' => $fat,
            'fiber' => Js::round(($calories / 1000) * self::FIBER_PER_1000_KCAL),
            'proteinPerKg' => $proteinPerKg,
            // This protein follows the fitness goal; driProtein is the plain DRI
            // number for the same person (the one on the home ring).
            'proteinBasis' => 'GOAL',
            'driProtein' => ProteinCalculator::forPerson(
                (int) $profile['age'], $profile['lifeStage'] ?? null, $profile['gender'], $profile['weightKg'], $profile['heightCm']
            )['dailyProtein'],
        ];
    }

    /** How much of each daily target a set of macros covers, in %. */
    public static function coverage(array $eaten, array $targets): array
    {
        $pct = function ($a, $b) {
            return $b ? Js::round((($a ?? 0) * 100) / $b) : null;
        };
        return [
            'calories' => $pct($eaten['calories'] ?? null, $targets['calories'] ?? null),
            'protein' => $pct($eaten['protein'] ?? null, $targets['protein'] ?? null),
            'carbs' => $pct($eaten['carbs'] ?? null, $targets['carbs'] ?? null),
            'fat' => $pct($eaten['fat'] ?? null, $targets['fat'] ?? null),
            'fiber' => $pct($eaten['fiber'] ?? null, $targets['fiber'] ?? null),
        ];
    }
}
