<?php

namespace App\Controllers\Subscriptions;

use App\Controllers\Nutrition\NutritionController;
use App\Libraries\Subscriptions\Plans;
use App\Libraries\Subscriptions\Schedule;
use App\Libraries\Subscriptions\SubscriptionDto as Dto;
use App\Libraries\Subscriptions\Subscriptions as Service;

/**
 * Customer subscription API. Only the api-access-key header is needed: the app
 * sends the customer's userId (user.id), in the query on GET and in the JSON
 * body on POST / PUT / PATCH (the query works there too), as the other app APIs
 * do. A Bearer token (POST /nutrition/auth/firebase) still works and then decides
 * the user. A user only ever sees and changes their own subscriptions. Replies use
 * the API's usual envelope { status, statusCode, responseCode, result, message, errorCode, errors }.
 */
class Subscriptions extends NutritionController
{
    /** The customer: the token's user, else userId from the body or the query. */
    private function userId(): int
    {
        $body = parent::body();
        return (int) $this->customerId($body['userId'] ?? $this->request->getGet('userId'));
    }

    /** The body without userId, so the field checks don't reject it. */
    protected function body(): array
    {
        $body = parent::body();
        unset($body['userId']);
        return $body;
    }

    /** The query without userId, so the field checks don't reject it. */
    protected function query(): array
    {
        $query = parent::query();
        unset($query['userId']);
        return $query;
    }

    /**
     * GET subscriptions/time-slots — everything the subscribe screen offers, in
     * one call: the delivery times, the weekdays for the day picker, the plan
     * sizes and schedule types, and the change cutoff. Nothing private, so no
     * userId is needed.
     */
    public function timeSlots()
    {
        return $this->handle(function () {
            $config = config('Subscription');
            return [
                // ?storeId= gives only the slots that store offers (inside its timings, switched on)
                'timeSlots' => Service::timeSlots($this->request->getGet('storeId') !== null ? (int) $this->request->getGet('storeId') : null),
                'weekdays' => Schedule::weekdayOptions(),
                'plans' => array_map(function ($n) { return ['deliveries' => $n, 'label' => "$n deliveries"]; }, $config->planSizes()),
                'scheduleTypes' => [
                    ['value' => 'EVERY_DAY', 'label' => 'Every day'],
                    ['value' => 'ALTERNATE_DAYS', 'label' => 'Alternate days'],
                    ['value' => 'SELECTED_DAYS', 'label' => 'Selected days'],
                ],
                'changeCutoff' => $config->cutoffTime,
                'paymentMethod' => 'ONLINE',
            ];
        });
    }

    /** GET subscriptions/tomorrow — the next delivery day across all subscriptions. */
    public function tomorrow()
    {
        return $this->handle(function () {
            return Service::tomorrow($this->userId());
        });
    }

    /** POST subscriptions/:id/payment/confirm — verify the payment; the plan then waits for the store (PENDING_ACCEPTANCE). */
    public function confirmPayment($id)
    {
        return $this->handle(function () use ($id) {
            $userId = $this->userId();
            $sid = Dto::id($id);
            Plans::confirm($userId, $sid, Dto::confirmPayment($this->body()));
            return Service::details($userId, $sid);
        }, 'Payment received. Your subscription starts once the store accepts it');
    }

    /** POST subscriptions/preview — price and schedule of a subscription, nothing saved. */
    public function preview()
    {
        return $this->handle(function () {
            return Service::preview($this->userId(), Dto::create($this->body()));
        });
    }

    /** POST subscriptions */
    public function create()
    {
        return $this->handle(function () {
            return Service::create($this->userId(), Dto::create($this->body()));
        }, 'Subscription created. Complete the payment to start it');
    }

    /** GET subscriptions/my?status=&page=&limit= */
    public function mine()
    {
        return $this->handle(function () {
            return Service::mine($this->userId(), Dto::listQuery($this->query()));
        });
    }

    /** GET subscriptions/:id */
    public function show($id)
    {
        return $this->handle(function () use ($id) {
            return Service::details($this->userId(), Dto::id($id));
        });
    }

    /** PUT subscriptions/:id */
    public function update($id)
    {
        return $this->handle(function () use ($id) {
            $userId = $this->userId();
            return Service::update($userId, Dto::id($id), Dto::update($this->body()));
        }, 'Subscription updated successfully');
    }

    /** PATCH subscriptions/:id/pause */
    public function pause($id)
    {
        return $this->handle(function () use ($id) {
            $userId = $this->userId();
            return Service::pause($userId, Dto::id($id), Dto::pause($this->body()));
        }, 'Subscription paused');
    }

    /** PATCH subscriptions/:id/resume */
    public function resume($id)
    {
        return $this->handle(function () use ($id) {
            return Service::resume($this->userId(), Dto::id($id));
        }, 'Subscription resumed');
    }

    /** POST subscriptions/:id/skip */
    public function skip($id)
    {
        return $this->handle(function () use ($id) {
            $userId = $this->userId();
            return Service::skip($userId, Dto::id($id), Dto::skip($this->body()));
        }, 'Delivery skipped');
    }

    /** POST subscriptions/:id/unskip */
    public function unskip($id)
    {
        return $this->handle(function () use ($id) {
            $userId = $this->userId();
            return Service::unskip($userId, Dto::id($id), Dto::skip($this->body(), false));
        }, 'Delivery scheduled again');
    }

    /** PATCH subscriptions/:id/cancel */
    public function cancel($id)
    {
        return $this->handle(function () use ($id) {
            $userId = $this->userId();
            return Service::cancel($userId, Dto::id($id), Dto::cancel($this->body()));
        }, 'Subscription cancelled');
    }

    /** GET subscriptions/:id/calendar?startDate=&endDate= (or ?month=YYYY-MM) */
    public function calendar($id)
    {
        return $this->handle(function () use ($id) {
            $userId = $this->userId();
            return Service::calendar($userId, Dto::id($id), Dto::calendarQuery($this->query(), Schedule::today()));
        });
    }

    /** GET subscriptions/:id/deliveries?from=&to=&status=&page=&limit= */
    public function deliveries($id)
    {
        return $this->handle(function () use ($id) {
            $userId = $this->userId();
            return Service::deliveries($userId, Dto::id($id), Dto::deliveriesQuery($this->query(), Schedule::today()));
        });
    }
}
