<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Db;
use App\Libraries\Nutrition\Engine\Js;

/**
 * The customer side of the subscription module. Every method takes the
 * signed-in user's id and only ever reads or changes that user's
 * subscriptions (another user's id answers 404, the same as a missing one).
 *
 * Rules kept here:
 *  - prices always come from the database (Pricing), never from the app;
 *  - a day can be changed until the cutoff the evening before (Schedule);
 *  - only deliveries that are still changeable are touched: ordered,
 *    delivered, failed and past ones are never rewritten, and skipped ones
 *    stay in the table as history;
 *  - every change runs in one transaction with the subscription row locked.
 */
class Subscriptions
{
    private static function config(): \Config\Subscription
    {
        return config('Subscription');
    }

    private static function cutoff(): string
    {
        return (string) self::config()->cutoffTime;
    }

    // ---------------------------------------------------------------- create / preview

    /** POST /subscriptions/preview: the same checks and figures as create, nothing saved. */
    public static function preview(int $userId, array $dto, ?int $now = null): array
    {
        return self::planSummary($dto, self::plan($userId, $dto, $now));
    }

    /**
     * POST /subscriptions: saves the plan as PENDING_PAYMENT with its payment
     * order. Nothing is delivered until the payment is confirmed
     * (POST /subscriptions/:id/payment/confirm). The gateway order is made
     * first, so a gateway failure saves nothing.
     */
    public static function create(int $userId, array $dto, ?int $now = null): array
    {
        $plan = self::plan($userId, $dto, $now);
        $id = Deliveries::uuid();
        $names = implode(', ', array_column($plan['items'], 'name'));
        $order = Plans::newOrder($id, $userId, $plan['planAmount'], $dto['planDeliveries'] . ' deliveries: ' . $names);
        $dates = $plan['dates'];
        Db::transaction(function () use ($id, $userId, $dto, $plan, $dates, $order) {
            $ts = Db::now();
            Db::insert('subscriptions', [
                'id' => $id,
                'user_id' => $userId,
                'store_id' => $plan['store']['id'],
                'status' => 'PENDING_PAYMENT',
                'start_date' => $dto['startDate'],
                'end_date' => $dates[count($dates) - 1],
                'schedule_type' => $dto['scheduleType'],
                'plan_deliveries' => $dto['planDeliveries'],
                'price_per_delivery' => $plan['perDelivery'],
                'plan_amount' => $plan['planAmount'],
                'locked_lines' => json_encode($plan['lines']),
                'delivery_address_id' => $dto['deliveryAddressId'],
                'delivery_time_slot_id' => $dto['deliveryTimeSlotId'],
                'payment_method' => 'ONLINE',
                'created_at' => $ts,
                'updated_at' => $ts,
            ]);
            self::saveItems($id, $plan['lines']);
            self::saveDays($id, $dto['deliveryDays']);
            Plans::savePayment($id, $order, $plan['planAmount']);
        });
        $s = Db::row('SELECT * FROM subscriptions WHERE id = ?', [$id]);
        $payment = Db::row('SELECT * FROM subscription_payments WHERE gateway_order_id = ?', [$order['id']]);
        return self::details($userId, $id, $now) + [
            'schedule' => self::scheduleOf($dates),
            'payment' => Plans::checkout($s, $payment),
            'warnings' => $plan['warnings'],
        ];
    }

    /** What preview shows: the plan, every delivery date and the price. */
    private static function planSummary(array $dto, array $plan): array
    {
        $dates = $plan['dates'];
        return [
            'store' => $plan['store'],
            'items' => $plan['items'],
            'scheduleType' => $dto['scheduleType'],
            'deliveryDays' => self::weekdayCodes($dto['deliveryDays']),
            'planDeliveries' => $dto['planDeliveries'],
            'pricePerDelivery' => $plan['perDelivery'],
            'planAmount' => $plan['planAmount'],
            'totalScheduledDeliveries' => count($dates),
            'firstDelivery' => $dates[0] ?? null,
            'lastDelivery' => $dates ? $dates[count($dates) - 1] : null,
            'schedule' => self::scheduleOf($dates),
            'timeSlot' => $plan['slot'],
            'address' => $plan['address'],
            'paymentMethod' => 'ONLINE',
            'changeCutoff' => self::cutoffText(),
            'skipRule' => 'A skipped day, vacation day or store holiday moves to the end, so you get every delivery you paid for.',
            'warnings' => $plan['warnings'],
        ];
    }

    /**
     * Every delivery date of a period, as preview and create show it:
     * [{ date, weekday: "MONDAY", dayName: "Monday" }, ...].
     * The dates come from Schedule::dates(), the one place that turns a
     * period and weekdays into delivery days.
     */
    private static function scheduleOf(array $dates): array
    {
        return array_map(function ($d) { return ['date' => $d, 'weekday' => Schedule::weekday($d), 'dayName' => Schedule::dayName($d)]; }, $dates);
    }

    /** [1, 3, 5] -> ["MONDAY", "WEDNESDAY", "FRIDAY"]. */
    private static function weekdayCodes(array $days): array
    {
        return array_map([Schedule::class, 'weekdayCode'], $days);
    }

    /**
     * Deliveries the subscription has or will have from start to end:
     * stored ones that are scheduled, ordered or delivered, plus days after
     * the generated window that will be delivered if nothing changes.
     */
    private static function scheduledCount(array $s, array $items, ?int $now): int
    {
        $known = [];
        $count = 0;
        foreach (Db::rows('SELECT delivery_date, status FROM subscription_deliveries WHERE subscription_id = ?', [$s['id']]) as $r) {
            $known[] = $r['delivery_date'];
            if (in_array($r['status'], ['SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY', 'DELIVERED'], true)) $count++;
        }
        $sold = array_filter($items, function ($i) { return $i['available']; });
        if ($sold) {
            $count += count(Deliveries::projected($s, Deliveries::weekdays($s['id']), $s['start_date'], $s['end_date'], $known, 0.0, 0, null, self::cutoff(), $now));
        }
        return $count;
    }

    /**
     * Checks a create request against the database: the packs, the address,
     * the time slot and the start date, then works out the plan's N delivery
     * dates and its price. Throws one validation error listing every
     * problem, or returns what create and preview need.
     */
    private static function plan(int $userId, array $dto, ?int $now): array
    {
        $problems = [];
        $first = Schedule::firstChangeable(self::cutoff(), $now);
        if ($dto['startDate'] < $first) {
            $problems[] = self::problem('startDate', 'TOO_EARLY', "The earliest start date is $first: orders for a day close at " . self::cutoffText() . '.');
        }
        [$store, $lines, $items, $packProblems, $warnings] = self::checkItems($dto['items']);
        $problems = array_merge($problems, $packProblems);
        $slot = self::activeSlot($dto['deliveryTimeSlotId'], $store['id'] ?? null);
        if (!$slot) $problems[] = self::problem('deliveryTimeSlotId', 'NOT_FOUND', 'Choose one of the delivery time slots this store offers.');
        $address = self::ownAddress($userId, $dto['deliveryAddressId']);
        if (!$address) $problems[] = self::problem('deliveryAddressId', 'NOT_FOUND', 'Choose one of your saved addresses.');

        $dates = [];
        if (!$problems) {
            $from = $dto['startDate'];
            $alt = $dto['scheduleType'] === 'ALTERNATE_DAYS' ? $from : null;
            $holidays = Deliveries::holidays($store['id'], $from, Schedule::addDays($from, 1100));
            $dates = Plans::firstDates($from, $dto['deliveryDays'], $alt, $dto['planDeliveries'], $holidays);
            if (count($dates) < $dto['planDeliveries']) $problems[] = self::problem('deliveryDays', 'NO_DELIVERIES', 'There are not enough delivery days for this plan.');
        }
        if ($problems) throw ApiError::validation($problems);

        $perDelivery = Pricing::total($lines);
        $planAmount = round($perDelivery * $dto['planDeliveries'], 2);
        return compact('store', 'lines', 'items', 'slot', 'address', 'dates', 'perDelivery', 'planAmount', 'warnings');
    }

