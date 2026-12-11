<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Diary;
use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\Health;
use App\Libraries\Nutrition\UserProfiles;

/** Personal nutrition for the signed-in user (Bearer token from nutrition/auth/*). */
class Me extends NutritionController
{
    /** GET nutrition/me/profile — body profile and the targets worked out from it. */
    public function profile()
    {
        return $this->handle(function () {
            $user = $this->user();
            $profile = UserProfiles::tryGet($user['sub']);
            return UserProfiles::forApi(['profile' => UserProfiles::find($user['sub'])]
                + (isset($profile['missingFields']) ? ['profileIncomplete' => $profile] : $profile));
        });
    }

    /** PUT nutrition/me/profile { category, age (or dateOfBirth), gender, weightKg, heightCm, activityLevel, fitnessGoal, foodPreference } */
    public function saveProfile()
    {
        return $this->handle(function () {
            $user = $this->user();
            return UserProfiles::save($user['sub'], Dto::userProfile($this->body()));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** GET nutrition/me/targets — daily calorie & macro targets. */
    public function targets()
    {
        return $this->handle(function () {
            $profile = UserProfiles::get($this->user()['sub']);
            return [
                // Null under 18, with the reason in targetsUnavailable.
                'targets' => $profile['targets'],
                'targetsUnavailable' => $profile['targetsUnavailable'],
                'goal' => $profile['body']['goal'],
                'activityLevel' => $profile['body']['activityLevel'],
                'diet' => $profile['diet'],
                'assumed' => $profile['assumed'],
            ];
        });
    }

    /** GET nutrition/me/health-summary?date= — home Health section: personal protein ring + family total. */
    public function healthSummary()
    {
        return $this->handle(function () {
            return Health::summary($this->user()['sub'], Dto::dayQuery($this->query()));
        });
    }

    /** GET nutrition/me/day?date= — the "Today" screen: meals, totals, remaining, coverage and insights. */
    public function day()
    {
        return $this->handle(function () {
            $query = $this->query();
            unset($query['userId'], $query['user_id']);
            return Diary::day($this->queryCustomerId(), Dto::dayQuery($query));
        });
    }

    /** GET nutrition/me/trends?days=7|14|30|90&endDate= */
    public function trends()
    {
        return $this->handle(function () {
            return Diary::trends($this->user()['sub'], Dto::trends($this->query()));
        });
    }

    /** GET nutrition/me/recommendations?date=&meal=&storeId=&limit= — what to eat next, with portions and reasons. */
    public function recommendations()
    {
        return $this->handle(function () {
            return Diary::recommendations($this->user()['sub'], Dto::recommendations($this->query()));
        });
    }

    /** POST nutrition/me/logs */
    public function log()
    {
        return $this->handle(function () {
            [$userId, $body] = $this->customerAndBody();
            return Diary::log($userId, Dto::createFoodLog($body));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    private function logId($id): string
    {
        $id = (string) $id;
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $id)) {
            throw ApiError::badRequest('Validation failed (uuid is expected)');
        }
        return strtolower($id);
    }

    /** POST nutrition/me/logs/meal { userId, memberId, meal, date?, items: [ {productId|scanItem|name+protein, grams} ] } */
    public function logMeal()
    {
        return $this->handle(function () {
            [$userId, $body] = $this->customerAndBody();
            return Diary::logMeal($userId, (array) $body);
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** PATCH nutrition/me/logs/:id { meal?, grams?, quantity? } */
    public function updateLog($id)
    {
        return $this->handle(function () use ($id) {
            [$userId, $body] = $this->customerAndBody();
            return Diary::update($userId, $this->logId($id), Dto::updateFoodLog($body));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** DELETE nutrition/me/logs/:id */
    public function removeLog($id)
    {
        return $this->handle(function () use ($id) {
            Diary::remove($this->queryCustomerId(), $this->logId($id));
            return null;
        }, self::RECORD_DELETED_SUCCESS);
    }
}
