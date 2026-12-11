<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Db;

/**
 * Prepaid plans: a subscription of N deliveries, paid upfront online.
 *
 *  - The plan is PENDING_PAYMENT until the payment is confirmed with the
 *    gateway; only then it becomes ACTIVE and deliveries are planned.
 *  - Every paid delivery arrives: a day that is skipped, paused, a holiday or
 *    not delivered by the store does not count, so the plan's end date moves
 *    to the date of the N-th delivery that does (refreshEnd).
 *  - Prices are frozen at purchase (locked_lines); each day's order is
 *    created as already paid online.
 *  - Cancelling refunds the deliveries not yet made to the original payment
 *    method; a failed refund is retried by the scheduler.
 */
class Plans
{
    /** Delivery statuses that use up one paid delivery. */
    public const COUNTING = ['SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY', 'DELIVERED'];

    /** How far ahead an end date is looked for (an open-ended pause stops here). */
    private const HORIZON_DAYS = 1100;

    public static function isPlan(array $sub): bool
    {
        return isset($sub['plan_deliveries']) && $sub['plan_deliveries'] !== null;
    }

    /** Alternate-day plans count every second day from the start date. */
    public static function alternateFrom(array $sub): ?string
    {
        return ($sub['schedule_type'] ?? '') === 'ALTERNATE_DAYS' ? $sub['start_date'] : null;
    }

    /** Whether a delivery row uses up a paid delivery (a cancelled order refunded by the legacy cancel counts as used). */
    public static function counts(array $row): bool
    {
        return in_array($row['status'], self::COUNTING, true) || ($row['status'] === 'CANCELLED' && $row['payment_status'] === 'REFUNDED');
    }

    /**
     * The first $n delivery dates from $from: the plan's days, leaving out
     * $holidays. Pure: used by preview and create.
     * @return string[]
     */
    public static function firstDates(string $from, array $weekdays, ?string $alternateFrom, int $n, array $holidays): array
    {
        $out = [];
        $skip = array_flip($holidays);
        $last = Schedule::addDays($from, self::HORIZON_DAYS);
        for ($d = $from; $d <= $last && count($out) < $n; $d = Schedule::addDays($d, 1)) {
            if (Schedule::isPlanDay($d, $weekdays, $alternateFrom) && !isset($skip[$d])) $out[] = $d;
        }
        return $out;
    }

    /**
     * Sets the plan's end date to the date of its N-th paid delivery: stored
     * rows that count, plus plan days from the first changeable day that have
     * no row yet. Days before that with no row were never delivered and don't
     * count. Returns the end date.
     */
    public static function refreshEnd(string $subscriptionId, ?int $now = null): ?string
    {
        $s = Db::row('SELECT * FROM subscriptions WHERE id = ?', [$subscriptionId]);
        if (!$s || !self::isPlan($s) || in_array($s['status'], ['CANCELLED', 'COMPLETED'], true)) return $s['end_date'] ?? null;
        $first = Schedule::firstChangeable((string) config('Subscription')->cutoffTime, $now);
        $rows = [];
        foreach (Db::rows('SELECT delivery_date, status, payment_status FROM subscription_deliveries WHERE subscription_id = ?', [$subscriptionId]) as $r) $rows[$r['delivery_date']] = $r;
        $weekdays = Deliveries::weekdays($subscriptionId);
        $alt = self::alternateFrom($s);
        $horizon = Schedule::addDays($s['start_date'], self::HORIZON_DAYS);
        $holidays = array_flip(Deliveries::holidays((int) $s['store_id'], $s['start_date'], $horizon));
        $n = (int) $s['plan_deliveries'];
        $count = 0;
        $end = $horizon;
        for ($d = $s['start_date']; $d <= $horizon; $d = Schedule::addDays($d, 1)) {
            if (isset($rows[$d])) {
                if (self::counts($rows[$d])) $count++;
            } elseif ($d >= $first && Schedule::isPlanDay($d, $weekdays, $alt) && !isset($holidays[$d]) && !Schedule::inPause($d, $s['pause_start'], $s['pause_end'])) {
                $count++;
            }
            if ($count >= $n) { $end = $d; break; }
        }
        if ($end !== $s['end_date']) Db::exec('UPDATE subscriptions SET end_date = ?, updated_at = ? WHERE id = ?', [$end, Db::now(), $subscriptionId]);
        return $end;
    }

    /**
     * Price lines frozen at purchase, for the packs still sold. A plan whose
     * pack is no longer sold gets no lines, so no new days are planned.
     */
    public static function lockedLines(array $sub): array
    {
        $locked = json_decode((string) $sub['locked_lines'], true) ?: [];
        $packs = Pricing::packs(array_map('intval', array_column($locked, 'price_id')));
        $out = [];
        foreach ($locked as $l) {
            $pack = $packs[(int) $l['price_id']] ?? null;
            if (!$pack || !$pack['sellable']) return [];
            $out[] = $l;
        }
        return $out;
    }