    /**
     * The packs of a request: they must exist, still be sold, match productId
     * when sent, and all come from one store (one order a day goes to one store).
     * Returns [store, lines, items for display, problems, warnings].
     */
    private static function checkItems(array $items): array
    {
        $packs = Pricing::packs(array_column($items, 'priceId'));
        $problems = [];
        $warnings = [];
        $lines = [];
        $shown = [];
        $stores = [];
        foreach ($items as $i => $item) {
            $pack = $packs[$item['priceId']] ?? null;
            if (!$pack) { $problems[] = self::problem("items.$i.priceId", 'NOT_FOUND', 'This product pack was not found.'); continue; }
            if ($item['productId'] !== null && $item['productId'] !== (int) $pack['product_id']) {
                $problems[] = self::problem("items.$i.productId", 'MISMATCH', 'This pack belongs to another product.');
                continue;
            }
            if (!$pack['sellable']) { $problems[] = self::problem("items.$i.priceId", 'UNAVAILABLE', $pack['unavailableReason'] . '.'); continue; }
            if (!$pack['available']) $warnings[] = ['code' => 'OUT_OF_STOCK', 'priceId' => $item['priceId'], 'message' => $pack['product_name'] . ' is out of stock right now; it is delivered only on days it is in stock.'];
            $stores[(int) $pack['store_id']] = $pack['store_name'];
            $line = Pricing::line($pack, $item['quantity']) + ['pack_price' => (float) $pack['price'], 'pack_offer_price' => (float) $pack['offer_price']];
            $lines[] = $line;
            $shown[] = self::itemShape($pack, $item['quantity']);
        }
        if (count($stores) > 1) $problems[] = self::problem('items', 'MIXED_STORES', 'All products in one subscription must come from the same store.');
        $storeId = (int) array_key_first($stores);
        return [['id' => $storeId, 'name' => $stores[$storeId] ?? null], $lines, $shown, $problems, $warnings];
    }

    // ---------------------------------------------------------------- read

    /** GET /subscriptions/my?status=&page=&limit= */
    public static function mine(int $userId, array $q, ?int $now = null): array
    {
        Deliveries::syncFromOrders(null, $userId);
        return self::page('WHERE user_id = ?', [$userId], $q, $now);
    }

    /**
     * GET /subscriptions/store?storeId= — a store's subscriptions (requests to
     * accept first), each with the customer and the delivery address.
     */
    public static function forStore(int $storeId, array $q, ?int $now = null): array
    {
        $out = self::page('WHERE store_id = ? AND status <> ?', [$storeId, 'PENDING_PAYMENT'], $q, $now);
        $subs = Db::rows('SELECT id, user_id, delivery_address_id FROM subscriptions WHERE id IN ' . Db::in(array_column($out['items'], 'id') ?: ['']), array_column($out['items'], 'id') ?: ['']);
        $byId = array_column($subs, null, 'id');
        foreach ($out['items'] as &$item) {
            $item += self::customerOf($byId[$item['id']]);
        }
        return $out;
    }

    /** One subscription of a store, as the store app shows it (404 for another store's). */
    public static function storeDetails(int $storeId, string $id, ?int $now = null): array
    {
        $s = Db::row("SELECT * FROM subscriptions WHERE id = ? AND store_id = ? AND status <> 'PENDING_PAYMENT'", [$id, $storeId]);
        if (!$s) throw ApiError::notFound('Subscription not found');
        return self::details((int) $s['user_id'], $id, $now) + self::customerOf($s);
    }

    /** The customer and the delivery address, for the store. */
    private static function customerOf(array $s): array
    {
        $u = Db::row('SELECT id, name, phone FROM user WHERE id = ?', [$s['user_id']]);
        $a = Db::row('SELECT * FROM user_address WHERE id = ? AND user_id = ?', [$s['delivery_address_id'], $s['user_id']]);
        return [
            'customer' => $u ? ['id' => (int) $u['id'], 'name' => $u['name'], 'phone' => $u['phone']] : null,
            'address' => $a ? self::addressShape($a) : null,
        ];
    }

    /** A page of subscriptions matching `$where` (status filter from the query). */
    private static function page(string $where, array $binds, array $q, ?int $now): array
    {
        if ($q['status']) { $where .= ' AND status = ?'; $binds[] = $q['status']; }
        $total = (int) Db::row("SELECT COUNT(*) AS n FROM subscriptions $where", $binds)['n'];
        $rows = Db::rows(
            "SELECT * FROM subscriptions $where ORDER BY FIELD(status, 'PENDING_PAYMENT', 'PENDING_ACCEPTANCE', 'ACTIVE', 'PAUSED', 'COMPLETED', 'CANCELLED'), created_at DESC LIMIT ? OFFSET ?",
            array_merge($binds, [$q['limit'], ($q['page'] - 1) * $q['limit']])
        );
        $ids = array_column($rows, 'id');
        $items = self::itemsOf($ids);
        $days = self::daysOf($ids);
        $slots = self::slotsById(array_unique(array_column($rows, 'delivery_time_slot_id')));
        $next = self::nextDeliveries($ids, $now);
        $stores = self::storeNames(array_map('intval', array_column($rows, 'store_id')));
        $list = array_map(function ($s) use ($items, $days, $slots, $next, $stores) {
            return self::shape($s, $items[$s['id']] ?? [], $days[$s['id']] ?? [], $slots[$s['delivery_time_slot_id']] ?? null, $stores[(int) $s['store_id']] ?? null) + [
                'nextDelivery' => $next[$s['id']] ?? null,
            ];
        }, $rows);
        return ['items' => $list, 'page' => $q['page'], 'limit' => $q['limit'], 'total' => $total, 'totalPages' => (int) ceil($total / $q['limit'])];
    }

