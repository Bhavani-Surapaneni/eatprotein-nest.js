<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\Family as FamilyPlanner;
use App\Libraries\Nutrition\MeDto;
use App\Libraries\Nutrition\MyNutrition;

/**
 * The Family Protein Planner. Needs only the api-access-key header and
 * ?userId=<id> in the query string. A Bearer token is optional: when one is
 * sent, its user is used (see NutritionController::customerId()).
 */
class Family extends NutritionController
{
    /** The user for this request, taken from ?userId= (or the token, if one is sent). */
    private function familyUser(): string
    {
        $query = $this->query();
        return $this->customerId($query['userId'] ?? $query['user_id'] ?? null);
    }

    /** Photo routes: only ?userId= counts; any Authorization header is ignored. */
    private function photoUser(): string
    {
        $query = $this->query();
        return $this->existingUserId($query['userId'] ?? $query['user_id'] ?? null);
    }

    /** The query string without userId, so Dto::dayQuery() only sees its own keys. */
    private function cleanQuery(): array
    {
        $query = $this->query();
        unset($query['userId'], $query['user_id']);
        return $query;
    }

    /** GET nutrition/me/family?userId=123&date=2026-12-06 */
    public function index()
    {
        return $this->handle(function () {
            return MyNutrition::family($this->familyUser(), Dto::dayQuery($this->cleanQuery()));
        });
    }

    /** GET nutrition/me/family/planner?userId=123&date= */
    public function planner()
    {
        return $this->handle(function () {
            return FamilyPlanner::planner($this->familyUser(), Dto::dayQuery($this->cleanQuery()));
        });
    }

    /** GET nutrition/me/family/progress?userId=123&period=today|week|month&date= — protein per member over a period. */
    public function progress()
    {
        return $this->handle(function () {
            $q = $this->query();
            $period = strtolower((string) ($q['period'] ?? 'today'));
            if (!in_array($period, ['today', 'week', 'month'], true)) {
                throw ApiError::field('period', 'INVALID', 'must be today, week or month');
            }
            $date = $q['date'] ?? null;
            if ($date !== null && !\App\Libraries\Nutrition\Engine\Dates::isDay((string) $date)) {
                throw ApiError::field('date', 'INVALID', 'must be a real date (YYYY-MM-DD)');
            }
            return FamilyPlanner::periodProgress($this->familyUser(), $period, $date);
        });
    }

    /** GET nutrition/me/family/:id/logs?userId=123&date= — the member's food log for the day. */
    public function memberLogs($id)
    {
        return $this->handle(function () use ($id) {
            return \App\Libraries\Nutrition\Diary::memberDay($this->familyUser(), (int) $id, Dto::dayQuery($this->cleanQuery()));
        });
    }

    /** POST nutrition/me/family/:id/photo?userId=123 — multipart field "photo". */
    public function uploadPhoto($id)
    {
        return $this->handle(function () use ($id) {
            return FamilyPlanner::setPhoto($this->photoUser(), (int) $id, $this->request->getFile('photo'));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** DELETE nutrition/me/family/:id/photo?userId=123 */
    public function removePhoto($id)
    {
        return $this->handle(function () use ($id) {
            return FamilyPlanner::removePhoto($this->photoUser(), (int) $id);
        }, self::RECORD_DELETED_SUCCESS);
    }

    /**
     * POST nutrition/me/family?userId=123 — every Family write in one API:
     *   { action, data }  ADD / UPDATE / DELETE_FAMILY_MEMBER, UPDATE / CLEAR_PROTEIN_GOAL,
     *                     DELETE_FAMILY_PHOTO; replies { action, item, family }
     *   multipart         action UPLOAD_FAMILY_PHOTO, id, file photo
     *   no action         a member body (heightCm): adds the member
     */
    public function add()
    {
        $message = self::RECORD_CREATED_UPDATED_SUCCESS;
        return $this->handle(function () use (&$message) {
            $userId = $this->familyUser();
            $multipart = stripos($this->request->getHeaderLine('Content-Type'), 'multipart/form-data') !== false;
            $body = $multipart ? ($this->request->getPost() ?? []) : $this->body();
            if (!$multipart && !array_key_exists('action', $body)) {
                return FamilyPlanner::create($userId, Dto::familyMember($body, false));
            }
            $command = MeDto::command($body, $multipart);
            if (in_array($command['action'], MyNutrition::REMOVING_ACTIONS, true)) $message = self::RECORD_DELETED_SUCCESS;
            return MyNutrition::runFamily($userId, $command, $multipart ? $this->request->getFile('photo') : null);
        }, function () use (&$message) {
            return $message;
        });
    }

    /** PATCH nutrition/me/family/:id?userId=123 — update the fields sent. */
    public function edit($id)
    {
        return $this->handle(function () use ($id) {
            return FamilyPlanner::update($this->familyUser(), (int) $id, Dto::familyMember($this->body(), true));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** DELETE nutrition/me/family/:id?userId=123 */
    public function remove($id)
    {
        return $this->handle(function () use ($id) {
            $userId = $this->familyUser();
            FamilyPlanner::remove($userId, (int) $id);
            return FamilyPlanner::summary($userId);
        }, self::RECORD_DELETED_SUCCESS);
    }

    /** PUT nutrition/me/family/goal?userId=123 { proteinGoal } — null clears the manual goal. */
    public function goal()
    {
        return $this->handle(function () {
            $userId = $this->familyUser();
            $dto = Dto::familyGoal($this->body());
            return FamilyPlanner::setGoal($userId, $dto['proteinGoal']);
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }
}