    /** What the plan has used and has left. */
    public static function usage(array $sub): array
    {
        $used = (int) Db::row(
            "SELECT COUNT(*) AS n FROM subscription_deliveries WHERE subscription_id = ?
             AND (status IN ('CONFIRMED', 'OUT_FOR_DELIVERY', 'DELIVERED') OR (status = 'CANCELLED' AND payment_status = 'REFUNDED'))",
            [$sub['id']]
        )['n'];
        $delivered = (int) Db::row("SELECT COUNT(*) AS n FROM subscription_deliveries WHERE subscription_id = ? AND status = 'DELIVERED'", [$sub['id']])['n'];
        $n = (int) $sub['plan_deliveries'];
        return ['planDeliveries' => $n, 'deliveriesDelivered' => $delivered, 'deliveriesUsed' => $used, 'deliveriesLeft' => max(0, $n - $used)];
    }

    /** The plan and its payment, for the subscription's details. */
    public static function info(array $sub): array
    {
        $p = Db::row("SELECT * FROM subscription_payments WHERE subscription_id = ? AND kind = 'PLAN' ORDER BY created_at DESC LIMIT 1", [$sub['id']]);
        return self::usage($sub) + [
            'pricePerDelivery' => (float) $sub['price_per_delivery'],
            'planAmount' => (float) $sub['plan_amount'],
            'payment' => $p ? self::paymentShape($p) : null,
        ];
    }

    public static function paymentShape(array $p): array
    {
        return [
            'status' => $p['status'],
            'amount' => (float) $p['amount'],
            'razorpayOrderId' => $p['gateway_order_id'],
            'razorpayPaymentId' => $p['gateway_payment_id'],
            'paidAt' => Db::iso($p['paid_at']),
            'refund' => $p['refund_status'] === null ? null : [
                'status' => $p['refund_status'],
                'amountRefunded' => (float) $p['refunded_amount'],
                'amountPending' => (float) $p['refund_due'],
                'razorpayRefundId' => $p['gateway_refund_id'],
            ],
        ];
    }

    // ---------------------------------------------------------------- paying

    /** A new gateway order for a plan (called before the subscription is saved). */
    public static function newOrder(string $subscriptionId, int $userId, float $amount, string $description): array
    {
        return Gateway::createOrder((int) round($amount * 100), $subscriptionId, ['subscription_id' => $subscriptionId, 'user_id' => (string) $userId, 'plan' => mb_substr($description, 0, 200)]);
    }

    public static function savePayment(string $subscriptionId, array $order, float $amount): void
    {
        $ts = Db::now();
        Db::insert('subscription_payments', [
            'id' => Deliveries::uuid(), 'subscription_id' => $subscriptionId, 'kind' => 'PLAN', 'gateway' => 'RAZORPAY',
            'gateway_order_id' => $order['id'], 'amount' => $amount, 'currency' => 'INR', 'status' => 'CREATED',
            'created_at' => $ts, 'updated_at' => $ts,
        ]);
    }

    /** What the app passes to the Razorpay checkout. */
    public static function checkout(array $sub, array $payment): array
    {
        return [
            'razorpayOrderId' => $payment['gateway_order_id'],
            'keyId' => Gateway::keyId(),
            'amount' => (int) round((float) $payment['amount'] * 100),
            'amountRupees' => (float) $payment['amount'],
            'currency' => $payment['currency'],
            'name' => (string) config('Subscription')->merchantName,
            'description' => (int) $sub['plan_deliveries'] . ' deliveries subscription',
        ];
    }

    /**
     * The checkout of a plan still waiting for payment (the same gateway order
     * while it is unpaid); GET /subscriptions/:id returns it as `checkout`.
     */
    public static function pendingCheckout(int $userId, string $id): array
    {
        $s = Db::row('SELECT * FROM subscriptions WHERE id = ? AND user_id = ?', [$id, $userId]);
        if (!$s || !self::isPlan($s)) throw ApiError::notFound('Subscription not found');
        if ($s['status'] !== 'PENDING_PAYMENT') throw ApiError::conflict($s['status'] === 'CANCELLED' ? 'This subscription was cancelled' : 'This subscription is already paid', $s['status'] === 'CANCELLED' ? 'SUBSCRIPTION_CLOSED' : 'ALREADY_PAID');
        $p = Db::row("SELECT * FROM subscription_payments WHERE subscription_id = ? AND kind = 'PLAN' AND status = 'CREATED' ORDER BY created_at DESC LIMIT 1", [$id]);
        if (!$p) {
            $order = self::newOrder($id, $userId, (float) $s['plan_amount'], (int) $s['plan_deliveries'] . ' deliveries');
            self::savePayment($id, $order, (float) $s['plan_amount']);
            $p = Db::row('SELECT * FROM subscription_payments WHERE gateway_order_id = ?', [$order['id']]);
        }
        return self::checkout($s, $p);
    }