    /** GET /subscriptions/:id — everything about one subscription, with the next deliveries. */
    public static function details(int $userId, string $id, ?int $now = null): array
    {
        Deliveries::syncFromOrders($id);
        $s = self::own($userId, $id);
        $slot = self::slotsById([$s['delivery_time_slot_id']])[$s['delivery_time_slot_id']] ?? null;
        $out = self::shape($s, self::itemsOf([$id])[$id] ?? [], self::daysOf([$id])[$id] ?? [], $slot, self::storeNames([(int) $s['store_id']])[(int) $s['store_id']] ?? null);
        $address = Db::row('SELECT * FROM user_address WHERE id = ? AND user_id = ?', [$s['delivery_address_id'], $userId]);
        $out['address'] = $address ? self::addressShape($address) : null;
        $today = Schedule::today($now);
        $upcoming = self::list($s, $today, Schedule::addDays($today, 30), null, $now);
        $out['totalScheduledDeliveries'] = Plans::isPlan($s) ? (int) $s['plan_deliveries'] : self::scheduledCount($s, $out['items'], $now);
        if (Plans::isPlan($s)) $out['plan'] = Plans::info($s);
        // Not paid yet: the Razorpay checkout to open again ("Complete payment"), the same bill while it is unpaid.
        $out['checkout'] = null;
        if ($s['status'] === 'PENDING_PAYMENT' && Plans::isPlan($s)) {
            try {
                $out['checkout'] = Plans::pendingCheckout($userId, $id);
            } catch (\Throwable $e) {
                log_message('error', 'Subscription checkout for details failed: ' . get_class($e));
            }
        }
        $out['nextDelivery'] = self::firstActive($upcoming);
        $out['upcomingDeliveries'] = array_slice($upcoming, 0, 7);
        $out['summary'] = self::summary($id);
        return $out;
    }

    /** GET /subscriptions/:id/deliveries?from=&to=&status=&page=&limit= */
    public static function deliveries(int $userId, string $id, array $q, ?int $now = null): array
    {
        Deliveries::syncFromOrders($id);
        $s = self::own($userId, $id);
        $all = self::list($s, $q['from'], $q['to'], $q['status'], $now);
        $total = count($all);
        return [
            'subscriptionId' => $id,
            'from' => $q['from'],
            'to' => $q['to'],
            'items' => array_slice($all, ($q['page'] - 1) * $q['limit'], $q['limit']),
            'page' => $q['page'],
            'limit' => $q['limit'],
            'total' => $total,
            'totalPages' => (int) ceil($total / $q['limit']),
        ];
    }

    /**
     * GET /subscriptions/:id/calendar?startDate=&endDate= (or ?month=YYYY-MM):
     * every delivery day in the range, with its products, slot and what the
     * customer can still do. Days without a delivery are not listed.
     * @param array $q ['month' => ?string, 'from' => day, 'to' => day]
     */
    public static function calendar(int $userId, string $id, array $q, ?int $now = null): array
    {
        Deliveries::syncFromOrders($id);
        $s = self::own($userId, $id);
        $first = $q['from'];
        $last = $q['to'];
        $brief = function ($i) {
            return ['name' => $i['name'], 'pack' => $i['pack'], 'quantity' => $i['quantity'], 'lineTotal' => $i['lineTotal']];
        };
        // Days after the generated window have no stored items yet: show the subscription's.
        $planned = array_values(array_map($brief, array_filter(self::itemsOf([$id])[$id] ?? [], function ($i) { return $i['available']; })));
        $days = array_map(function ($d) use ($planned, $brief) {
            return [
                'date' => $d['date'], 'weekday' => $d['weekday'], 'dayName' => $d['dayName'], 'status' => $d['status'], 'paymentStatus' => $d['paymentStatus'],
                'items' => $d['items'] === null ? $planned : array_map($brief, $d['items']),
                'quantity' => $d['totalQuantity'], 'amount' => $d['totalAmount'], 'timeSlot' => $d['timeSlot'], 'reason' => $d['reason'],
                'changeDeadline' => $d['changeDeadline'], 'canModify' => $d['canModify'], 'canSkip' => $d['canSkip'], 'canUnskip' => $d['canUnskip'],
                'projected' => $d['projected'],
            ];
        }, self::list($s, $first, $last, null, $now));
        $count = array_fill_keys(['SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY', 'DELIVERED', 'SKIPPED', 'CANCELLED', 'FAILED'], 0);
        $toPay = 0.0;
        $paid = 0.0;
        foreach ($days as $d) {
            $count[$d['status']]++;
            if (in_array($d['status'], ['SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY'], true)) $toPay += $d['amount'];
            if ($d['status'] === 'DELIVERED') $paid += $d['amount'];
        }
        $holidays = Db::rows(
            'SELECT holiday_date AS date, reason FROM subscription_holidays WHERE holiday_date BETWEEN ? AND ? AND store_id IN (0, ?) ORDER BY holiday_date',
            [$first, $last, (int) $s['store_id']]
        );
        return [
            'subscriptionId' => $id,
            'month' => $q['month'],
            'startDate' => $first,
            'endDate' => $last,
            'status' => $s['status'],
            'deliveryDays' => self::weekdayCodes(Deliveries::weekdays($id)),
            'days' => $days,
            'holidays' => $holidays,
            'summary' => ['counts' => $count, 'upcomingAmount' => round($toPay, 2), 'deliveredAmount' => round($paid, 2)],
        ];
    }

    /**
     * GET /subscriptions/tomorrow — the next day the customer can still change
     * (tomorrow before the cutoff, else the day after), across all their
     * subscriptions, grouped by store.
     */
    public static function tomorrow(int $userId, ?int $now = null): array
    {
        Deliveries::syncFromOrders(null, $userId);
        $date = Schedule::firstChangeable(self::cutoff(), $now);
        $subs = Db::rows("SELECT * FROM subscriptions WHERE user_id = ? AND status IN ('ACTIVE', 'PAUSED') ORDER BY created_at", [$userId]);
        $stores = [];
        $names = self::storeNames(array_map('intval', array_column($subs, 'store_id')));
        $total = 0.0;
        foreach ($subs as $s) {
            $day = self::list($s, $date, $date, null, $now)[0] ?? null;
            if (!$day) continue;
            if ($day['items'] === null) {
                $day['items'] = array_values(array_filter(self::itemsOf([$s['id']])[$s['id']] ?? [], function ($i) { return $i['available']; }));
            }
            $entry = ['subscriptionId' => $s['id']] + $day;
            if (Plans::isPlan($s)) $entry['deliveriesLeft'] = Plans::usage($s)['deliveriesLeft'];
            $key = (int) $s['store_id'];
            if (!isset($stores[$key])) $stores[$key] = ['store' => ['id' => $key, 'name' => $names[$key] ?? null], 'deliveries' => [], 'totalAmount' => 0.0];
            $stores[$key]['deliveries'][] = $entry;
            if (in_array($day['status'], ['SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY'], true)) {
                $stores[$key]['totalAmount'] += $day['totalAmount'];
                $total += $day['totalAmount'];
            }
        }
        return [
            'date' => $date,
            'weekday' => Schedule::weekday($date),
            'dayName' => Schedule::dayName($date),
            'changeDeadline' => Schedule::deadline($date, self::cutoff()),
            'canChange' => Schedule::isChangeable($date, self::cutoff(), $now),
            'stores' => array_values($stores),
            'totalAmount' => round($total, 2),
            'nothingScheduled' => !$stores,
        ];
    }

    /** GET /subscriptions/time-slots: the active slots, in order. */
    /** The delivery slots offered: every active slot, or (with a store) only those inside its timings and switched on. */
    public static function timeSlots(?int $storeId = null): array
    {
        $slots = array_map([self::class, 'slotShape'], Db::rows('SELECT * FROM subscription_time_slots WHERE is_active = 1 ORDER BY sort_order, start_time'));
        if ($storeId === null) return $slots;
        return array_values(array_filter(self::storeSlots($storeId), function ($s) { return $s['isEnabled']; }));
    }

