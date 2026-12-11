<?php

namespace App\Libraries\Nutrition;

/**
 * Request bodies of the unified POST /nutrition/me. Each action's `data` is
 * checked for unknown fields, heightFt is turned into heightCm, and the
 * existing Dto readers (userProfile, familyMember) apply every other rule, so
 * the unified API and the older routes can never disagree.
 *
 * Error `field` names are the keys inside `data` (e.g. "weightKg").
 */
class MeDto
{
    public const ACTIONS = [
        'UPDATE_PROFILE',
        'UPDATE_NUTRITION_SETTINGS',
        'ADD_FAMILY_MEMBER',
        'UPDATE_FAMILY_MEMBER',
        'DELETE_FAMILY_MEMBER',
        'UPDATE_PROTEIN_GOAL',
        'CLEAR_PROTEIN_GOAL',
        'UPLOAD_FAMILY_PHOTO',
        'DELETE_FAMILY_PHOTO',
    ];

    public const SCOPES = ['FAMILY', 'SELF'];

    /** Same limits as PUT me/family/goal (FAMILY) and proteinGoalOverride (SELF). */
    public const GOAL_MAX = ['FAMILY' => 2000, 'SELF' => 500];

    public const CM_PER_FT = 30.48;
    /** 1 to 8.5 ft = 30.5 to 259 cm, inside the 30 to 260 cm the calculators accept. */
    private const HEIGHT_FT = ['min' => 1, 'max' => 8.5];

    private const PROFILE_FIELDS = ['category', 'age', 'dateOfBirth', 'gender', 'weightKg', 'heightFt', 'activityLevel', 'fitnessGoal', 'foodPreference'];
    private const SETTINGS_FIELDS = ['activityLevel', 'fitnessGoal', 'foodPreference'];
    private const MEMBER_FIELDS = [
        'name', 'relation', 'category', 'age', 'dateOfBirth', 'gender', 'weightKg', 'heightFt',
        'activityLevel', 'fitnessGoal', 'foodPreference', 'proteinGoalOverride',
    ];

    public static function cmToFt(?float $cm): ?float
    {
        return $cm === null ? null : round($cm / self::CM_PER_FT, 2);
    }

    /**
     * { action, data } from a JSON body, or the fields of a multipart upload
     * (action, id, file "photo") for UPLOAD_FAMILY_PHOTO.
     */
    public static function command(array $body, bool $multipart): array
    {
        $in = new Input($body);
        $action = $in->oneOf('action', self::ACTIONS, ['required' => true]);
        if ($multipart) {
            $in->rejectUnknown(['action', 'id']);
            if ($action !== null && $action !== 'UPLOAD_FAMILY_PHOTO') {
                $in->fail('action', 'must be sent as JSON (multipart is only for UPLOAD_FAMILY_PHOTO)', 'INVALID_FORMAT');
            }
            $in->done();
            return ['action' => $action, 'data' => ['id' => $body['id'] ?? null]];
        }
        $in->rejectUnknown(['action', 'data']);
        $data = $body['data'] ?? [];
        if (!is_array($data) || ($data !== [] && array_keys($data) === range(0, count($data) - 1))) {
            $in->fail('data', 'must be an object', 'INVALID_TYPE');
        }
        $in->done();
        return ['action' => $action, 'data' => $data];
    }

    /** UPDATE_PROFILE: the body profile; null clears a field. */
    public static function profile(array $data): array
    {
        return self::nonEmpty(self::withFeet($data, self::PROFILE_FIELDS, false, function (array $body) {
            return Dto::userProfile($body);
        }));
    }

    /** UPDATE_NUTRITION_SETTINGS: activity level, fitness goal, food preference. */
    public static function settings(array $data): array
    {
        $in = new Input($data);
        $in->rejectUnknown(self::SETTINGS_FIELDS);
        $in->done();
        return self::nonEmpty(Dto::userProfile($data));
    }

    /** ADD_FAMILY_MEMBER (every required field) or UPDATE_FAMILY_MEMBER (id + the fields sent). */
    public static function member(array $data, bool $partial): array
    {
        $fields = $partial ? array_merge(['id'], self::MEMBER_FIELDS) : self::MEMBER_FIELDS;
        $id = null;
        $dto = self::withFeet($data, $fields, !$partial, function (array $body) use ($partial, &$id) {
            if ($partial) {
                $in = new Input($body);
                $id = $in->int('id', ['required' => true, 'positive' => true]);
                $in->done();
                unset($body['id']);
            }
            return Dto::familyMember($body, $partial);
        });
        return $partial ? ['id' => $id, 'fields' => $dto] : $dto;
    }

    /** DELETE_FAMILY_MEMBER, DELETE_FAMILY_PHOTO, UPLOAD_FAMILY_PHOTO: { id }. */
    public static function memberId(array $data, bool $fromForm = false): int
    {
        $in = new Input($data);
        $in->rejectUnknown(['id']);
        $id = $in->int('id', ['required' => true, 'positive' => true, 'query' => $fromForm]);
        $in->done();
        return $id;
    }

    /** UPDATE_PROTEIN_GOAL { scope, dailyProteinGoal } or CLEAR_PROTEIN_GOAL { scope }. */
    public static function goal(array $data, bool $clear): array
    {
        $in = new Input($data);
        $in->rejectUnknown($clear ? ['scope'] : ['scope', 'dailyProteinGoal']);
        $scope = $in->oneOf('scope', self::SCOPES, ['required' => true]);
        $goal = null;
        if (!$clear) {
            $goal = $in->number('dailyProteinGoal', ['required' => true, 'min' => 0, 'max' => self::GOAL_MAX[$scope ?? 'SELF']]);
        }
        $in->done();
        return ['scope' => $scope, 'dailyProteinGoal' => $goal];
    }

