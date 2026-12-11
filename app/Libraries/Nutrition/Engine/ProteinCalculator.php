<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Standalone daily-protein and BMI calculator for the app's "Protein
 * Calculator" and "Family Protein Planner" screens.
 *
 * This is NOT the goal/activity based Targets engine. It follows the plain
 * dietary reference intakes (IOM/DRI) the app cites: a protein RDA expressed
 * as grams per kg of body weight, which depends only on life stage and age.
 *
 *   Adults (19+)        0.8  g/kg      (DRI RDA)
 *   Teens (14-18)       0.85 g/kg
 *   Children (4-13)     0.95 g/kg
 *   Toddlers (1-3)      1.05 g/kg
 *   Pregnant            1.1  g/kg
 *   Breastfeeding       1.3  g/kg
 *   Body builder        1.6  g/kg   (sports range 1.4-2.0, not a DRI value)
 *
 * ADULT and KID are worked out from age (adult = 19+, the DRI and WHO
 * BMI-for-age boundary), so the tab the user picked can't contradict the age.
 * PREGNANT, LACTATING and BODYBUILDER are life stages the user chooses.
 *
 * BMI = weight(kg) / height(m)^2, classified with the WHO table shown on the
 * calculator screen.
 */
class ProteinCalculator
{
    public const CATEGORIES = ['ADULT', 'KID', 'PREGNANT', 'LACTATING', 'BODYBUILDER'];
    /**
     * Same list as profiles and family members (Targets::GENDERS), so "Save to
     * my profile" always works. Gender does not change the protein rate; only
     * PREGNANT / LACTATING need FEMALE (personProblems).
     */
    public const GENDERS = Targets::GENDERS;

    /** Below this age a person is a KID: DRI child/teen rates and BMI-for-age. */
    public const ADULT_AGE = 19;

    /** Youngest age each chosen life stage applies to (DRI pregnancy/lactation start at 14). */
    public const MIN_AGE = ['PREGNANT' => 14, 'LACTATING' => 14, 'BODYBUILDER' => 14];

    /** Plausible BMI range; anything outside is a typo in weight or height. */
    public const BMI_MIN = 8;
    public const BMI_MAX = 100;

    /** Life stage saved on a user profile or family member; NONE (or null) = by age. */
    public const LIFE_STAGES = ['NONE', 'PREGNANT', 'LACTATING', 'BODYBUILDER'];

    /** ADULT or KID by age. */
    public static function categoryForAge(int $age): string
    {
        return $age < self::ADULT_AGE ? 'KID' : 'ADULT';
    }

    /**
     * The category to calculate with: a chosen life stage stays as it is,
     * ADULT / KID follow the age.
     */
    public static function effectiveCategory(string $category, int $age): string
    {
        return isset(self::MIN_AGE[$category]) ? $category : self::categoryForAge($age);
    }

    /** Protein grams per kg of body weight per day, by life stage. */
    public static function proteinPerKg(string $category, int $age): float
    {
        switch ($category) {
            case 'PREGNANT':
                return 1.1;
            case 'LACTATING':
                return 1.3;
            case 'BODYBUILDER':
                return 1.6;
            case 'KID':
                if ($age <= 3) return 1.05;   // toddlers 1-3
                if ($age <= 13) return 0.95;  // children 4-13
                return 0.85;                  // teens 14-18
            default:
                return 0.8;                   // adults 19+
        }
    }

    /** weight(kg) / height(m)^2, to two decimals. */
    public static function bmi(float $weightKg, float $heightCm): float
    {
        $metres = $heightCm / 100;
        return Js::roundTo($weightKg / ($metres * $metres), 2);
    }

    /** WHO classes, matching the table on the calculator screen. */
    public static function bmiClass(float $bmi): array
    {
        if ($bmi < 16)   return ['VERY_SEVERELY_UNDERWEIGHT', 'Very Severely Underweight'];
        if ($bmi < 17)   return ['SEVERELY_UNDERWEIGHT', 'Severely Underweight'];
        if ($bmi < 18.5) return ['UNDERWEIGHT', 'Underweight'];
        if ($bmi < 25)   return ['NORMAL', 'Normal'];
        if ($bmi < 30)   return ['OVERWEIGHT', 'Overweight'];
        if ($bmi < 35)   return ['OBESE_CLASS_I', 'Obese Class I'];
        if ($bmi < 40)   return ['OBESE_CLASS_II', 'Obese Class II'];
        return ['OBESE_CLASS_III', 'Obese Class III'];
    }

