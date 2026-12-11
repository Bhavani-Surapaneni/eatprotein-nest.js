<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Dates;

/**
 * The unified /nutrition/me API: everything the signed-in user's nutrition
 * screens need in one read, and every write through one action-based call.
 *
 * Nothing is calculated here. Each part comes from the service the older
 * routes use (UserProfiles, Health, Family, FamilyPacks), so the old and new
 * routes always return the same numbers. Each action runs that service's own
 * validation, ownership checks and transaction; actions are never combined.
 */
class MyNutrition
{
    /**
     * GET /nutrition/me?date= — profile, targets, home ring, family, planner and
     * settings on `date` (default today, IST). Consumed protein comes from the
     * food log, so it is current on every call.
     */
    public static function overview(string $userId, ?string $date = null): array
    {
        $date = $date ?: Dates::todayIst();
        $family = Family::summary($userId, $date);
        $health = Health::summary($userId, $date, $family);
        $profile = UserProfiles::tryGet($userId);
        $saved = UserProfiles::forApi(['profile' => UserProfiles::find($userId)])['profile'];

        return [
            'date' => $date,
            // NEEDS_PROFILE: show "Know your daily protein"; READY: show the ring.
            'state' => $health['state'],
            'onboarding' => $health['onboarding'],
            'profile' => self::withFeet($saved),
            // Calorie and macro targets (goal-based; targets.protein has proteinBasis GOAL).
            // Null, with the reason, until the profile is complete, and always under 18.
            'targets' => $profile['targets'] ?? null,
            'targetsUnavailable' => self::targetsUnavailable($profile),
            // The home ring: the calculator's DRI number, or the user's own goal (proteinBasis).
            'healthSummary' => $health['user'],
            'family' => self::familyBlock($family),
            'planner' => self::plannerBlock($family),
            'settings' => [
                'activityLevel' => $saved['activityLevel'],
                'fitnessGoal' => $saved['fitnessGoal'],
                'foodPreference' => $saved['foodPreference'],
                // Defaults used for targets until the user sets them.
                'assumed' => $profile['assumed'] ?? [],
                // Manual goals: null = automatic.
                'familyProteinGoal' => $family['goalIsManual'] ? $family['proteinGoal'] : null,
                'selfProteinGoal' => Family::selfOverride($userId),
                'units' => ['height' => 'ft', 'weight' => 'kg', 'protein' => 'g'],
            ],
        ];
    }

    /** The actions the Family endpoint (POST nutrition/me/family) accepts. */
    public const FAMILY_ACTIONS = [
        'ADD_FAMILY_MEMBER', 'UPDATE_FAMILY_MEMBER', 'DELETE_FAMILY_MEMBER',
        'UPDATE_PROTEIN_GOAL', 'CLEAR_PROTEIN_GOAL', 'UPLOAD_FAMILY_PHOTO', 'DELETE_FAMILY_PHOTO',
    ];

    /** Actions whose reply says "Record Deleted Successfully", as the older DELETE routes did. */
    public const REMOVING_ACTIONS = ['DELETE_FAMILY_MEMBER', 'DELETE_FAMILY_PHOTO', 'CLEAR_PROTEIN_GOAL'];

    /**
     * GET /nutrition/me/family?date= — the Family section (Health icon) in one
     * call: every key the route returned before (date, members, memberCount,
     * familyProtein, familyConsumed, proteinGoal, goalIsManual, percent), plus the
     * planner's proteinGoalBasis and recommendedPacks, heightFt on each member,
     * and both manual goals.
     */
    public static function family(string $userId, ?string $date = null): array
    {
        $date = $date ?: Dates::todayIst();
        $family = Family::summary($userId, $date);
        return ['date' => $date] + self::familyBlock($family) + self::plannerBlock($family) + [
            // Manual goals: null = automatic.
            'familyProteinGoal' => $family['goalIsManual'] ? $family['proteinGoal'] : null,
            'selfProteinGoal' => Family::selfOverride($userId),
        ];
    }

    /**
     * POST /nutrition/me/family { action, data } — one family write; replies with
     * the action, what changed (`item`) and the refreshed Family section (`family`).
     * @param \CodeIgniter\HTTP\Files\UploadedFile|null $photo
     */
    public static function runFamily(string $userId, array $command, $photo = null): array
    {
        if (!in_array($command['action'], self::FAMILY_ACTIONS, true)) {
            throw ApiError::field('action', 'INVALID_OPTION', 'must be one of the following values: ' . implode(', ', self::FAMILY_ACTIONS));
        }
        $item = self::apply($userId, $command, $photo);
        return ['action' => $command['action'], 'item' => $item, 'family' => self::family($userId)];
    }

