<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Db;

/**
 * Staff side of the subscription module: time slots, holidays, and the
 * day's delivery list per store (each delivery is also a normal order that
 * the store and delivery apps already show).
 */
class SubscriptionAdmin
{
    public static function timeSlots(): array
    {
        return array_map([Subscriptions::class, 'slotShape'], Db::rows('SELECT * FROM subscription_time_slots ORDER BY sort_order, start_time'));
    }

    public static function createTimeSlot(array $dto): array
    {
        $id = Deliveries::uuid();
        $ts = Db::now();
        try {
            Db::insert('subscription_time_slots', [
                'id' => $id, 'label' => $dto['label'], 'start_time' => $dto['startTime'] . ':00', 'end_time' => $dto['endTime'] . ':00',
                'is_active' => array_key_exists('isActive', $dto) ? (int) $dto['isActive'] : 1, 'sort_order' => $dto['sortOrder'] ?? 0,
                'created_at' => $ts, 'updated_at' => $ts,
            ]);
        } catch (\Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate') !== false) throw ApiError::conflict('A slot with these times already exists', 'DUPLICATE');
            throw $e;
        }
        return Subscriptions::slotShape(Db::row('SELECT * FROM subscription_time_slots WHERE id = ?', [$id]));
    }

    /** Turning a slot off keeps existing subscriptions on it; new ones can't choose it. */
    public static function updateTimeSlot(string $id, array $dto): array
    {
        $r = Db::row('SELECT * FROM subscription_time_slots WHERE id = ?', [$id]);
        if (!$r) throw ApiError::notFound('Time slot not found');
        $start = isset($dto['startTime']) ? $dto['startTime'] . ':00' : $r['start_time'];
        $end = isset($dto['endTime']) ? $dto['endTime'] . ':00' : $r['end_time'];
        if ($end <= $start) throw ApiError::field('endTime', 'INVALID_RANGE', 'must be after startTime');
        $set = ['start_time' => $start, 'end_time' => $end, 'updated_at' => Db::now()];
        if (isset($dto['label'])) $set['label'] = $dto['label'];
        if (array_key_exists('isActive', $dto)) $set['is_active'] = (int) $dto['isActive'];
        if (isset($dto['sortOrder'])) $set['sort_order'] = $dto['sortOrder'];
        try {
            Db::conn()->table('subscription_time_slots')->where('id', $id)->update($set);
        } catch (\Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate') !== false) throw ApiError::conflict('A slot with these times already exists', 'DUPLICATE');
            throw $e;
        }
        return Subscriptions::slotShape(Db::row('SELECT * FROM subscription_time_slots WHERE id = ?', [$id]));
    }

    public static function holidays(string $from): array
    {
        return array_map(function ($r) {
            return ['id' => $r['id'], 'date' => $r['holiday_date'], 'storeId' => (int) $r['store_id'], 'reason' => $r['reason']];
        }, Db::rows('SELECT * FROM subscription_holidays WHERE holiday_date >= ? ORDER BY holiday_date, store_id', [$from]));
    }

