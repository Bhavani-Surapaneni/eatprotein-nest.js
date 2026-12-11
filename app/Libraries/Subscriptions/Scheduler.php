<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\Db;

/**
 * The subscription scheduler (spark subscriptions:schedule, from cron).
 * Safe to run as often as you like, and twice at once: a MySQL named lock
 * lets one run work at a time, and every step only changes rows that still
 * need it, so a repeated run does nothing new.
 *
 * Each run, in IST:
 *  1. copies order statuses (delivered, cancelled...) back to the deliveries;
 *  2. ends pauses whose end date has passed;
 *  3. tops up each open subscription's rolling window (scheduleDays ahead);
 *  4. turns deliveries past their cutoff into normal orders (tomorrow's after
 *     22:00); a SCHEDULED delivery whose day has already passed is FAILED;
 *  5. marks subscriptions whose end date has passed and that have nothing
 *     left to deliver as COMPLETED;
 *  6. prepaid plans: cancels plans not paid in time (after asking the
 *     gateway once more) and retries refunds that failed.
 */
class Scheduler
{
    private const LOCK = 'eatprotein_subscription_scheduler';

    public static function run(?int $now = null): array
    {
        $got = Db::row('SELECT GET_LOCK(?, 0) AS ok', [self::LOCK]);
        if (!$got || (int) $got['ok'] !== 1) return ['ran' => false, 'message' => 'Another scheduler run is in progress'];
        try {
            $cfg = config('Subscription');
            $today = Schedule::today($now);
            $first = Schedule::firstChangeable((string) $cfg->cutoffTime, $now);
            $report = ['ran' => true, 'today' => $today, 'firstChangeableDate' => $first];
            $report['statusesSynced'] = Deliveries::syncFromOrders();
            $report['pausesEnded'] = Db::exec(
                "UPDATE subscriptions SET status = 'ACTIVE', pause_start = NULL, pause_end = NULL, updated_at = ? WHERE status = 'PAUSED' AND pause_end IS NOT NULL AND pause_end < ?",
                [Db::now(), $today]
            );
            $report['deliveriesGenerated'] = self::generateAll($first, $now);
            $report += self::createOrders($first, (int) $cfg->ordersPerRun, $now);
            $report['subscriptionsCompleted'] = Db::exec(
                "UPDATE subscriptions s SET s.status = 'COMPLETED', s.updated_at = ?
                 WHERE s.status IN ('ACTIVE', 'PAUSED') AND s.end_date < ?
                   AND NOT EXISTS (SELECT 1 FROM subscription_deliveries d WHERE d.subscription_id = s.id AND d.status IN ('SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY'))",
                [Db::now(), $today]
            );
            $report += Plans::expirePending($now);
            $report['refundsCompleted'] = Plans::retryRefunds();
            return $report;
        } finally {
            Db::row('SELECT RELEASE_LOCK(?) AS ok', [self::LOCK]);
        }
    }

    /** Tops up the rolling window of every open subscription, 200 at a time. */
    private static function generateAll(string $first, ?int $now): int
    {
        $created = 0;
        $after = '';
        do {
            $ids = array_column(Db::rows(
                "SELECT id FROM subscriptions WHERE status IN ('ACTIVE', 'PAUSED') AND (end_date >= ? OR plan_deliveries IS NOT NULL) AND id > ? ORDER BY id LIMIT 200",
                [$first, $after]
            ), 'id');
            foreach ($ids as $id) {
                try {
                    $created += Db::transaction(function () use ($id, $now) {
                        Db::row('SELECT id FROM subscriptions WHERE id = ? FOR UPDATE', [$id]);
                        return Subscriptions::generateWindow($id, $now);
                    });
                } catch (\Throwable $e) {
                    log_message('error', "Subscription scheduler: generating $id failed: " . get_class($e) . ': ' . $e->getMessage());
                }
            }
            $after = $ids ? end($ids) : $after;
        } while (count($ids) === 200);
        return $created;
    }

    /** Orders for deliveries whose cutoff has passed (each in its own transaction). */
    private static function createOrders(string $first, int $limit, ?int $now): array
    {
        $out = ['ordersCreated' => 0, 'deliveriesFailed' => 0, 'deliveriesCancelled' => 0, 'failures' => []];
        $ids = array_column(Db::rows(
            "SELECT id FROM subscription_deliveries WHERE status = 'SCHEDULED' AND order_id IS NULL AND delivery_date < ? ORDER BY delivery_date, id LIMIT ?",
            [$first, max(1, $limit)]
        ), 'id');
        foreach ($ids as $id) {
            try {
                $r = Orders::createFor($id, $now);
            } catch (\Throwable $e) {
                log_message('error', "Subscription scheduler: order for delivery $id failed: " . get_class($e) . ': ' . $e->getMessage());
                $out['failures'][] = ['deliveryId' => $id, 'reasonCode' => 'ERROR'];
                continue;
            }
            if ($r['result'] === 'CREATED') $out['ordersCreated']++;
            elseif ($r['result'] === 'FAILED') { $out['deliveriesFailed']++; $out['failures'][] = ['deliveryId' => $id, 'reasonCode' => $r['reasonCode']]; }
            elseif ($r['result'] === 'CANCELLED') $out['deliveriesCancelled']++;
        }
        return $out;
    }
}