    /**
     * POST /nutrition/me — runs one action, then returns what it changed
     * (`item`, the same object the older route returned) and the refreshed
     * overview (`me`), so the app redraws every screen from one reply.
     * @param \CodeIgniter\HTTP\Files\UploadedFile|null $photo
     */
    public static function run(string $userId, array $command, $photo = null): array
    {
        $item = self::apply($userId, $command, $photo);
        return ['action' => $command['action'], 'item' => $item, 'me' => self::overview($userId)];
    }

    /**
     * Runs one action through the service the older route uses, with its own
     * checks and transaction, and returns what changed.
     * @param \CodeIgniter\HTTP\Files\UploadedFile|null $photo
     */
    private static function apply(string $userId, array $command, $photo): array
    {
        $data = $command['data'];
        switch ($command['action']) {
            case 'UPDATE_PROFILE':
            case 'UPDATE_NUTRITION_SETTINGS':
                $fields = $command['action'] === 'UPDATE_PROFILE' ? MeDto::profile($data) : MeDto::settings($data);
                $item = UserProfiles::save($userId, $fields);
                $item['profile'] = self::withFeet($item['profile']);
                break;
            case 'ADD_FAMILY_MEMBER':
                $item = self::withFeet(Family::create($userId, MeDto::member($data, false)));
                break;
            case 'UPDATE_FAMILY_MEMBER':
                $dto = MeDto::member($data, true);
                $item = self::withFeet(Family::update($userId, $dto['id'], $dto['fields']));
                break;
            case 'DELETE_FAMILY_MEMBER':
                $id = MeDto::memberId($data);
                Family::remove($userId, $id);
                $item = ['id' => $id, 'deleted' => true];
                break;
            case 'UPDATE_PROTEIN_GOAL':
            case 'CLEAR_PROTEIN_GOAL':
                $goal = MeDto::goal($data, $command['action'] === 'CLEAR_PROTEIN_GOAL');
                $item = self::setGoal($userId, $goal['scope'], $goal['dailyProteinGoal']);
                break;
            case 'UPLOAD_FAMILY_PHOTO':
                $item = self::withFeet(Family::setPhoto($userId, MeDto::memberId($data, true), $photo));
                break;
            case 'DELETE_FAMILY_PHOTO':
                $item = self::withFeet(Family::removePhoto($userId, MeDto::memberId($data)));
                break;
            default:
                throw ApiError::badRequest('Unsupported action', null, 'UNKNOWN_ACTION');
        }
        return $item;
    }

    /**
     * FAMILY: the family's total daily goal (PUT me/family/goal). SELF: the user's
     * own daily goal, kept on their SELF family card, which also drives the home
     * ring. Null clears it, so the automatic number is used again.
     */
    private static function setGoal(string $userId, string $scope, ?float $goal): array
    {
        if ($scope === 'FAMILY') {
            $summary = Family::setGoal($userId, $goal);
            return ['scope' => 'FAMILY', 'proteinGoal' => $summary['proteinGoal'], 'goalIsManual' => $summary['goalIsManual']];
        }
        $selfId = Family::selfId($userId);
        if ($selfId === null) {
            throw ApiError::unprocessable('Save your profile first: your own goal is kept on your profile card', [
                'code' => 'PROFILE_INCOMPLETE',
                'missingFields' => UserProfiles::tryGet($userId)['missingFields'] ?? [],
            ]);
        }
        $member = Family::update($userId, $selfId, ['proteinGoalOverride' => $goal]);
        return ['scope' => 'SELF', 'proteinGoal' => $member['dailyProtein'], 'goalIsManual' => $member['proteinGoalOverride'] !== null];
    }

    /** The family part of a Family::summary(), heights in feet too. */
    private static function familyBlock(array $family): array
    {
        return [
            'memberCount' => $family['memberCount'],
            'members' => array_map([self::class, 'withFeet'], $family['members']),
            'familyProtein' => $family['familyProtein'],
            'familyConsumed' => $family['familyConsumed'],
            'proteinGoal' => $family['proteinGoal'],
            'goalIsManual' => $family['goalIsManual'],
            'percent' => $family['percent'],
        ];
    }

    /** The planner's subtitle and packs (as GET me/family/planner). */
    private static function plannerBlock(array $family): array
    {
        return [
            'proteinGoalBasis' => $family['goalIsManual'] ? 'Your custom goal' : 'Based on age, weight & life stage',
            'recommendedPacks' => FamilyPacks::forPlanner(),
        ];
    }

    /** targetsUnavailable for the overview: the reason, or the fields the profile still needs. */
    private static function targetsUnavailable(array $profile): ?array
    {
        if (isset($profile['missingFields'])) {
            return ['code' => 'PROFILE_INCOMPLETE', 'message' => 'Complete your profile to get personalised nutrition targets', 'missingFields' => $profile['missingFields']];
        }
        return $profile['targetsUnavailable'] ?? null;
    }

    /** Adds heightFt next to heightCm (the app shows feet; storage stays in cm). */
    private static function withFeet(array $person): array
    {
        $person['heightFt'] = MeDto::cmToFt($person['heightCm'] ?? null);
        return $person;
    }
}