    /**
     * Adds a holiday. Deliveries planned that day that can still change are
     * skipped (reason HOLIDAY), so nobody pays for them; ordered ones stay.
     */
    public static function addHoliday(array $dto): array
    {
        $cutoff = (string) config('Subscription')->cutoffTime;
        if (!Schedule::isChangeable($dto['date'], $cutoff)) {
            throw ApiError::conflict('Orders for ' . $dto['date'] . ' are already created; add the holiday before ' . Schedule::deadline($dto['date'], $cutoff), 'CUTOFF_PASSED');
        }
        $id = Deliveries::uuid();
        $skipped = Db::transaction(function () use ($dto, $id) {
            try {
                Db::insert('subscription_holidays', ['id' => $id, 'holiday_date' => $dto['date'], 'store_id' => $dto['storeId'], 'reason' => $dto['reason'], 'created_at' => Db::now()]);
            } catch (\Throwable $e) {
                if (stripos($e->getMessage(), 'Duplicate') !== false) throw ApiError::conflict('This holiday is already added', 'DUPLICATE');
                throw $e;
            }
            $binds = [$dto['reason'] ?: null, Db::now(), $dto['date']];
            $store = '';
            if ($dto['storeId'] > 0) { $store = 'AND s.store_id = ?'; $binds[] = $dto['storeId']; }
            $n = Db::exec(
                "UPDATE subscription_deliveries d JOIN subscriptions s ON s.id = d.subscription_id
                 SET d.status = 'SKIPPED', d.payment_status = 'NOT_REQUIRED', d.reason_code = 'HOLIDAY', d.reason = ?, d.updated_at = ?
                 WHERE d.delivery_date = ? AND d.status = 'SCHEDULED' AND d.order_id IS NULL $store",
                $binds
            );
            self::refreshPlans((int) $dto['storeId']); // prepaid plans: the holiday's delivery moves to the end
            return $n;
        });
        return ['id' => $id, 'date' => $dto['date'], 'storeId' => $dto['storeId'], 'reason' => $dto['reason'], 'deliveriesSkipped' => $skipped];
    }

    /** Removes a holiday; its skipped deliveries are put back while they can still change. */
    public static function removeHoliday(string $id): array
    {
        $h = Db::row('SELECT * FROM subscription_holidays WHERE id = ?', [$id]);
        if (!$h) throw ApiError::notFound('Holiday not found');
        $cutoff = (string) config('Subscription')->cutoffTime;
        $restored = 0;
        Db::transaction(function () use ($h, $cutoff, &$restored) {
            Db::exec('DELETE FROM subscription_holidays WHERE id = ?', [$h['id']]);
            if (!Schedule::isChangeable($h['holiday_date'], $cutoff)) return;
            $binds = [$h['holiday_date']];
            $store = '';
            if ((int) $h['store_id'] > 0) { $store = 'AND s.store_id = ?'; $binds[] = (int) $h['store_id']; }
            $rows = Db::rows(
                "SELECT d.id, d.subscription_id, s.pause_start, s.pause_end FROM subscription_deliveries d JOIN subscriptions s ON s.id = d.subscription_id
                 WHERE d.delivery_date = ? AND d.status = 'SKIPPED' AND d.reason_code = 'HOLIDAY' AND s.status IN ('ACTIVE', 'PAUSED') $store",
                $binds
            );
            foreach ($rows as $r) {
                // Still a holiday for every store, or inside a pause: leave it skipped.
                if (Deliveries::holidays((int) Db::row('SELECT store_id FROM subscriptions WHERE id = ?', [$r['subscription_id']])['store_id'], $h['holiday_date'], $h['holiday_date'])) continue;
                if (Schedule::inPause($h['holiday_date'], $r['pause_start'], $r['pause_end'])) continue;
                $sub = Db::row('SELECT * FROM subscriptions WHERE id = ?', [$r['subscription_id']]);
                $lines = Plans::isPlan($sub) ? Plans::lockedLines($sub) : Deliveries::currentLines($r['subscription_id']);
                if (!$lines) continue;
                Deliveries::replaceItems($r['id'], $lines);
                $restored += Db::exec("UPDATE subscription_deliveries SET status = 'SCHEDULED', payment_status = ?, reason_code = NULL, reason = NULL, updated_at = ? WHERE id = ?", [Deliveries::openPaymentStatus($sub), Db::now(), $r['id']]);
            }
            self::refreshPlans((int) $h['store_id']); // prepaid plans: the end moves back
        });
        return ['id' => $h['id'], 'deleted' => true, 'deliveriesRestored' => $restored];
    }