    /**
     * Slots of one store: the active slots inside its opening hours (all of them when no hours
     * are set), each with isEnabled (the shopkeeper's switch; on unless switched off).
     */
    public static function storeSlots(int $storeId): array
    {
        $store = Db::row('SELECT open_time, close_time FROM store WHERE id = ?', [$storeId]);
        $open = !empty($store['open_time']) ? substr($store['open_time'], 0, 5) : null;
        $close = !empty($store['close_time']) ? substr($store['close_time'], 0, 5) : null;
        $off = [];
        foreach (Db::rows('SELECT slot_id FROM subscription_store_slots WHERE store_id = ? AND is_enabled = 0', [$storeId]) as $r) $off[$r['slot_id']] = true;
        $out = [];
        foreach (Db::rows('SELECT * FROM subscription_time_slots WHERE is_active = 1 ORDER BY sort_order, start_time') as $r) {
            $slot = self::slotShape($r);
            if ($open !== null && $slot['startTime'] < $open) continue;
            if ($close !== null && $slot['endTime'] > $close) continue;
            $out[] = $slot + ['isEnabled' => !isset($off[$slot['id']])];
        }
        return $out;
    }

    /** Shopkeeper: switch one of the store's slots on or off. */
    public static function setStoreSlot(int $storeId, string $slotId, bool $enabled): array
    {
        $slot = Js::find(self::storeSlots($storeId), function ($s) use ($slotId) { return $s['id'] === $slotId; });
        if (!$slot) throw ApiError::notFound('This slot is not offered by this store (outside its timings, or not a time slot).');
        $now = Db::now();
        Db::conn()->query(
            'INSERT INTO subscription_store_slots (store_id, slot_id, is_enabled, updated_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled), updated_at = VALUES(updated_at)',
            [$storeId, $slotId, $enabled ? 1 : 0, $now]
        );
        return ['slot' => ['isEnabled' => $enabled] + $slot, 'timeSlots' => self::storeSlots($storeId)];
    }

    // ---------------------------------------------------------------- change

    /**
     * PUT /subscriptions/:id — items, start date (before the first delivery),
     * end date, days, time slot or address. Applies from the first changeable
     * day: changeable SCHEDULED deliveries are rebuilt with the new items and
     * prices; ordered, delivered and past ones stay as they are. Changeable days
     * that fall outside the new dates or weekdays are removed, skipped ones too.
     */
    public static function update(int $userId, string $id, array $dto, ?int $now = null): array
    {
        $warnings = [];
        Db::transaction(function () use ($userId, $id, $dto, $now, &$warnings) {
            $s = self::own($userId, $id, true);
            self::assertOpen($s);
            $problems = [];
            $set = [];
            $first = Schedule::firstChangeable(self::cutoff(), $now);
            $lines = null;
            $isPlan = Plans::isPlan($s);
            if ($isPlan && isset($dto['items'])) {
                $problems[] = self::problem('items', 'PLAN_FIXED', "The products and quantity of a paid plan can't change. Cancel it (unused deliveries are refunded) and subscribe again.");
                unset($dto['items']);
            }
            if ($isPlan && isset($dto['endDate'])) {
                $problems[] = self::problem('endDate', 'PLAN_FIXED', 'A plan ends after its paid deliveries; the end date is worked out for you.');
                unset($dto['endDate']);
            }
            if (isset($dto['scheduleType']) && $dto['scheduleType'] !== $s['schedule_type']) $set['schedule_type'] = $dto['scheduleType'];
            if (isset($dto['items'])) {
                [$store, $lines, , $packProblems, $warnings] = self::checkItems($dto['items']);
                $problems = array_merge($problems, $packProblems);
                if (!$packProblems) $set['store_id'] = $store['id'];
            }
            if (isset($dto['deliveryTimeSlotId'])) {
                if (!self::activeSlot($dto['deliveryTimeSlotId'], (int) ($set['store_id'] ?? $s['store_id']))) $problems[] = self::problem('deliveryTimeSlotId', 'NOT_FOUND', 'Choose one of the delivery time slots this store offers.');
                else $set['delivery_time_slot_id'] = $dto['deliveryTimeSlotId'];
            }
            if (isset($dto['deliveryAddressId'])) {
                if (!self::ownAddress($userId, $dto['deliveryAddressId'])) $problems[] = self::problem('deliveryAddressId', 'NOT_FOUND', 'Choose one of your saved addresses.');
                else $set['delivery_address_id'] = $dto['deliveryAddressId'];
            }
            $start = $s['start_date'];
            if (isset($dto['startDate']) && $dto['startDate'] !== $s['start_date']) {
                $ordered = Db::row('SELECT 1 AS x FROM subscription_deliveries WHERE subscription_id = ? AND order_id IS NOT NULL LIMIT 1', [$id]);
                if ($s['start_date'] < $first || $ordered) {
                    $problems[] = self::problem('startDate', 'ALREADY_STARTED', 'Your first delivery (' . $s['start_date'] . ") can no longer be changed, so the start date is fixed. You can still change the end date.");
                } elseif ($dto['startDate'] < $first) {
                    $problems[] = self::problem('startDate', 'TOO_EARLY', "The earliest start date is $first: orders for a day close at " . self::cutoffText() . '.');
                } else {
                    $start = $set['start_date'] = $dto['startDate'];
                }
            }
            $maxDays = (int) self::config()->maxPeriodDays;
            $end = $dto['endDate'] ?? $s['end_date'];
            $earliest = max($start, Schedule::addDays($first, -1));
            if ($isPlan) {
                // A plan's end follows from its deliveries.
            } elseif (isset($dto['endDate']) && $dto['endDate'] < $earliest) {
                $problems[] = self::problem('endDate', 'TOO_EARLY', "The end date can't be before $earliest.");
            } elseif ($end < $start) {
                $problems[] = self::problem('endDate', 'INVALID_RANGE', "The subscription ends on $end; send an end date on or after the new start date.");
            } elseif ((isset($dto['endDate']) || isset($set['start_date'])) && $end > Schedule::addDays($start, $maxDays - 1)) {
                $problems[] = self::problem('endDate', 'OUT_OF_RANGE', "A subscription can run for at most $maxDays days.");
            } elseif (isset($dto['endDate'])) {
                $set['end_date'] = $dto['endDate'];
            }
            if ($problems) throw ApiError::validation($problems);

            if ($set) Db::conn()->table('subscriptions')->where('id', $id)->update($set + ['updated_at' => Db::now()]);
            if ($lines !== null) self::saveItems($id, $lines);
            if (isset($dto['deliveryDays'])) self::saveDays($id, $dto['deliveryDays']);

            // Items, days and dates change what is delivered: rebuild the changeable plan.
            if ($lines !== null || isset($dto['deliveryDays']) || isset($set['start_date']) || isset($set['end_date']) || isset($set['schedule_type'])) {
                self::pruneOutsidePlan($id, $first);
                Db::exec(
                    "DELETE FROM subscription_deliveries WHERE subscription_id = ? AND delivery_date >= ? AND status = 'SCHEDULED' AND order_id IS NULL",
                    [$id, $first]
                );
                self::generateWindow($id, $now);
                if ($isPlan) self::pruneOutsidePlan($id, $first);
            }
        });
        return self::details($userId, $id, $now) + ['warnings' => $warnings];
    }

