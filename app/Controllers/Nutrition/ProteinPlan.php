<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\MeDto;
use App\Libraries\Nutrition\ProteinPlan as Plan;

/**
 * One API for a user's protein: themselves or a family member.
 *   POST nutrition/protein  { userId, type: SELF | FAMILY_MEMBER, relation, age, heightFt, weightKg, gender, category }
 *   GET  nutrition/protein?userId=&date=YYYY-MM-DD   everyone saved, with that day's intake
 * Only the api-access-key header is needed: the app sends the customer's userId
 * (user.id), as the other app APIs do. A Bearer token still works and then
 * decides the user (userId can be left out). `result` is always an array of people.
 */
class ProteinPlan extends NutritionController
{
    /** POST: calculate and save one person, then return everyone. */
    public function save()
    {
        return $this->handle(function () {
            $body = $this->body();
            // A guest (no login token, no userId): calculate and return the person, save nothing.
            if (trim($this->request->getHeaderLine('Authorization')) === '' && trim((string) ($body['userId'] ?? '')) === '') {
                unset($body['userId']);
                return Plan::guest(MeDto::person($body));
            }
            $userId = $this->customerId($body['userId'] ?? null);
            unset($body['userId']);
            return Plan::save($userId, MeDto::person($body));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** GET: everyone saved, with the day's protein intake from the food log. */
    public function index()
    {
        return $this->handle(function () {
            $query = $this->query();
            // A guest (no login token, no userId) has no saved people yet: an empty list, not an error.
            $guest = trim($this->request->getHeaderLine('Authorization')) === '' && trim((string) ($query['userId'] ?? '')) === '';
            if ($guest) {
                unset($query['userId']);
                Dto::dayQuery($query);
                return [];
            }
            $userId = $this->customerId($query['userId'] ?? null);
            unset($query['userId']);
            return Plan::people($userId, Dto::dayQuery($query));
        });
    }
}
