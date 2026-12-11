<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Db;

/**
 * The store's side of a subscription. After the customer pays, the plan waits
 * in PENDING_ACCEPTANCE; the store accepts it (ACTIVE: deliveries are planned
 * and the customer is told) or rejects it (CANCELLED: full refund, the customer
 * is told). No delivery is planned or turned into an order before it is accepted.
 */
class StoreSubscriptions
{
    /** The store must exist (404 otherwise). */
    public static function assertStore(int $storeId): void
    {
        if (!Db::row('SELECT id FROM store WHERE id = ?', [$storeId])) throw ApiError::notFound('No store with this storeId');
    }

    /** Counts per status, for the store app's home screen. */
    public static function counts(int $storeId): array
    {
        $out = ['PENDING_ACCEPTANCE' => 0, 'ACTIVE' => 0, 'PAUSED' => 0, 'COMPLETED' => 0, 'CANCELLED' => 0];
        foreach (Db::rows("SELECT status, COUNT(*) AS n FROM subscriptions WHERE store_id = ? AND status <> 'PENDING_PAYMENT' GROUP BY status", [$storeId]) as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return ['waitingForAcceptance' => $out['PENDING_ACCEPTANCE'], 'byStatus' => $out];
    }

    /**
     * PATCH /subscriptions/store/:id/accept — the plan starts. The first
     * delivery is the planned start, or the first day still open for changes
     * if that has passed while waiting, so the customer gets every paid delivery.
     */
    public static function accept(int $storeId, string $id, ?int $now = null): array
    {
        Db::transaction(function () use ($storeId, $id, $now) {
            $s = self::waiting($storeId, $id);
            $first = Schedule::firstChangeable((string) config('Subscription')->cutoffTime, $now);
            $start = max($s['start_date'], $first);
            $ts = Db::now();
            Db::exec(
                "UPDATE subscriptions SET status = 'ACTIVE', start_date = ?, end_date = GREATEST(end_date, ?), accepted_at = ?, updated_at = ? WHERE id = ?",
                [$start, $start, $ts, $ts, $id]
            );
            Subscriptions::generateWindow($id, $now);
        });
        $out = Subscriptions::storeDetails($storeId, $id, $now);
        // The first delivery after planning (holidays and the schedule can move it).
        $sub = Db::row('SELECT * FROM subscriptions WHERE id = ?', [$id]);
        $sub['start_date'] = $out['nextDelivery']['date'] ?? $sub['start_date'];
        Notifier::subscriptionAccepted($sub);
        return $out;
    }

    /** PATCH /subscriptions/store/:id/reject { reason? } — cancelled with a full refund. */
    public static function reject(int $storeId, string $id, ?string $reason, ?int $now = null): array
    {
        $refundPayment = Db::transaction(function () use ($storeId, $id, $reason) {
            $s = self::waiting($storeId, $id);
            $ts = Db::now();
            Db::exec(
                "UPDATE subscriptions SET status = 'CANCELLED', cancel_reason = ?, cancelled_by = 'STORE', cancelled_at = ?, updated_at = ? WHERE id = ?",
                [$reason ?? 'Not accepted by the store', $ts, $ts, $id]
            );
            // Nothing was delivered, so the whole plan is refunded.
            return Plans::scheduleRefund($s);
        });
        if ($refundPayment) Plans::processRefund($refundPayment);
        Notifier::subscriptionRejected(Db::row('SELECT * FROM subscriptions WHERE id = ?', [$id]), $reason);
        return Subscriptions::storeDetails($storeId, $id, $now);
    }

    /** The store's subscription, locked, that is waiting for acceptance (404 / 409 otherwise). */
    private static function waiting(int $storeId, string $id): array
    {
        $s = Db::row('SELECT * FROM subscriptions WHERE id = ? AND store_id = ? FOR UPDATE', [$id, $storeId]);
        if (!$s || $s['status'] === 'PENDING_PAYMENT') throw ApiError::notFound('Subscription not found');
        if ($s['status'] !== 'PENDING_ACCEPTANCE') {
            $what = ['ACTIVE' => 'already accepted', 'PAUSED' => 'already accepted', 'CANCELLED' => 'cancelled', 'COMPLETED' => 'completed'][$s['status']] ?? strtolower($s['status']);
            throw ApiError::conflict("This subscription is $what", 'NOT_WAITING');
        }
        return $s;
    }
}
