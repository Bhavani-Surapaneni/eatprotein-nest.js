<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Dates;

/**
 * POST /nutrition/protein: one API that calculates and saves the daily protein
 * of the user (type SELF) or of a family member (type FAMILY_MEMBER + relation).
 *
 * The api-access-key header and the customer's userId are enough (a Bearer
 * token also works; see the controller). The person is saved (SELF: the
 * profile; a member: the family table) and the reply lists everyone with the
 * day's protein intake from the food log, so it is current on every call.
 *
 * Nothing is calculated here: the numbers come from ProteinCalculator through
 * the same services the other routes use (UserProfiles, Family), so every
 * screen shows the same figures. `result` is always an array of people.
 */
class ProteinPlan
{
    public const LOGIN_TO_SAVE = 'Login to save your profile';

    /** Saves the person (which calculates them) and returns the people list. */
    public static function save(string $userId, array $dto): array
    {
        if ($dto['type'] === 'SELF') {
            $changedId = UserProfiles::save($userId, $dto['profile'])['selfMemberId'];
        } elseif ($dto['id'] !== null) {
            $changedId = Family::update($userId, $dto['id'], $dto['member'])['id'];
        } else {
            $changedId = Family::create($userId, $dto['member'])['id'];
        }
        return self::people($userId, $dto['date'], $changedId);
    }

    /**
     * POST without a customer (guest): the person's daily protein worked out and
     * returned, nothing saved. Same shape as a saved person, with id 0 and saved false.
     */
    public static function guest(array $dto): array
    {
        $fields = $dto['type'] === 'SELF' ? ($dto['profile'] ?? []) : ($dto['member'] ?? []);
        $relation = $dto['type'] === 'SELF' ? 'SELF' : ($dto['relation'] ?? $fields['relation'] ?? 'OTHER');
        return [self::row(Family::preview($fields, $relation), $dto['date'] ?: Dates::todayIst(), false)];
    }

    /** GET /nutrition/protein?date=: everyone's daily protein and intake on the date. */
    public static function people(string $userId, ?string $date = null, ?int $changedId = null): array
    {
        $date = $date ?: Dates::todayIst();
        return array_map(function (array $m) use ($date, $changedId) {
            return self::row($m, $date, $m['id'] === $changedId);
        }, Family::summary($userId, $date)['members']);
    }

    /** One person: the calculation per day and the intake on `date`. */
    private static function row(array $m, string $date, bool $saved): array
    {
        return [
            'id' => $m['id'],
            'type' => $m['isSelf'] ? 'SELF' : 'FAMILY_MEMBER',
            'relation' => $m['relation'],
            'name' => $m['name'],
            'badge' => $m['badge'],
            'imagePath' => $m['imagePath'] ?? null,
            'category' => $m['category'],
            'age' => $m['age'],
            'gender' => $m['gender'],
            'heightFt' => MeDto::cmToFt($m['heightCm']),
            'weightKg' => $m['weightKg'],
            // Per-day calculation: the DRI number, or the user's own goal (proteinBasis MANUAL).
            'dailyProtein' => $m['dailyProtein'],
            'proteinPerKg' => $m['proteinPerKg'] ?? null,
            'proteinBasis' => $m['proteinBasis'],
            'bmi' => $m['bmi'] ?? null,
            'bmiCategory' => $m['bmiCategory'] ?? null,
            'bmiAdvisory' => $m['bmiAdvisory'] ?? null,
            'fitnessGoal' => $m['fitnessGoal'] ?? null,
            'goalLabel'   => $m['goalLabel'] ?? null,
            // Intake on `date` from the food log, recalculated on every call.
            'date' => $date,
            'proteinIntake' => $m['consumedProtein'],
            'remainingProtein' => $m['remainingProtein'],
            'percent' => $m['percent'],
            'saved' => $saved,
        ];
    }
}