    /**
     * PATCH /subscriptions/:id/pause { pauseStart?, pauseEnd? } — no deliveries
     * in the window (no end = until resumed). Deliveries before it continue.
     */
    public static function pause(int $userId, string $id, array $dto, ?int $now = null): array
    {
        Db::transaction(function () use ($userId, $id, $dto, $now) {
            $s = self::own($userId, $id, true);
            self::assertOpen($s);
            $first = Schedule::firstChangeable(self::cutoff(), $now);
            $start = $dto['pauseStart'] ?? $first;
            $end = $dto['pauseEnd'];
            $problems = [];
            if ($start < $first) $problems[] = self::problem('pauseStart', 'TOO_EARLY', "The earliest day you can pause from is $first: orders for a day close at " . self::cutoffText() . '.');
            if ($start > $s['end_date']) $problems[] = self::problem('pauseStart', 'OUT_OF_RANGE', 'The subscription ends on ' . $s['end_date'] . '.');
            if ($end !== null && $end < $start) $problems[] = self::problem('pauseEnd', 'INVALID_RANGE', 'The pause must end on or after the day it starts.');
            if ($end !== null && $end > $s['end_date']) $problems[] = self::problem('pauseEnd', 'OUT_OF_RANGE', 'The subscription ends on ' . $s['end_date'] . '; leave pauseEnd empty to pause until you resume.');
            if ($problems) throw ApiError::validation($problems);

            // A new pause replaces an earlier one: days it no longer covers are delivered again.
            self::restorePaused($id, $first, $start, $end);
            Db::exec(
                "UPDATE subscriptions SET status = 'PAUSED', pause_start = ?, pause_end = ?, updated_at = ? WHERE id = ?",
                [$start, $end, Db::now(), $id]
            );
            $binds = [Db::now(), $id, $start];
            $until = '';
            if ($end !== null) { $until = 'AND delivery_date <= ?'; $binds[] = $end; }
            Db::exec(
                "UPDATE subscription_deliveries SET status = 'SKIPPED', payment_status = 'NOT_REQUIRED', reason_code = 'PAUSED', reason = NULL, updated_at = ?
                 WHERE subscription_id = ? AND delivery_date >= ? $until AND status = 'SCHEDULED' AND order_id IS NULL",
                $binds
            );
            self::generateWindow($id, $now);
        });
        return self::details($userId, $id, $now);
    }

    /** PATCH /subscriptions/:id/resume — deliveries restart from the first changeable day. */
    public static function resume(int $userId, string $id, ?int $now = null): array
    {
        Db::transaction(function () use ($userId, $id, $now) {
            $s = self::own($userId, $id, true);
            if ($s['status'] !== 'PAUSED') throw ApiError::conflict('Only a paused subscription can be resumed', 'NOT_PAUSED');
            $first = Schedule::firstChangeable(self::cutoff(), $now);
            if ($s['end_date'] < $first) throw ApiError::conflict('This subscription ends on ' . $s['end_date'] . ', so there is nothing left to resume', 'ALREADY_ENDED');
            self::restorePaused($id, $first, null, null);
            Db::exec("UPDATE subscriptions SET status = 'ACTIVE', pause_start = NULL, pause_end = NULL, updated_at = ? WHERE id = ?", [Db::now(), $id]);
            self::generateWindow($id, $now);
        });
        return self::details($userId, $id, $now);
    }

    /** POST /subscriptions/:id/skip { deliveryDate, reason? } */
    public static function skip(int $userId, string $id, array $dto, ?int $now = null): array
    {
        return Db::transaction(function () use ($userId, $id, $dto, $now) {
            $s = self::own($userId, $id, true);
            self::assertOpen($s);
            $date = $dto['deliveryDate'];
            self::assertChangeable($date, $now);
            $d = self::deliveryOn($id, $date);
            if (!$d) {
                // Beyond the generated window: create the day, then skip it, so it is remembered.
                self::assertDeliveryDay($s, $date);
                Deliveries::generate($s, Deliveries::weekdays($id), $date, $date, self::linesFor($s));
                $d = self::deliveryOn($id, $date);
                if (!$d) throw ApiError::conflict('This day has nothing to deliver', 'NOTHING_TO_SKIP');
            }
            if ($d['status'] === 'SKIPPED') throw ApiError::conflict("The delivery on $date is already skipped", 'ALREADY_SKIPPED');
            if ($d['status'] !== 'SCHEDULED') throw ApiError::conflict("The delivery on $date can't be skipped: it is " . strtolower(str_replace('_', ' ', $d['status'])), 'NOT_SKIPPABLE');
            Db::exec(
                "UPDATE subscription_deliveries SET status = 'SKIPPED', payment_status = 'NOT_REQUIRED', reason_code = 'CUSTOMER', reason = ?, updated_at = ? WHERE id = ?",
                [$dto['reason'], Db::now(), $d['id']]
            );
            if (Plans::isPlan($s)) self::generateWindow($id, $now); // the paid delivery moves to the end
            return self::deliveryShape($s, $d['id'], $now);
        });
    }

    /** POST /subscriptions/:id/unskip { deliveryDate } — undo a skip before the cutoff. */
    public static function unskip(int $userId, string $id, array $dto, ?int $now = null): array
    {
        return Db::transaction(function () use ($userId, $id, $dto, $now) {
            $s = self::own($userId, $id, true);
            self::assertOpen($s);
            $date = $dto['deliveryDate'];
            self::assertChangeable($date, $now);
            $d = self::deliveryOn($id, $date);
            if (!$d || $d['status'] !== 'SKIPPED') throw ApiError::conflict("There is no skipped delivery on $date", 'NOT_SKIPPED');
            if ($d['reason_code'] === 'HOLIDAY') throw ApiError::conflict("$date is a holiday: there are no deliveries that day", 'HOLIDAY');
            if (Schedule::inPause($date, $s['pause_start'], $s['pause_end'])) throw ApiError::conflict("$date is inside your pause; resume the subscription or change the pause first", 'IN_PAUSE');
            $lines = self::linesFor($s);
            if (!$lines) throw ApiError::conflict('The products of this subscription are no longer sold', 'PRODUCTS_UNAVAILABLE');
            Deliveries::replaceItems($d['id'], $lines);
            Db::exec(
                "UPDATE subscription_deliveries SET status = 'SCHEDULED', payment_status = ?, reason_code = NULL, reason = NULL, updated_at = ? WHERE id = ?",
                [Deliveries::openPaymentStatus($s), Db::now(), $d['id']]
            );
            if (Plans::isPlan($s)) self::generateWindow($id, $now); // the plan's end moves back
            return self::deliveryShape($s, $d['id'], $now);
        });
    }