    /**
     * POST /subscriptions/:id/payment/confirm — checks the payment with the
     * gateway and activates the plan. Safe to call again (returns the same
     * result). Without payment ids it asks the gateway whether the order was
     * paid (for an app that closed before confirming).
     */
    public static function confirm(int $userId, string $id, array $dto, ?int $now = null): void
    {
        $s = Db::row('SELECT * FROM subscriptions WHERE id = ? AND user_id = ?', [$id, $userId]);
        if (!$s || !self::isPlan($s)) throw ApiError::notFound('Subscription not found');
        $p = $dto['razorpayOrderId'] !== null
            ? Db::row("SELECT * FROM subscription_payments WHERE subscription_id = ? AND gateway_order_id = ?", [$id, $dto['razorpayOrderId']])
            : Db::row("SELECT * FROM subscription_payments WHERE subscription_id = ? AND kind = 'PLAN' ORDER BY (status = 'PAID') DESC, created_at DESC LIMIT 1", [$id]);
        if (!$p) throw ApiError::validation([['field' => 'razorpayOrderId', 'code' => 'NOT_FOUND', 'message' => 'This payment does not belong to this subscription.', 'legacy' => 'razorpayOrderId not found']]);
        if ($p['status'] === 'PAID') return; // already confirmed

        if ($dto['razorpayPaymentId'] !== null && !Gateway::signatureOk($p['gateway_order_id'], $dto['razorpayPaymentId'], $dto['razorpaySignature'])) {
            throw ApiError::badRequest('The payment could not be verified', null, 'PAYMENT_NOT_VERIFIED');
        }
        if ($dto['razorpayPaymentId'] === null && Gateway::isFake()) throw ApiError::conflict('We have not received the payment yet', 'PAYMENT_NOT_COMPLETED');
        $paid = Gateway::paidPayment($p['gateway_order_id'], $dto['razorpayPaymentId'], (int) round((float) $p['amount'] * 100));
        if (!$paid) throw ApiError::conflict('We have not received the payment yet. If money was taken, it will be confirmed automatically.', 'PAYMENT_NOT_COMPLETED');
        $refund = self::markPaid($p['id'], $paid['id'], $now);
        if ($refund) self::processRefund($p['id']);
    }

    /**
     * Records a confirmed payment. The plan then waits for the store to accept
     * it (PENDING_ACCEPTANCE) and the store is notified; deliveries are planned
     * only once it is accepted (StoreSubscriptions::accept). A plan that was
     * cancelled meanwhile (not paid in time) is refunded in full instead.
     * Returns true when a refund is due.
     */
    public static function markPaid(string $paymentRowId, string $gatewayPaymentId, ?int $now = null): bool
    {
        $result = Db::transaction(function () use ($paymentRowId, $gatewayPaymentId) {
            $p = Db::row('SELECT * FROM subscription_payments WHERE id = ? FOR UPDATE', [$paymentRowId]);
            if (!$p || $p['status'] === 'PAID') return null;
            $s = Db::row('SELECT * FROM subscriptions WHERE id = ? FOR UPDATE', [$p['subscription_id']]);
            $ts = Db::now();
            $other = Db::row("SELECT id FROM subscription_payments WHERE subscription_id = ? AND status = 'PAID' AND id <> ?", [$s['id'], $paymentRowId]);
            $refundAll = $s['status'] !== 'PENDING_PAYMENT' || $other !== null;
            Db::exec(
                "UPDATE subscription_payments SET status = 'PAID', gateway_payment_id = ?, paid_at = ?, updated_at = ?,
                 refund_due = ?, refund_status = ? WHERE id = ?",
                [$gatewayPaymentId, $ts, $ts, $refundAll ? $p['amount'] : 0, $refundAll ? 'PENDING' : null, $paymentRowId]
            );
            if ($refundAll) return 'REFUND';
            Db::exec("UPDATE subscriptions SET status = 'PENDING_ACCEPTANCE', updated_at = ? WHERE id = ?", [$ts, $s['id']]);
            return $s['id'];
        });
        if ($result === null || $result === 'REFUND') return $result === 'REFUND';
        Notifier::subscriptionRequest(Db::row('SELECT * FROM subscriptions WHERE id = ?', [$result]));
        return false;
    }

    // ---------------------------------------------------------------- refunds

