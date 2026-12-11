<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Dates;
use App\Libraries\Nutrition\Engine\ProteinCalculator;
use App\Libraries\Nutrition\Engine\Targets;

/**
 * The user's body profile (nutrition_user_profile; the legacy `user` table
 * has no height, weight or birth date) turned into daily targets.
 *
 * The profile is the source of truth for the user. Their SELF row in the
 * Family Protein Planner is a linked copy, re-synced on every save.
 */
class UserProfiles
{
    public const COLUMNS = [
        'weightKg' => 'weight_kg',
        'heightCm' => 'height_cm',
        'dateOfBirth' => 'date_of_birth',
        'dobEstimated' => 'dob_estimated',
        'gender' => 'gender',
        'lifeStage' => 'life_stage',
        'activityLevel' => 'activity_level',
        'fitnessGoal' => 'fitness_goal',
        'foodPreference' => 'food_preference',
    ];

    public static function find(string $userId): array
    {
        $r = Db::row('SELECT * FROM nutrition_user_profile WHERE user_id = ?', [$userId]);
        $dob = $r['date_of_birth'] ?? null;
        return [
            'age' => $dob ? Dates::ageOn($dob) : null,
            'weightKg' => Db::num($r['weight_kg'] ?? null),
            'heightCm' => Db::num($r['height_cm'] ?? null),
            'dateOfBirth' => $dob,
            // True when the app sent only an age (e.g. "Save to my profile" from the calculator).
            'dobEstimated' => !empty($r['dob_estimated']),
            'gender' => $r['gender'] ?? null,
            'lifeStage' => $r['life_stage'] ?? 'NONE',
            'activityLevel' => $r['activity_level'] ?? null,
            'fitnessGoal' => $r['fitness_goal'] ?? null,
            'foodPreference' => $r['food_preference'] ?? null,
        ];
    }

    /**
     * Saves the fields given (null clears one) and re-syncs the SELF family
     * member, in one transaction. Returns the profile, its protein result and
     * targets, the SELF member id and where the app goes next.
     */
    public static function save(string $userId, array $fields): array
    {
        $row = [];
        foreach ($fields as $field => $value) $row[self::COLUMNS[$field]] = $value;

        $selfMemberId = Db::transaction(function () use ($userId, $row) {
            // Check the profile as it will be after this save (a PUT may send only some fields).
            $current = Db::row('SELECT * FROM nutrition_user_profile WHERE user_id = ? FOR UPDATE', [$userId]);
            $merged = array_merge($current ?: [], $row);
            $dob = $merged['date_of_birth'] ?? null;
            $problems = ProteinCalculator::personProblems(
                $dob ? Dates::ageOn($dob) : null,
                $merged['gender'] ?? null,
                $merged['life_stage'] ?? null,
                Db::num($merged['weight_kg'] ?? null),
                Db::num($merged['height_cm'] ?? null)
            );
            if ($problems) throw ApiError::validation($problems);

            $now = Db::now();
            if ($current) {
                if ($row) Db::conn()->table('nutrition_user_profile')->where('user_id', $userId)->update($row + ['updated_at' => $now]);
            } elseif ($row) {
                Db::insert('nutrition_user_profile', $row + ['user_id' => $userId, 'created_at' => $now, 'updated_at' => $now]);
            }
            return Family::syncSelf($userId);
        });

        $profile = self::tryGet($userId);
        $out = self::forApi(['profile' => self::find($userId)]
            + (isset($profile['missingFields']) ? ['profileIncomplete' => $profile] : $profile));
        $out['protein'] = isset($profile['body']) ? self::protein($profile['body']) : null;
        $out['selfMemberId'] = $selfMemberId;
        $out['onboarding'] = self::onboarding($userId, $profile);
        return $out;
    }

    /**
     * The profile as the API shows it: `category` (ADULT, KID, PREGNANT,
     * LACTATING, BODYBUILDER) in place of the stored life stage, in both
     * `profile` and `body`.
     */
    public static function forApi(array $result): array
    {
        foreach (['profile', 'body'] as $key) {
            if (!isset($result[$key])) continue;
            $part = $result[$key];
            $category = ProteinCalculator::categoryOf($part['lifeStage'] ?? null, $part['age'] ?? null);
            $out = [];
            foreach ($part as $k => $v) {
                if ($k === 'lifeStage') $out['category'] = $category;
                else $out[$k] = $v;
            }
            $result[$key] = $out;
        }
        return $result;
    }

