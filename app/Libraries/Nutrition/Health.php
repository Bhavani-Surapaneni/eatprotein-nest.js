<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Dates;
use App\Libraries\Nutrition\Engine\ProteinCalculator;

/**
 * The home screen "Health" section for the signed-in user: their own daily
 * protein ring (target vs eaten today) plus the Family Protein Planner total.
 *
 * The user's daily protein target is the standard DRI value from their saved
 * body profile (nutrition_user_profile), the same formula as the public
 * calculator — so "Calculate Now" and the home ring always agree. "Consumed"
 * is today's protein from the user's own food diary.
 *
 * Always answers 200 with a `state` (NEEDS_PROFILE or READY), so the app
 * picks the right card without handling errors.
 */
class Health
{
    /** @param array|null $family Family::summary() for the same date when the caller already has it */
    public static function summary(string $userId, ?string $date, ?array $family = null): array
    {
        $date = $date ?: Dates::todayIst();
        $profile = UserProfiles::tryGet($userId);
        $user = self::userRing($userId, $date, $profile);
        $family = $family ?? Family::summary($userId, $date);
        $onboarding = UserProfiles::onboarding($userId, $profile);

        return [
            'date' => $date,
            'state' => $onboarding['profileComplete'] ? 'READY' : 'NEEDS_PROFILE',
            'onboarding' => $onboarding + [
                // Kept for current app builds.
                'familyCount' => $family['memberCount'],
                'hasSelfMember' => Family::selfId($userId) !== null,
            ],
            'user' => $user,
            'family' => self::familyBlock($family),
        ];
    }

    /** The line under the home card's bar: "Need 48g more today." */
    private static function remainingMessage(?int $remaining): string
    {
        if ($remaining === null) return 'Find your daily protein goal to track it here.';
        return $remaining > 0 ? "Need {$remaining}g more today." : "You've reached today's protein goal.";
    }

    /**
     * The personal ring on $date: target, eaten, left and percent, or the fields
     * the app must still collect. Used by the home card and after logging food.
     */
    public static function ring(string $userId, string $date): array
    {
        $r = self::userRing($userId, $date, UserProfiles::tryGet($userId));
        return [
            'dailyProtein' => $r['dailyProtein'] ?? null,
            'consumedProtein' => $r['consumedProtein'],
            'remainingProtein' => $r['remainingProtein'] ?? null,
            'percent' => $r['percent'] ?? 0,
        ];
    }

    /** The personal protein ring, or the fields the app must still collect. */
    private static function userRing(string $userId, string $date, array $profile): array
    {
        // The user's own eaten protein from the diary (works even if the profile is incomplete).
        $day = Diary::day($userId, $date);
        $consumed = (int) round($day['eaten']['protein'] ?? 0);
        $account = Db::row('SELECT name FROM user WHERE id = ?', [$userId]);
        $name = trim((string) ($account['name'] ?? '')) ?: null;

        if (isset($profile['missingFields'])) {
            // The app shows "Know Your Daily Protein — Calculate Now".
            return [
                'name' => $name,
                'consumedProtein' => $consumed,
                'remainingMessage' => self::remainingMessage(null),
                'profileIncomplete' => ['missingFields' => $profile['missingFields']],
            ];
        }

        $body = $profile['body'];
        $calc = ProteinCalculator::forPerson($body['age'], $body['lifeStage'], $body['gender'], $body['weightKg'], $body['heightCm']);
        // A custom number on the user's own family card wins, so the ring and the card agree.
        $override = Family::selfOverride($userId);
        $target = $override ?? $calc['dailyProtein'];

        return [
            'name' => $name,
            'category' => $calc['category'],
            'dailyProtein' => $target,
            // DRI = the calculator's number; MANUAL = the user's own goal. The diary's
            // goal-based target is a different number (targets.protein, proteinBasis GOAL).
            'proteinBasis' => $override !== null ? 'MANUAL' : 'DRI',
            'computedProtein' => $calc['dailyProtein'],
            'consumedProtein' => $consumed,
            'remainingProtein' => max(0, $target - $consumed),
            'remainingMessage' => self::remainingMessage(max(0, $target - $consumed)),
            'percent' => $target > 0 ? (int) round($consumed * 100 / $target) : 0,
            'proteinPerKg' => $calc['proteinPerKg'],
            'bmi' => $calc['bmi'],
            'bmiCategory' => $calc['bmiCategory'],
            'bmiCategoryCode' => $calc['bmiCategoryCode'],
            'bmiIsAdultScale' => $calc['bmiIsAdultScale'],
            'bmiAdvisory' => $calc['bmiAdvisory'],
        ];
    }

    /** A compact view of the Family Protein Planner for the home card. */
    private static function familyBlock(array $family): array
    {
        return [
            'memberCount' => $family['memberCount'],
            'proteinGoal' => $family['proteinGoal'],
            'familyProtein' => $family['familyProtein'],
            'familyConsumed' => $family['familyConsumed'],
            'percent' => $family['percent'],
            'goalIsManual' => $family['goalIsManual'],
            'members' => array_map(function ($m) {
                return [
                    'id' => $m['id'],
                    'name' => $m['name'],
                    'relation' => $m['relation'],
                    'isSelf' => $m['isSelf'],
                    'age' => $m['age'],
                    'category' => $m['category'],
                    'dailyProtein' => $m['dailyProtein'],
                    'consumedProtein' => $m['consumedProtein'],
                    'remainingProtein' => $m['remainingProtein'],
                    'percent' => $m['percent'],
                ];
            }, $family['members']),
        ];
    }
}
