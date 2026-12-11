<?php

namespace App\Controllers\Subscriptions;

use App\Controllers\Nutrition\NutritionController;
use App\Libraries\Nutrition\Auth;
use App\Libraries\Subscriptions\Schedule;
use App\Libraries\Subscriptions\Scheduler;
use App\Libraries\Subscriptions\SubscriptionAdmin as Service;
use App\Libraries\Subscriptions\SubscriptionDto as Dto;

/**
 * Staff subscription API (admins and CMS staff: PRODUCT_UPDATE).
 * Needs the api-access-key header and a staff Bearer token (POST /nutrition/auth/login).
 */
class Admin extends NutritionController
{
    private function staff(): void
    {
        $this->requireAll(Auth::PRODUCT_UPDATE);
    }

    /** GET subscriptions/admin/time-slots */
    public function timeSlots()
    {
        return $this->handle(function () {
            $this->staff();
            return Service::timeSlots();
        });
    }

    /** POST subscriptions/admin/time-slots { label, startTime, endTime, isActive?, sortOrder? } */
    public function createTimeSlot()
    {
        return $this->handle(function () {
            $this->staff();
            return Service::createTimeSlot(Dto::timeSlot($this->body(), false));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** PATCH subscriptions/admin/time-slots/:id */
    public function updateTimeSlot($id)
    {
        return $this->handle(function () use ($id) {
            $this->staff();
            if (!Dto::isUuid($id)) throw \App\Libraries\Nutrition\ApiError::notFound('Time slot not found');
            return Service::updateTimeSlot(strtolower($id), Dto::timeSlot($this->body(), true));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** GET subscriptions/admin/holidays?from= */
    public function holidays()
    {
        return $this->handle(function () {
            $this->staff();
            return Service::holidays(Dto::holidayQuery($this->query(), Schedule::today()));
        });
    }

    /** POST subscriptions/admin/holidays { date, storeId?, reason? } */
    public function addHoliday()
    {
        return $this->handle(function () {
            $this->staff();
            return Service::addHoliday(Dto::holiday($this->body()));
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    /** DELETE subscriptions/admin/holidays/:id */
    public function removeHoliday($id)
    {
        return $this->handle(function () use ($id) {
            $this->staff();
            if (!Dto::isUuid($id)) throw \App\Libraries\Nutrition\ApiError::notFound('Holiday not found');
            return Service::removeHoliday(strtolower($id));
        }, self::RECORD_DELETED_SUCCESS);
    }

    /** GET subscriptions/admin/deliveries?date=&storeId=&status=&page=&limit= */
    public function deliveries()
    {
        return $this->handle(function () {
            $this->staff();
            return Service::deliveries(Dto::adminDeliveries($this->query(), Schedule::today()));
        });
    }

    /** POST subscriptions/admin/scheduler/run — runs the scheduler now (same as the cron command). */
    public function runScheduler()
    {
        return $this->handle(function () {
            $this->staff();
            return Scheduler::run();
        });
    }
}