    /**
     * PATCH /subscriptions/:id/cancel { reason? } — no more deliveries. Changeable
     * deliveries are cancelled; any already turned into an order (past the
     * cutoff) still arrive and are listed in `stillToBeDelivered`.
     */
    public static function cancel(int $userId, string $id, ?string $reason, ?int $now = null): array
    {
        $refundPayment = Db::transaction(function () use ($userId, $id, $reason, $now) {
            $s = self::own($userId, $id, true);
            // Before the store accepts, the customer can still cancel (a paid plan is refunded in full).
            if (!in_array($s['status'], ['PENDING_PAYMENT', 'PENDING_ACCEPTANCE'], true)) self::assertOpen($s);
            $ts = Db::now();
            Db::exec(
                "UPDATE subscriptions SET status = 'CANCELLED', cancel_reason = ?, cancelled_by = 'CUSTOMER', cancelled_at = ?, updated_at = ? WHERE id = ?",
                [$reason, $ts, $ts, $id]
            );
            Db::exec(
                "UPDATE subscription_deliveries SET status = 'CANCELLED', payment_status = 'NOT_REQUIRED', reason_code = 'SUBSCRIPTION_CANCELLED', updated_at = ?
                 WHERE subscription_id = ? AND status = 'SCHEDULED' AND order_id IS NULL",
                [$ts, $id]
            );
            // A paid plan: the deliveries not yet made go back to the original payment method.
            return Plans::isPlan($s) ? Plans::scheduleRefund($s) : null;
        });
        if ($refundPayment) Plans::processRefund($refundPayment);
        $out = self::details($userId, $id, $now);
        $out['stillToBeDelivered'] = array_map(function ($d) {
            return ['date' => $d['delivery_date'], 'orderId' => (int) $d['order_id'], 'status' => $d['status']];
        }, Db::rows("SELECT delivery_date, order_id, status FROM subscription_deliveries WHERE subscription_id = ? AND status IN ('CONFIRMED', 'OUT_FOR_DELIVERY') ORDER BY delivery_date", [$id]));
        return $out;
    }

    // ---------------------------------------------------------------- shared with the scheduler

    /** Creates the missing deliveries of the rolling window (first changeable day + scheduleDays). */
    public static function generateWindow(string $id, ?int $now = null): int
    {
        $s = Db::row('SELECT * FROM subscriptions WHERE id = ?', [$id]);
        if (!$s || in_array($s['status'], ['PENDING_PAYMENT', 'PENDING_ACCEPTANCE'], true)) return 0;
        $from = Schedule::firstChangeable(self::cutoff(), $now);
        $to = Schedule::addDays($from, max(1, (int) self::config()->scheduleDays) - 1);
        if (Plans::isPlan($s)) {
            // The end is the date of the last paid delivery; planned days after it are removed.
            $end = Plans::refreshEnd($id, $now);
            Db::exec(
                "DELETE FROM subscription_deliveries WHERE subscription_id = ? AND delivery_date > ? AND delivery_date >= ? AND order_id IS NULL AND status = 'SCHEDULED'",
                [$id, $end, $from]
            );
            $s = Db::row('SELECT * FROM subscriptions WHERE id = ?', [$id]);
            return Deliveries::generate($s, Deliveries::weekdays($id), $from, $to, Plans::lockedLines($s));
        }
        $lines = Deliveries::currentLines($id);
        foreach ($lines as $l) {
            Db::exec('UPDATE subscription_items SET price_per_item = ?, updated_at = ? WHERE subscription_id = ? AND price_id = ? AND price_per_item <> ?', [
                $l['quantity'] > 0 ? round($l['line_total'] / $l['quantity'], 2) : 0, Db::now(), $id, $l['price_id'], $l['quantity'] > 0 ? round($l['line_total'] / $l['quantity'], 2) : 0,
            ]);
        }
        return Deliveries::generate($s, Deliveries::weekdays($id), $from, $to, $lines);
    }

    // ---------------------------------------------------------------- helpers