    /** Re-plans the open prepaid plans of a store (0 = every store) after a holiday change. */
    private static function refreshPlans(int $storeId): void
    {
        $binds = [];
        $store = '';
        if ($storeId > 0) { $store = 'AND store_id = ?'; $binds[] = $storeId; }
        foreach (array_column(Db::rows("SELECT id FROM subscriptions WHERE plan_deliveries IS NOT NULL AND status IN ('ACTIVE', 'PAUSED') $store", $binds), 'id') as $id) {
            Subscriptions::generateWindow($id);
        }
    }

    /** The deliveries of one day, per store: what to pack, where to go, how much COD to collect. */
    public static function deliveries(array $q): array
    {
        Deliveries::syncFromOrders();
        $where = 'WHERE d.delivery_date = ?';
        $binds = [$q['date']];
        if ($q['storeId']) { $where .= ' AND s.store_id = ?'; $binds[] = $q['storeId']; }
        if ($q['status']) { $where .= ' AND d.status = ?'; $binds[] = $q['status']; }
        $from = "FROM subscription_deliveries d JOIN subscriptions s ON s.id = d.subscription_id
                 LEFT JOIN user u ON u.id = s.user_id
                 LEFT JOIN user_address a ON a.id = s.delivery_address_id
                 LEFT JOIN subscription_time_slots t ON t.id = s.delivery_time_slot_id
                 LEFT JOIN store st ON st.id = s.store_id $where";
        $total = (int) Db::row("SELECT COUNT(*) AS n $from", $binds)['n'];
        $totals = Db::row("SELECT COALESCE(SUM(CASE WHEN s.payment_method = 'COD' AND d.payment_status = 'PENDING' AND d.status IN ('CONFIRMED', 'OUT_FOR_DELIVERY') THEN d.total_amount END), 0) AS cod_to_collect,
                                  COALESCE(SUM(CASE WHEN s.payment_method = 'COD' AND d.payment_status = 'PAID' THEN d.total_amount END), 0) AS cod_collected $from", $binds);
        $rows = Db::rows(
            "SELECT d.*, s.user_id, s.store_id, s.payment_method, s.status AS subscription_status, u.name AS customer_name, u.phone AS customer_phone,
                    a.flat_apartment, a.address, a.landmark, a.latitude, a.longitude, t.label AS slot_label, t.start_time, st.name AS store_name
             $from ORDER BY t.start_time, st.name, d.id LIMIT ? OFFSET ?",
            array_merge($binds, [$q['limit'], ($q['page'] - 1) * $q['limit']])
        );
        $items = Deliveries::itemsFor(array_column($rows, 'id'));
        return [
            'date' => $q['date'],
            'codToCollect' => (float) $totals['cod_to_collect'],
            'codCollected' => (float) $totals['cod_collected'],
            'items' => array_map(function ($r) use ($items) {
                return [
                    'deliveryId' => $r['id'],
                    'subscriptionId' => $r['subscription_id'],
                    'orderId' => $r['order_id'] !== null ? (int) $r['order_id'] : null,
                    'status' => $r['status'],
                    'paymentMethod' => $r['payment_method'],
                    'paymentStatus' => $r['payment_status'],
                    'amount' => (float) $r['total_amount'],
                    'reason' => Deliveries::reasonText($r['reason_code'], $r['reason']),
                    'store' => ['id' => (int) $r['store_id'], 'name' => $r['store_name']],
                    'timeSlot' => $r['slot_label'],
                    'customer' => ['id' => (int) $r['user_id'], 'name' => $r['customer_name'], 'phone' => $r['customer_phone']],
                    'address' => ['flatApartment' => $r['flat_apartment'], 'address' => $r['address'], 'landmark' => $r['landmark'], 'latitude' => $r['latitude'] !== null ? (float) $r['latitude'] : null, 'longitude' => $r['longitude'] !== null ? (float) $r['longitude'] : null],
                    'items' => $items[$r['id']] ?? [],
                ];
            }, $rows),
            'page' => $q['page'],
            'limit' => $q['limit'],
            'total' => $total,
            'totalPages' => (int) ceil($total / $q['limit']),
        ];
    }
}
