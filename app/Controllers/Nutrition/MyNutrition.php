<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\MeDto;
use App\Libraries\Nutrition\MyNutrition as Service;

/**
 * The unified API for the signed-in user's nutrition (Bearer token from
 * nutrition/auth/firebase, plus the shared api-access-key):
 *
 *   GET  nutrition/me?date=YYYY-MM-DD   profile, targets, home ring, family, planner, settings
 *   POST nutrition/me  { action, data }  one write; replies { action, item, me }
 *
 * UPLOAD_FAMILY_PHOTO is multipart/form-data: fields action and id, file photo.
 * The older me/profile, me/targets, me/health-summary and me/family* routes stay
 * until the apps have moved over.
 */
class MyNutrition extends NutritionController
{
    /** GET nutrition/me */
    public function index()
    {
        return $this->handle(function () {
            $userId = $this->user()['sub'];
            return Service::overview($userId, Dto::dayQuery($this->query()));
        });
    }

    /** POST nutrition/me */
    public function command()
    {
        $message = self::RECORD_CREATED_UPDATED_SUCCESS;
        return $this->handle(function () use (&$message) {
            $userId = $this->user()['sub'];
            $multipart = stripos($this->request->getHeaderLine('Content-Type'), 'multipart/form-data') !== false;
            $command = MeDto::command($multipart ? ($this->request->getPost() ?? []) : $this->body(), $multipart);
            // Removing something says so, as the older DELETE routes did.
            if (in_array($command['action'], Service::REMOVING_ACTIONS, true)) {
                $message = self::RECORD_DELETED_SUCCESS;
            }
            return Service::run($userId, $command, $multipart ? $this->request->getFile('photo') : null);
        }, function () use (&$message) {
            return $message;
        });
    }
}