    /** Throws 422 PROFILE_INCOMPLETE listing the fields the app must ask for. */
    public static function get(string $userId): array
    {
        $profile = self::tryGet($userId);
        if (isset($profile['missingFields'])) {
            throw ApiError::unprocessable('Complete your profile to get personalised nutrition targets', [
                'code' => 'PROFILE_INCOMPLETE',
                'missingFields' => $profile['missingFields'],
            ]);
        }
        return $profile;
    }

    /** body, diet, targets, assumed; or missingFields (weightKg, heightCm, dateOfBirth, gender; send age for dateOfBirth). */
    public static function tryGet(string $userId): array
    {
        $user = self::find($userId);
        $weightKg = $user['weightKg'] ?: null;
        $heightCm = $user['heightCm'] ?: null;
        if (!$weightKg || !$heightCm || !$user['dateOfBirth'] || !$user['gender']) {
            $missing = [];
            if (!$weightKg) $missing[] = 'weightKg';
            if (!$heightCm) $missing[] = 'heightCm';
            if (!$user['dateOfBirth']) $missing[] = 'dateOfBirth';
            if (!$user['gender']) $missing[] = 'gender';
            return ['missingFields' => $missing];
        }

        // Activity and goal have safe defaults; tell the app which were assumed
        // so it can nudge the user to set them.
        $assumed = [];
        $activityLevel = $user['activityLevel'];
        if (!$activityLevel) {
            $activityLevel = 'LIGHTLY_ACTIVE';
            $assumed[] = 'activityLevel';
        }
        $goal = $user['fitnessGoal'];
        if (!$goal) {
            $goal = 'MAINTENANCE';
            $assumed[] = 'fitnessGoal';
        }

        $body = [
            'weightKg' => $weightKg,
            'heightCm' => $heightCm,
            'age' => $user['age'],
            'gender' => $user['gender'],
            'lifeStage' => $user['lifeStage'],
            'activityLevel' => $activityLevel,
            'goal' => $goal,
        ];
        // Under 18 the adult formula would be wrong: no targets, with the reason.
        $unavailable = Targets::unavailableFor($user['age']);
        return [
            'body' => $body,
            'diet' => $user['foodPreference'],
            'targets' => $unavailable ? null : Targets::daily($body),
            'targetsUnavailable' => $unavailable,
            'assumed' => $assumed,
        ];
    }

    /** 422 when the complete profile has no calorie targets (under 18), for routes that need them. */
    public static function requireTargets(array $profile): void
    {
        if ($profile['targets'] === null) {
            throw ApiError::unprocessable($profile['targetsUnavailable']['message'], $profile['targetsUnavailable']);
        }
    }

    /**
     * Where the app goes after login or a save: PROFILE until the body profile
     * is complete, then DONE. Family is never forced (it lives under the Health icon).
     * @param array|null $profile tryGet() when the caller already has it
     */
    public static function onboarding(string $userId, ?array $profile = null): array
    {
        $profile = $profile ?? self::tryGet($userId);
        $missing = $profile['missingFields'] ?? [];
        return [
            'isFirstTime' => !Db::row('SELECT user_id FROM nutrition_user_profile WHERE user_id = ?', [$userId]),
            'profileComplete' => !$missing,
            'missingFields' => $missing,
            'nextStep' => $missing ? 'PROFILE' : 'DONE',
        ];
    }

    /** The DRI protein result for a complete profile body, as the calculator shows it. */
    public static function protein(array $body): array
    {
        $calc = ProteinCalculator::forPerson($body['age'], $body['lifeStage'], $body['gender'], $body['weightKg'], $body['heightCm']);
        return [
            'category' => $calc['category'],
            'dailyProtein' => $calc['dailyProtein'],
            // The calculator's DRI number, before any manual goal on the SELF card.
            'proteinBasis' => 'DRI',
            'proteinPerKg' => $calc['proteinPerKg'],
            'bmi' => $calc['bmi'],
            'bmiCategory' => $calc['bmiCategory'],
            'bmiCategoryCode' => $calc['bmiCategoryCode'],
            'bmiIsAdultScale' => $calc['bmiIsAdultScale'],
            'bmiAdvisory' => $calc['bmiAdvisory'],
        ];
    }
}