    /** POST /nutrition/protein: whose protein is calculated. */
    public const PERSON_TYPES = ['SELF', 'FAMILY_MEMBER'];
    /** The person fields the team brief asks for; category defaults to ADULT. */
    private const PERSON_FIELDS = ['category', 'age', 'gender', 'weightKg', 'heightFt','fitnessGoal'];
    private const PERSON_REQUIRED = ['age', 'gender', 'weightKg', 'heightFt'];

    /**
     * POST /nutrition/protein { type, relation?, id?, name?, category?, age, heightFt, weightKg, gender, date? }.
     * For SELF, name and relation may be sent (even empty) and are ignored.
     *
     * Returns type, date, relation, id and the fields for the right existing
     * reader: `profile` (SELF: Dto::userProfile) or `member` (FAMILY_MEMBER:
     * Dto::familyMember, partial when an id is sent). So this API applies
     * exactly the rules of the older ones.
     */
    public static function person(array $body): array
    {
        $in = new Input($body);
        $type = $in->oneOf('type', self::PERSON_TYPES, ['required' => true]);
        $family = $type === 'FAMILY_MEMBER';
        // The app sends one form for everyone, so SELF may carry name and relation
        // too (filled in or empty): they are accepted and ignored, never saved.
        $in->rejectUnknown(array_merge(['type', 'date', 'relation', 'name'], self::PERSON_FIELDS, $family || $type === null ? ['id'] : []));
        $relation = null;
        if ($family) {
            // SELF is the user's own card: send type SELF for it.
            $relation = $in->oneOf('relation', array_values(array_diff(Dto::RELATIONS, ['SELF'])), ['required' => true]);
        }
        $id = $family ? $in->int('id', ['positive' => true]) : null;
        // An existing member (id) is updated with the fields sent; anyone else needs every field.
        if ($id === null) {
            foreach (self::PERSON_REQUIRED as $field) {
                if (!$in->sent($field)) $in->fail($field, 'is required', 'REQUIRED');
            }
        }
        $date = $in->sent('date') ? Dto::dayQuery(['date' => $body['date']]) : null;
        $in->done();

        $data = array_intersect_key($body, array_flip(self::PERSON_FIELDS));
        if ($id === null && !array_key_exists('category', $data)) $data['category'] = 'ADULT';
        $out = ['type' => $type, 'date' => $date, 'relation' => $relation, 'id' => $id];

        if (!$family) {
            return $out + ['profile' => self::profile($data)];
        }
        if ($id !== null) {
            if ($in->sent('name')) $data['name'] = $body['name'];
            if ($in->sent('relation')) $data['relation'] = $relation;
            return $out + ['member' => self::member($data + ['id' => $id], true)['fields']];
        }
        // The brief has no name field: the card shows the relation ("Wife", "Father") unless one is sent.
        $name = $in->sent('name') ? $body['name'] : Family::badge($relation, is_string($body['gender'] ?? null) ? $body['gender'] : null);
        return $out + ['member' => self::member($data + ['name' => $name, 'relation' => $relation], false)];
    }

    private static function nonEmpty(array $fields): array
    {
        if (!$fields) throw ApiError::badRequest('No fields to update', null, 'NO_FIELDS');
        return $fields;
    }

    /**
     * Checks for unknown fields and heightFt, converts heightFt to the heightCm the
     * existing rules expect, then runs $parse. Problems from both are reported
     * together, with heightCm problems shown under heightFt.
     */
    private static function withFeet(array $data, array $allowed, bool $heightRequired, callable $parse)
    {
        $in = new Input($data);
        $in->rejectUnknown($allowed);
        $body = $data;
        unset($body['heightFt']);
        if ($in->sent('heightFt') || $heightRequired) {
            $ft = $in->number('heightFt', ['required' => $heightRequired] + self::HEIGHT_FT);
            if ($ft !== null) $body['heightCm'] = round($ft * self::CM_PER_FT, 1);
            elseif ($in->sent('heightFt') && !$in->has('heightFt')) $body['heightCm'] = null; // explicit null clears
        }
        $problems = $in->errors();
        try {
            $result = $parse($body);
        } catch (ApiError $e) {
            // e.g. "No fields to update" because every field sent was misspelled: name those fields instead.
            if ($e->errorCode !== 'VALIDATION_FAILED') {
                if ($problems) throw ApiError::validation($problems);
                throw $e;
            }
            $heightReported = in_array('heightFt', array_column($problems, 'field'), true);
            $problems = array_merge($problems, self::fromError($e, $heightReported));
            $result = null;
        }
        if ($problems) throw ApiError::validation($problems);
        return $result;
    }

    /** An ApiError's problems again, heightCm renamed heightFt (the app sends feet), minus those already reported. */
    private static function fromError(ApiError $e, bool $heightReported): array
    {
        $out = [];
        foreach ($e->errors ?? [] as $i => $p) {
            if ($p['field'] === 'heightCm') {
                if ($heightReported) continue;
                $p = ['field' => 'heightFt', 'code' => $p['code'], 'message' => Messages::forField('heightFt', $p['code'], self::HEIGHT_FT) ?? $p['message']];
            }
            $out[] = $p + ['legacy' => $e->details[$i] ?? ($p['field'] . ' ' . $p['message'])];
        }
        return $out;
    }
}