    private static function bmiMessage(string $code, string $category): string
    {
        if ($category === 'PREGNANT' || $category === 'LACTATING') {
            return 'BMI is not a reliable measure during pregnancy or breastfeeding.';
        }
        if ($category === 'BODYBUILDER' && in_array($code, ['OVERWEIGHT', 'OBESE_CLASS_I', 'OBESE_CLASS_II', 'OBESE_CLASS_III'], true)) {
            return 'BMI can overstate body fat for muscular people, so read it with care.';
        }
        if (in_array($code, ['VERY_SEVERELY_UNDERWEIGHT', 'SEVERELY_UNDERWEIGHT', 'UNDERWEIGHT'], true)) {
            return 'Eating enough protein and calories can help you reach a healthier weight.';
        }
        if ($code === 'NORMAL') {
            return "You're in a healthy weight range — keep it up.";
        }
        if ($code === 'OVERWEIGHT') {
            return 'Small changes can help you reach a healthier weight.';
        }
        return 'A balanced nutrition plan can help you reach a healthier weight.';
    }

    /** Healthy weight range (kg) for this height, BMI 18.5-24.9. */
    public static function healthyWeight(float $heightCm): array
    {
        $metres = $heightCm / 100;
        $area = $metres * $metres;
        return ['min' => Js::roundTo(18.5 * $area, 1), 'max' => Js::roundTo(24.9 * $area, 1)];
    }

    /** True when weight and height give a BMI a real person can have. */
    public static function isPlausible(float $weightKg, float $heightCm): bool
    {
        $bmi = self::bmi($weightKg, $heightCm);
        return $bmi >= self::BMI_MIN && $bmi <= self::BMI_MAX;
    }

    /** Life stage names as the app shows them. */
    private const STAGE_LABELS = ['PREGNANT' => 'Pregnant', 'LACTATING' => 'Breastfeeding', 'BODYBUILDER' => 'Bodybuilder'];

    /**
     * Why a person's details don't fit together, or [] when they do, as
     * {field, code, message, legacy} (message for the user, legacy for the old
     * string list). Any value may be null (not known yet); only known pairs are checked.
     */
    public static function personProblems(?int $age, ?string $gender, ?string $lifeStage, ?float $weightKg, ?float $heightCm): array
    {
        $problems = [];
        $stage = $lifeStage === 'NONE' ? null : $lifeStage;
        if ($stage !== null && $age !== null && $age < self::MIN_AGE[$stage]) {
            $problems[] = [
                'field' => 'age',
                'code' => 'CATEGORY_AGE',
                'message' => self::STAGE_LABELS[$stage] . ' needs age ' . self::MIN_AGE[$stage] . ' or older.',
                'legacy' => "age must be at least " . self::MIN_AGE[$stage] . " for $stage",
            ];
        }
        if (in_array($stage, ['PREGNANT', 'LACTATING'], true) && $gender !== null && $gender !== 'FEMALE') {
            $problems[] = [
                'field' => 'gender',
                'code' => 'CATEGORY_GENDER',
                'message' => 'Pregnant and breastfeeding apply to women only.',
                'legacy' => "category $stage needs gender FEMALE",
            ];
        }
        if ($weightKg && $heightCm && !self::isPlausible($weightKg, $heightCm)) {
            $problems[] = [
                'field' => 'weightKg',
                'code' => 'UNLIKELY_BMI',
                'message' => "Weight and height don't look right together. Check the units.",
                'legacy' => sprintf('weightKg and heightCm give a BMI outside %d-%d; check the units', self::BMI_MIN, self::BMI_MAX),
            ];
        }
        return $problems;
    }