    /**
     * Inside a cancel: adds the deliveries not yet made to the plan payment's
     * refund. Returns the payment row id to refund, or null.
     */
    public static function scheduleRefund(array $sub): ?string
    {
        $p = Db::row("SELECT * FROM subscription_payments WHERE subscription_id = ? AND kind = 'PLAN' AND status = 'PAID' FOR UPDATE", [$sub['id']]);
        if (!$p) return null;
        $left = self::usage($sub)['deliveriesLeft'];
        $due = min(round($left * (float) $sub['price_per_delivery'], 2), round((float) $p['amount'] - (float) $p['refunded_amount'] - (float) $p['refund_due'], 2));
        if ($due <= 0) return null;
        Db::exec("UPDATE subscription_payments SET refund_due = refund_due + ?, refund_status = 'PENDING', updated_at = ? WHERE id = ?", [$due, Db::now(), $p['id']]);
        return $p['id'];
    }

    /**
     * Sends the pending refund of one payment to the gateway. One process at a
     * time per payment (named lock), so a refund is never sent twice.
     */
    public static function processRefund(string $paymentRowId): void
    {
        $lock = 'eatprotein_sub_refund_' . $paymentRowId;
        $got = Db::row('SELECT GET_LOCK(?, 5) AS ok', [$lock]);
        if (!$got || (int) $got['ok'] !== 1) return;
        try {
            $p = Db::row('SELECT * FROM subscription_payments WHERE id = ?', [$paymentRowId]);
            if (!$p || (float) $p['refund_due'] <= 0 || !in_array($p['refund_status'], ['PENDING', 'FAILED'], true) || !$p['gateway_payment_id']) return;
            $due = (float) $p['refund_due'];
            try {
                $r = Gateway::refund($p['gateway_payment_id'], (int) round($due * 100), ['subscription_id' => $p['subscription_id']]);
            } catch (\Throwable $e) {
                Db::exec("UPDATE subscription_payments SET refund_status = 'FAILED', refund_attempts = refund_attempts + 1, last_error = ?, updated_at = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 250), Db::now(), $paymentRowId]);
                return;
            }
            Db::exec(
                "UPDATE subscription_payments SET refunded_amount = refunded_amount + ?, refund_due = refund_due - ?, refund_status = 'DONE',
                 gateway_refund_id = ?, refund_attempts = refund_attempts + 1, last_error = NULL, updated_at = ? WHERE id = ?",
                [$due, $due, $r['id'], Db::now(), $paymentRowId]
            );
        } finally {
            Db::row('SELECT RELEASE_LOCK(?) AS ok', [$lock]);
        }
    }

    /** Scheduler: retries refunds that are pending or failed. */
    public static function retryRefunds(): int
    {
        $max = (int) config('Subscription')->refundAttempts;
        $ids = array_column(Db::rows("SELECT id FROM subscription_payments WHERE refund_status IN ('PENDING', 'FAILED') AND refund_due > 0 AND refund_attempts < ? LIMIT 100", [$max]), 'id');
        $done = 0;
        foreach ($ids as $id) {
            self::processRefund($id);
            if (Db::row("SELECT refund_status FROM subscription_payments WHERE id = ?", [$id])['refund_status'] === 'DONE') $done++;
        }
        return $done;
    }

    /**
     * Scheduler: plans not paid within the payment window. Each is checked
     * with the gateway once more; a paid one is activated, the rest cancelled.
     */
    public static function expirePending(?int $now = null): array
    {
        $hours = max(1, (int) config('Subscription')->paymentWindowHours);
        $before = gmdate('Y-m-d H:i:s', ($now ?? time()) - $hours * 3600);
        $out = ['paymentsActivated' => 0, 'unpaidCancelled' => 0];
        foreach (Db::rows("SELECT * FROM subscriptions WHERE status = 'PENDING_PAYMENT' AND created_at < ? LIMIT 200", [$before]) as $s) {
            $paidNow = false;
            if (!Gateway::isFake()) {
                foreach (Db::rows("SELECT * FROM subscription_payments WHERE subscription_id = ? AND status = 'CREATED'", [$s['id']]) as $p) {
                    try {
                        $paid = Gateway::paidPayment($p['gateway_order_id'], null, (int) round((float) $p['amount'] * 100));
                    } catch (\Throwable $e) {
                        $paid = null;
                        $paidNow = null; // gateway down: try again next run
                    }
                    if ($paid) { self::markPaid($p['id'], $paid['id'], $now); $paidNow = true; break; }
                }
            }
            if ($paidNow === true) { $out['paymentsActivated']++; continue; }
            if ($paidNow === null) continue;
            $ts = Db::now();
            $out['unpaidCancelled'] += Db::exec(
                "UPDATE subscriptions SET status = 'CANCELLED', cancel_reason = 'Payment not completed', cancelled_by = 'SYSTEM', cancelled_at = ?, updated_at = ? WHERE id = ? AND status = 'PENDING_PAYMENT'",
                [$ts, $ts, $s['id']]
            );
        }
        return $out;
    }
}