    /** The user's subscription (404 for a missing one or another user's), optionally locked. */
    private static function own(int $userId, string $id, bool $lock = false): array
    {
        $s = Db::row('SELECT * FROM subscriptions WHERE id = ? AND user_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id, $userId]);
        if (!$s) throw ApiError::notFound('Subscription not found');
        return $s;
    }

    /** The price lines new days get: a plan's frozen prices, otherwise today's. */
    private static function linesFor(array $s): array
    {
        return Plans::isPlan($s) ? Plans::lockedLines($s) : Deliveries::currentLines($s['id']);
    }

    private static function assertOpen(array $s): void
    {
        if ($s['status'] === 'PENDING_PAYMENT') throw ApiError::conflict('Complete the payment to start this subscription first', 'PAYMENT_PENDING');
        if ($s['status'] === 'PENDING_ACCEPTANCE') throw ApiError::conflict('The store has not accepted this subscription yet. You can change it once it is accepted.', 'AWAITING_STORE');
        if (!in_array($s['status'], ['ACTIVE', 'PAUSED'], true)) {
            throw ApiError::conflict('This subscription is ' . strtolower($s['status']) . ' and can no longer be changed', 'SUBSCRIPTION_CLOSED');
        }
    }

    private static function assertChangeable(string $date, ?int $now): void
    {
        if (!Schedule::isChangeable($date, self::cutoff(), $now)) {
            throw ApiError::conflict("Changes for $date closed at " . self::cutoffText() . ' (' . Schedule::deadline($date, self::cutoff()) . ')', 'CUTOFF_PASSED');
        }
    }

    /** A date that isn't generated yet must be a real delivery day of the subscription. */
    private static function assertDeliveryDay(array $s, string $date): void
    {
        $why = null;
        if ($date < $s['start_date'] || $date > $s['end_date']) $why = 'it is outside the subscription period (' . $s['start_date'] . ' to ' . $s['end_date'] . ')';
        elseif (!Schedule::isPlanDay($date, Deliveries::weekdays($s['id']), Plans::alternateFrom($s))) $why = Plans::alternateFrom($s) ? 'it is not one of your alternate delivery days' : Schedule::dayName($date) . ' is not one of your delivery days';
        elseif (Deliveries::holidays((int) $s['store_id'], $date, $date)) $why = 'it is a holiday';
        elseif (Schedule::inPause($date, $s['pause_start'], $s['pause_end'])) $why = 'your subscription is paused that day';
        if ($why) throw ApiError::unprocessable("There is no delivery on $date: $why", ['code' => 'NOT_A_DELIVERY_DATE']);
    }

    /**
     * Removes changeable deliveries (no order yet, from $from on) that are no
     * longer in the plan: before the start, after the end, or on a weekday
     * that isn't chosen any more. Skipped ones go too, so a later resume or
     * holiday removal can't bring back a day the customer took out.
     */
    private static function pruneOutsidePlan(string $id, string $from): void
    {
        $s = Db::row('SELECT start_date, end_date, schedule_type FROM subscriptions WHERE id = ?', [$id]);
        $days = Deliveries::weekdays($id);
        $alt = $s['schedule_type'] === 'ALTERNATE_DAYS';
        Db::exec(
            "DELETE FROM subscription_deliveries
             WHERE subscription_id = ? AND delivery_date >= ? AND order_id IS NULL AND status IN ('SCHEDULED', 'SKIPPED')
               AND (delivery_date < ? OR delivery_date > ? OR (DAYOFWEEK(delivery_date) - 1) NOT IN " . Db::in($days)
               . ($alt ? ' OR MOD(DATEDIFF(delivery_date, ?), 2) <> 0' : '') . ')',
            array_merge([$id, $from, $s['start_date'], $s['end_date']], $days, $alt ? [$s['start_date']] : [])
        );
    }

    /** Puts deliveries skipped by a pause back on schedule from $from, except those still inside the window [$keepStart, $keepEnd]. */
    private static function restorePaused(string $id, string $from, ?string $keepStart, ?string $keepEnd): void
    {
        $rows = Db::rows(
            "SELECT id, delivery_date FROM subscription_deliveries WHERE subscription_id = ? AND delivery_date >= ? AND status = 'SKIPPED' AND reason_code = 'PAUSED' AND order_id IS NULL",
            [$id, $from]
        );
        $sub = Db::row('SELECT * FROM subscriptions WHERE id = ?', [$id]);
        $lines = $rows ? self::linesFor($sub) : [];
        foreach ($rows as $r) {
            if ($keepStart !== null && Schedule::inPause($r['delivery_date'], $keepStart, $keepEnd)) continue;
            if (!$lines) continue;
            Deliveries::replaceItems($r['id'], $lines);
            Db::exec("UPDATE subscription_deliveries SET status = 'SCHEDULED', payment_status = ?, reason_code = NULL, reason = NULL, updated_at = ? WHERE id = ?", [Deliveries::openPaymentStatus($sub), Db::now(), $r['id']]);
        }
    }

    private static function deliveryOn(string $id, string $date): ?array
    {
        return Db::row('SELECT * FROM subscription_deliveries WHERE subscription_id = ? AND delivery_date = ? FOR UPDATE', [$id, $date]);
    }

    private static function deliveryShape(array $s, string $deliveryId, ?int $now): array
    {
        $d = Db::row('SELECT * FROM subscription_deliveries WHERE id = ?', [$deliveryId]);
        $s = Db::row('SELECT * FROM subscriptions WHERE id = ?', [$s['id']]);
        $slot = self::slotsById([$s['delivery_time_slot_id']])[$s['delivery_time_slot_id']] ?? null;
        return Deliveries::present($d, Deliveries::itemsFor([$deliveryId])[$deliveryId] ?? [], $s, $slot, self::cutoff(), $now);
    }

    /**
     * Stored deliveries between two days plus, for days after the generated
     * window, the ones that will be delivered if nothing changes (projected).
     */
    private static function list(array $s, string $from, string $to, ?string $status, ?int $now): array
    {
        $binds = [$s['id'], $from, $to];
        $filter = '';
        if ($status) { $filter = 'AND status = ?'; $binds[] = $status; }
        $rows = Db::rows("SELECT * FROM subscription_deliveries WHERE subscription_id = ? AND delivery_date BETWEEN ? AND ? $filter ORDER BY delivery_date", $binds);
        $slot = self::slotsById([$s['delivery_time_slot_id']])[$s['delivery_time_slot_id']] ?? null;
        $items = Deliveries::itemsFor(array_column($rows, 'id'));
        $out = array_map(function ($d) use ($items, $s, $slot, $now) {
            return Deliveries::present($d, $items[$d['id']] ?? [], $s, $slot, self::cutoff(), $now);
        }, $rows);
        if ($status === null || $status === 'SCHEDULED') {
            $known = array_column(Db::rows('SELECT delivery_date FROM subscription_deliveries WHERE subscription_id = ? AND delivery_date BETWEEN ? AND ?', [$s['id'], $from, $to]), 'delivery_date');
            $own = self::itemsOf([$s['id']])[$s['id']] ?? [];
            $amount = (float) round(array_sum(array_map(function ($i) { return $i['available'] ? $i['pricePerItem'] * $i['quantity'] : 0; }, $own)));
            $qty = array_sum(array_map(function ($i) { return $i['available'] ? $i['quantity'] : 0; }, $own));
            if (Plans::isPlan($s)) {
                $locked = Plans::lockedLines($s);
                $amount = $locked ? (float) $s['price_per_delivery'] : 0.0;
                $qty = array_sum(array_column($locked, 'quantity'));
            }
            if ($qty > 0) {
                $out = array_merge($out, Deliveries::projected($s, Deliveries::weekdays($s['id']), $from, $to, $known, $amount, $qty, $slot, self::cutoff(), $now));
                usort($out, function ($a, $b) { return strcmp($a['date'], $b['date']); });
            }
        }
        return $out;
    }

    private static function firstActive(array $deliveries): ?array
    {
        foreach ($deliveries as $d) {
            if (in_array($d['status'], ['SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY'], true)) return $d;
        }
        return null;
    }

    /** The next SCHEDULED / CONFIRMED / OUT_FOR_DELIVERY delivery of each subscription, in one query. */
    private static function nextDeliveries(array $ids, ?int $now): array
    {
        if (!$ids) return [];
        $rows = Db::rows(
            "SELECT d.subscription_id, d.delivery_date, d.status, d.total_amount, (SELECT COALESCE(SUM(quantity), 0) FROM subscription_delivery_items i WHERE i.delivery_id = d.id) AS quantity
             FROM subscription_deliveries d
             WHERE d.subscription_id IN " . Db::in($ids) . " AND d.delivery_date >= ? AND d.status IN ('SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY')
             ORDER BY d.delivery_date",
            array_merge(array_values($ids), [Schedule::today($now)])
        );
        $out = [];
        foreach ($rows as $r) {
            if (isset($out[$r['subscription_id']])) continue;
            $out[$r['subscription_id']] = [
                'date' => $r['delivery_date'], 'dayName' => Schedule::dayName($r['delivery_date']), 'status' => $r['status'],
                'quantity' => (int) $r['quantity'], 'amount' => (float) $r['total_amount'],
            ];
        }
        return $out;
    }

    /** Counts and money of every delivery so far. */
    private static function summary(string $id): array
    {
        $rows = Db::rows('SELECT status, payment_status, COUNT(*) AS n, SUM(total_amount) AS amount FROM subscription_deliveries WHERE subscription_id = ? GROUP BY status, payment_status', [$id]);
        $counts = array_fill_keys(['SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY', 'DELIVERED', 'SKIPPED', 'CANCELLED', 'FAILED'], 0);
        $paid = 0.0;
        $due = 0.0;
        foreach ($rows as $r) {
            $counts[$r['status']] += (int) $r['n'];
            if ($r['payment_status'] === 'PAID') $paid += (float) $r['amount'];
            if ($r['payment_status'] === 'PENDING' && in_array($r['status'], ['CONFIRMED', 'OUT_FOR_DELIVERY'], true)) $due += (float) $r['amount'];
        }
        return ['counts' => $counts, 'amountPaid' => round($paid, 2), 'amountDueOnDelivery' => round($due, 2)];
    }

    private static function saveItems(string $id, array $lines): void
    {
        Db::exec('DELETE FROM subscription_items WHERE subscription_id = ?', [$id]);
        $ts = Db::now();
        foreach ($lines as $l) {
            Db::insert('subscription_items', [
                'id' => Deliveries::uuid(),
                'subscription_id' => $id,
                'product_id' => $l['product_id'],
                'price_id' => $l['price_id'],
                'quantity' => $l['quantity'],
                'price_per_item' => round($l['line_total'] / $l['quantity'], 2),
                'created_at' => $ts,
                'updated_at' => $ts,
            ]);
        }
    }

    private static function saveDays(string $id, array $days): void
    {
        Db::exec('DELETE FROM subscription_delivery_days WHERE subscription_id = ?', [$id]);
        foreach ($days as $dow) {
            Db::insert('subscription_delivery_days', ['id' => Deliveries::uuid(), 'subscription_id' => $id, 'day_of_week' => $dow]);
        }
    }

    /** Items of many subscriptions with today's pack details: [subscriptionId => items]. */
    private static function itemsOf(array $ids): array
    {
        if (!$ids) return [];
        $rows = Db::rows('SELECT subscription_id, price_id, quantity FROM subscription_items WHERE subscription_id IN ' . Db::in($ids) . ' ORDER BY created_at, price_id', array_values($ids));
        $packs = Pricing::packs(array_map('intval', array_unique(array_column($rows, 'price_id'))));
        $out = [];
        foreach ($rows as $r) {
            $pack = $packs[(int) $r['price_id']] ?? null;
            $out[$r['subscription_id']][] = $pack ? self::itemShape($pack, (int) $r['quantity']) : [
                'productId' => null, 'priceId' => (int) $r['price_id'], 'name' => null, 'pack' => null, 'imagePath' => null,
                'quantity' => (int) $r['quantity'], 'mrp' => null, 'unitPrice' => null, 'gstPercent' => null, 'pricePerItem' => null,
                'lineTotal' => null, 'available' => false, 'unavailableReason' => 'This product pack was removed',
            ];
        }
        return $out;
    }

    private static function itemShape(array $pack, int $quantity): array
    {
        $line = Pricing::line($pack, $quantity);
        return [
            'productId' => (int) $pack['product_id'],
            'priceId' => (int) $pack['price_id'],
            'name' => $pack['product_name'],
            'pack' => $pack['pack'],
            'imagePath' => $pack['image_path'],
            'quantity' => $quantity,
            'mrp' => $line['mrp'],
            'unitPrice' => $line['unit_price'],
            'gstPercent' => $line['c_gst'] + $line['s_gst'],
            'pricePerItem' => Pricing::pricePerItem($pack),
            'lineTotal' => $line['line_total'],
            'available' => $pack['available'],
            'unavailableReason' => $pack['unavailableReason'],
        ];
    }

    private static function daysOf(array $ids): array
    {
        if (!$ids) return [];
        $out = [];
        foreach (Db::rows('SELECT subscription_id, day_of_week FROM subscription_delivery_days WHERE subscription_id IN ' . Db::in($ids) . ' ORDER BY day_of_week', array_values($ids)) as $r) {
            $out[$r['subscription_id']][] = (int) $r['day_of_week'];
        }
        return $out;
    }

    private static function slotsById(array $ids): array
    {
        $ids = array_values(array_filter($ids));
        if (!$ids) return [];
        $out = [];
        foreach (Db::rows('SELECT * FROM subscription_time_slots WHERE id IN ' . Db::in($ids), $ids) as $r) $out[$r['id']] = self::slotShape($r);
        return $out;
    }

    private static function activeSlot(string $id, ?int $storeId = null): ?array
    {
        $r = Db::row('SELECT * FROM subscription_time_slots WHERE id = ? AND is_active = 1', [$id]);
        if (!$r) return null;
        if ($storeId !== null && !Js::some(self::timeSlots($storeId), function ($s) use ($id) { return $s['id'] === $id; })) return null;
        return self::slotShape($r);
    }

    public static function slotShape(array $r): array
    {
        return [
            'id' => $r['id'],
            'label' => $r['label'],
            'startTime' => substr($r['start_time'], 0, 5),
            'endTime' => substr($r['end_time'], 0, 5),
            'isActive' => (bool) $r['is_active'],
        ];
    }

    private static function ownAddress(int $userId, int $addressId): ?array
    {
        $r = Db::row("SELECT * FROM user_address WHERE id = ? AND user_id = ? AND status = 'ACTIVE'", [$addressId, $userId]);
        return $r ? self::addressShape($r) : null;
    }

    private static function addressShape(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'phone' => $r['phone'],
            'flatApartment' => $r['flat_apartment'],
            'address' => $r['address'],
            'landmark' => $r['landmark'],
            'area' => $r['area'],
            'city' => $r['city'],
            'pincode' => $r['pincode'],
            'type' => $r['type'],
            'isActive' => $r['status'] === 'ACTIVE',
        ];
    }

    private static function storeNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) return [];
        $out = [];
        foreach (Db::rows('SELECT id, name FROM store WHERE id IN ' . Db::in($ids), $ids) as $r) $out[(int) $r['id']] = $r['name'];
        return $out;
    }

    /** One subscription, as lists and details show it. */
    private static function shape(array $s, array $items, array $days, ?array $slot, ?string $storeName): array
    {
        return [
            'id' => $s['id'],
            'status' => $s['status'],
            'startDate' => $s['start_date'],
            'endDate' => $s['end_date'],
            'store' => ['id' => (int) $s['store_id'], 'name' => $storeName],
            'items' => $items,
            'totalQuantity' => array_sum(array_column($items, 'quantity')),
            'perDeliveryAmount' => Plans::isPlan($s) ? (float) $s['price_per_delivery'] : (float) round(array_sum(array_map(function ($i) { return $i['available'] ? $i['pricePerItem'] * $i['quantity'] : 0; }, $items))),
            'scheduleType' => $s['schedule_type'] ?? 'SELECTED_DAYS',
            'planDeliveries' => Plans::isPlan($s) ? (int) $s['plan_deliveries'] : null,
            'planAmount' => Plans::isPlan($s) ? (float) $s['plan_amount'] : null,
            'deliveryDays' => self::weekdayCodes($days),
            'deliveryDayNames' => array_map(function ($d) { return Schedule::DAY_NAMES[$d]; }, $days),
            'timeSlot' => $slot,
            'deliveryAddressId' => (int) $s['delivery_address_id'],
            'paymentMethod' => $s['payment_method'],
            'pause' => $s['pause_start'] !== null ? ['start' => $s['pause_start'], 'end' => $s['pause_end']] : null,
            'acceptedAt' => Db::iso($s['accepted_at'] ?? null),
            'cancelReason' => $s['cancel_reason'],
            'cancelledBy' => $s['cancelled_by'] ?? null,
            'cancelledAt' => Db::iso($s['cancelled_at']),
            'changeCutoff' => self::cutoffText(),
            'createdAt' => Db::iso($s['created_at']),
            'updatedAt' => Db::iso($s['updated_at']),
        ];
    }

    private static function cutoffText(): string
    {
        $t = \DateTime::createFromFormat('H:i', self::cutoff());
        return ($t ? $t->format('g:i A') : self::cutoff()) . ' IST the day before';
    }

    private static function problem(string $field, string $code, string $message): array
    {
        return ['field' => $field, 'code' => $code, 'message' => $message, 'legacy' => "$field $message"];
    }
}