    /**
     * The public calculator's answer. ADULT / KID always follow the age; when an
     * old app build sent a `category` that disagrees, say what was used instead.
     * @param array $p lifeStage (stored form of category), gender, age, weightKg, heightCm, requestedCategory (validated)
     */
    public static function forCalculator(array $p): array
    {
        $r = self::forPerson($p['age'], $p['lifeStage'], $p['gender'], $p['weightKg'], $p['heightCm']);
        unset($r['lifeStage']); // the API speaks of category only
        $requested = $p['requestedCategory'] ?? null;
        $adjusted = in_array($requested, ['ADULT', 'KID'], true) && $requested !== $r['category'];
        return [
            'category' => $r['category'],
            'requestedCategory' => $requested,
            'categoryAdjusted' => $adjusted,
            'notice' => $adjusted ? self::rateNotice($r['category'], $p['age'], $r['proteinPerKg']) : null,
        ] + $r + [
            // Everything PUT /me/profile needs is here, so the app can offer "Save to my profile".
            'canSaveToProfile' => $r['gender'] !== null,
        ];
    }

    /** The category shown for a saved person: the stored life stage, else ADULT / KID by age. */
    public static function categoryOf(?string $lifeStage, ?int $age): ?string
    {
        if ($lifeStage !== null && $lifeStage !== 'NONE') return $lifeStage;
        return $age !== null ? self::categoryForAge($age) : null;
    }

    /** "Age 15 uses the rate for teens (0.85 g/kg)." */
    private static function rateNotice(string $category, int $age, float $perKg): string
    {
        if ($category === 'ADULT') return "Age $age uses the adult rate ($perKg g/kg).";
        $group = $age <= 3 ? 'toddlers' : ($age <= 13 ? 'children' : 'teens');
        return "Age $age uses the rate for $group ($perKg g/kg).";
    }

    /** The result for a saved person: ADULT / KID by age unless a life stage is set. */
    public static function forPerson(int $age, ?string $lifeStage, ?string $gender, float $weightKg, float $heightCm): array
    {
        $stage = $lifeStage === 'NONE' ? null : $lifeStage;
        return self::calculate([
            'category' => $stage ?? self::categoryForAge($age),
            'gender' => $gender,
            'age' => $age,
            'weightKg' => $weightKg,
            'heightCm' => $heightCm,
        ]) + ['lifeStage' => $stage ?? 'NONE'];
    }

    /**
     * The full result for one person.
     * @param array $p category, gender, age, weightKg, heightCm (already validated)
     */
    public static function calculate(array $p): array
    {
        $category = self::effectiveCategory($p['category'], $p['age']);
        $perKg = self::proteinPerKg($category, $p['age']);
        // Exact grams (not rounded to a whole number). roundTo(…, 2) only removes
        // float noise, e.g. 33 × 0.95 = 31.349999999999998 → 31.35.
        $dailyProtein = Js::roundTo($p['weightKg'] * $perKg, 2);

        $bmi = self::bmi($p['weightKg'], $p['heightCm']);
        // The WHO classes, messages and healthy-weight range are for adults. For
        // under-19s BMI must be read as a BMI-for-age percentile, which is not built
        // yet, so none of them is returned: a healthy child must never be told they
        // are "underweight" or given an adult weight range.
        $isMinor = $p['age'] < self::ADULT_AGE;
        [$code, $label] = $isMinor ? [null, null] : self::bmiClass($bmi);

        return [
            'category' => $category,
            // What the client sent; differs from category when the age moved ADULT <-> KID.
            'requestedCategory' => $p['category'],
            'gender' => $p['gender'],
            'age' => $p['age'],
            'weightKg' => $p['weightKg'],
            'heightCm' => $p['heightCm'],
            // Daily protein target.
            'dailyProtein' => $dailyProtein,
            'proteinPerKg' => $perKg,
            // Body mass index and its WHO class (adults only; null for under-19s).
            'bmi' => $bmi,
            'bmiCategory' => $label,
            'bmiCategoryCode' => $code,
            // Adult BMI classes do not apply to children/teens.
            'bmiIsAdultScale' => !$isMinor,
            'bmiAdvisory' => $isMinor
                ? 'For children and teenagers, BMI should be interpreted as a BMI-for-age percentile, not by the adult categories.'
                : null,
            'bmiMessage' => $isMinor ? null : self::bmiMessage($code, $category),
            'healthyWeightKg' => $isMinor ? null : self::healthyWeight($p['heightCm']),
        ];
    }
}