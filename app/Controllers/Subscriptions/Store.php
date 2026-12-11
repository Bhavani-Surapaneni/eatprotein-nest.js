<?php

namespace App\Controllers\Subscriptions;

use App\Controllers\Nutrition\NutritionController;
use App\Libraries\Nutrition\Input;
use App\Libraries\Subscriptions\StoreSubscriptions as Service;
use App\Libraries\Subscriptions\Subscriptions;
use App\Libraries\Subscriptions\SubscriptionDto as Dto;

/**
 * Store app: accept or reject paid subscriptions, and see the store's
 * subscriptions. Like the store app's order APIs, only the api-access-key
 * header and the store's storeId are needed (query on GET, JSON body on PATCH;
 * the query works there too).
 *   GET   subscriptions/store/counts?storeId=
 *   GET   subscriptions/store?storeId=&status=PENDING_ACCEPTANCE&page=&limit=
 *   GET   subscriptions/store/:id?storeId=
 *   PATCH subscriptions/store/:id/accept  { storeId }
 *   PATCH subscriptions/store/:id/reject  { storeId, reason? }
 */
class Store extends NutritionController
{
    /** The store: storeId from the body or the query; it must exist. */
    private function storeId(): int
    {
        $body = parent::body();
        $in = new Input(['storeId' => $body['storeId'] ?? $this->request->getGet('storeId')]);
        $id = $in->int('storeId', ['required' => true, 'positive' => true, 'query' => true]);
        $in->done();
        Service::assertStore($id);
        return $id;
    }

    protected function body(): array
    {
        $body = parent::body();
        unset($body['storeId']);
        return $body;
    }

    protected function query(): array
    {
        $query = parent::query();
        unset($query['storeId']);
        return $query;
    }

    /** GET subscriptions/store/time-slots?storeId= — the slots inside the shop's timings, each with isEnabled. */
    public function timeSlots()
    {
        return $this->handle(function () {
            $storeId = $this->storeId();
            return ['storeId' => $storeId, 'timeSlots' => Subscriptions::storeSlots($storeId)];
        });
    }

    /** PATCH subscriptions/store/time-slots/:slotId { storeId, isEnabled } — switch a slot on or off. */
    public function setTimeSlot($slotId)
    {
        return $this->handle(function () use ($slotId) {
            $storeId = $this->storeId();
            $in = new Input($this->body());
            $enabled = $in->bool('isEnabled', ['required' => true]);
            $in->done();
            return Subscriptions::setStoreSlot($storeId, Dto::id($slotId), $enabled);
        }, 'Time slot updated');
    }

    /** GET subscriptions/store/counts — how many wait for acceptance, and per status. */
    public function counts()
    {
        return $this->handle(function () {
            return Service::counts($this->storeId());
        });
    }

    /** GET subscriptions/store — the store's subscriptions, waiting ones first. */
    public function index()
    {
        return $this->handle(function () {
            return Subscriptions::forStore($this->storeId(), Dto::listQuery($this->query()));
        });
    }

    /** GET subscriptions/store/:id */
    public function show($id)
    {
        return $this->handle(function () use ($id) {
            return Subscriptions::storeDetails($this->storeId(), Dto::id($id));
        });
    }

    /** PATCH subscriptions/store/:id/accept */
    public function accept($id)
    {
        return $this->handle(function () use ($id) {
            $storeId = $this->storeId();
            $in = new Input($this->body());
            $in->rejectUnknown([]); // only storeId is sent
            $in->done();
            return Service::accept($storeId, Dto::id($id));
        }, 'Subscription accepted. The customer has been notified');
    }

    /** PATCH subscriptions/store/:id/reject { reason? } */
    public function reject($id)
    {
        return $this->handle(function () use ($id) {
            $storeId = $this->storeId();
            return Service::reject($storeId, Dto::id($id), Dto::cancel($this->body()));
        }, 'Subscription rejected. The customer gets a full refund');
    }
}
