<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\Db;

/**
 * Delivery rows of subscriptions: generating the rolling schedule, keeping
 * each delivery's items and prices, reading them back, and copying the status
 * of the normal order a delivery became.
 *
 * Generation is idempotent: the unique key (subscription_id, delivery_date)
 * plus INSERT IGNORE means running it any number of times never creates a
 * second delivery for a date, and an existing row (skipped, ordered...) is
 * never overwritten.
 */
class Deliveries
{
    /** Statuses that never change again. */
    public const FINAL = ['DELIVERED', 'CANCELLED', 'FAILED'];

    /** Shown to the customer for each reason code. */
    private const REASONS = [
        'CUSTOMER' => 'Skipped by you',
        'PAUSED' => 'Subscription paused',
        'HOLIDAY' => 'No delivery on this holiday',
        'SUBSCRIPTION_CANCELLED' => 'Subscription cancelled',
        'ORDER_CANCELLED' => 'The order for this day was cancelled',
        'PRODUCTS_UNAVAILABLE' => 'The products were not available on this day',
        'OUT_OF_STOCK' => 'The products were out of stock on this day',
        'ADDRESS_UNAVAILABLE' => 'The delivery address was removed',
        'INSUFFICIENT_WALLET_BALANCE' => 'Not enough wallet balance to pay for this day',
        'MISSED_SCHEDULE' => 'This day could not be scheduled in time',
        'PAYMENT_MISSING' => 'The plan payment was not found',
    ];

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    public static function reasonText(?string $code, ?string $reason): ?string
    {
        if ($code === null) return $reason;
        if ($code === 'CUSTOMER' && $reason) return $reason;
        $text = self::REASONS[$code] ?? $code;
        return $code === 'HOLIDAY' && $reason ? "$text: $reason" : $text;
    }

    /**
     * Copies the status of each delivery's order (user_order.order_status:
     * 0/1 placed or accepted, 2/3 assigned or picked up, 4 delivered,
     * 6 cancelled) and its payment: COD is PAID once delivered; a prepaid
     * order is PAID when created and REFUNDED if cancelled and the legacy
     * cancel refunded the wallet (otherwise NOT_REQUIRED: a prepaid plan then
     * moves that delivery to its end).
     */
    public static function syncFromOrders(?string $subscriptionId = null, ?int $userId = null): int
    {
        $status = "CASE o.order_status WHEN 4 THEN 'DELIVERED' WHEN 6 THEN 'CANCELLED' WHEN 2 THEN 'OUT_FOR_DELIVERY' WHEN 3 THEN 'OUT_FOR_DELIVERY' ELSE 'CONFIRMED' END";
        $payment = "CASE WHEN o.order_status = 4 THEN 'PAID'
                         WHEN o.order_status = 6 THEN IF(o.payment_type = 'COD', 'NOT_REQUIRED', 'REFUNDED')
                         WHEN o.payment_type = 'COD' THEN 'PENDING' ELSE 'PAID' END";
        $binds = [Db::now()];
        $where = '';
        if ($subscriptionId !== null) { $where = 'AND d.subscription_id = ?'; $binds[] = $subscriptionId; }
        if ($userId !== null) { $where .= ' AND d.subscription_id IN (SELECT id FROM subscriptions WHERE user_id = ?)'; $binds[] = $userId; }
        $changed = Db::exec(
            "UPDATE subscription_deliveries d JOIN user_order o ON o.id = d.order_id
             SET d.reason_code = IF(o.order_status = 6, 'ORDER_CANCELLED', d.reason_code),
                 d.status = $status, d.payment_status = $payment, d.updated_at = ?
             WHERE d.status IN ('CONFIRMED', 'OUT_FOR_DELIVERY') $where
               AND (d.status <> $status OR d.payment_status <> $payment)",
            $binds
        );
        if ($changed > 0) {
            // A prepaid plan's cancelled order that the legacy cancel did not refund
            // to the wallet was not delivered: it is not used up (moved to the end).
            Db::exec(
                "UPDATE subscription_deliveries d JOIN subscriptions s ON s.id = d.subscription_id
                 SET d.payment_status = 'NOT_REQUIRED', d.updated_at = ?
                 WHERE s.payment_method = 'ONLINE' AND d.status = 'CANCELLED' AND d.reason_code = 'ORDER_CANCELLED' AND d.payment_status = 'REFUNDED'
                   AND NOT EXISTS (SELECT 1 FROM wallet_transaction w WHERE w.user_id = s.user_id AND w.type = 'CREDIT'
                                   AND w.reason REGEXP CONCAT('^Cancelled Order ID : ?', d.order_id, '([^0-9]|$)'))",
                [Db::now()]
            );
        }
        return $changed;
    }

    /** The payment status of a delivery that is planned: a prepaid plan's is already paid. */
    public static function openPaymentStatus(array $sub): string
    {
        return ($sub['payment_method'] ?? '') === 'ONLINE' ? 'PAID' : 'PENDING';
    }

    /** Holiday dates for a store (its own and those for every store) between two days. */
    public static function holidays(int $storeId, string $from, string $to): array
    {
        return array_column(Db::rows(
            'SELECT DISTINCT holiday_date FROM subscription_holidays WHERE holiday_date BETWEEN ? AND ? AND store_id IN (0, ?)',
            [$from, $to, $storeId]
        ), 'holiday_date');
    }

    /** Weekdays of a subscription as stored: 0 (Sunday) to 6 (Saturday). */
    public static function weekdays(string $subscriptionId): array
    {
        return array_map('intval', array_column(Db::rows(
            'SELECT day_of_week FROM subscription_delivery_days WHERE subscription_id = ? ORDER BY day_of_week',
            [$subscriptionId]
        ), 'day_of_week'));
    }

    /**
     * Price lines of the subscription's packs that are still sold, from current
     * database prices. Packs that are no longer sold are left out.
     */
    public static function currentLines(string $subscriptionId): array
    {
        $items = Db::rows('SELECT price_id, quantity FROM subscription_items WHERE subscription_id = ? ORDER BY created_at, price_id', [$subscriptionId]);
        $packs = Pricing::packs(array_map('intval', array_column($items, 'price_id')));
        $lines = [];
        foreach ($items as $it) {
            $pack = $packs[(int) $it['price_id']] ?? null;
            if ($pack && $pack['sellable']) $lines[] = Pricing::line($pack, (int) $it['quantity']);
        }
        return $lines;
    }

    /**
     * Creates the SCHEDULED deliveries of $sub between $from and $to that don't
     * exist yet: its weekdays, inside its period, not on holidays, not in its
     * pause window. Returns how many were created.
     * @param array $sub a subscriptions row
     */
    public static function generate(array $sub, array $weekdays, string $from, string $to, array $lines): int
    {
        if (!$lines || !$weekdays || in_array($sub['status'], ['CANCELLED', 'COMPLETED'], true)) return 0;
        $from = max($from, $sub['start_date']);
        $to = min($to, $sub['end_date']);
        if ($from > $to) return 0;

        $existing = array_flip(array_column(Db::rows(
            'SELECT delivery_date FROM subscription_deliveries WHERE subscription_id = ? AND delivery_date BETWEEN ? AND ?',
            [$sub['id'], $from, $to]
        ), 'delivery_date'));
        $dates = Schedule::dates($from, $to, $weekdays, self::holidays((int) $sub['store_id'], $from, $to), $sub['pause_start'], $sub['pause_end'], Plans::alternateFrom($sub));
        $total = Pricing::total($lines);
        $pay = self::openPaymentStatus($sub);
        $created = 0;
        foreach ($dates as $date) {
            if (isset($existing[$date])) continue;
            $id = self::uuid();
            $now = Db::now();
            $inserted = Db::exec(
                "INSERT IGNORE INTO subscription_deliveries (id, subscription_id, delivery_date, status, payment_status, total_amount, created_at, updated_at)
                 VALUES (?, ?, ?, 'SCHEDULED', ?, ?, ?, ?)",
                [$id, $sub['id'], $date, $pay, $total, $now, $now]
            );
            if ($inserted === 1) {
                self::insertItems($id, $lines);
                $created++;
            }
        }
        return $created;
    }

    /** Replaces a delivery's items and total with $lines (only for deliveries not yet ordered). */
    public static function replaceItems(string $deliveryId, array $lines): float
    {
        Db::exec('DELETE FROM subscription_delivery_items WHERE delivery_id = ?', [$deliveryId]);
        self::insertItems($deliveryId, $lines);
        $total = Pricing::total($lines);
        Db::exec('UPDATE subscription_deliveries SET total_amount = ?, updated_at = ? WHERE id = ?', [$total, Db::now(), $deliveryId]);
        return $total;
    }

    private static function insertItems(string $deliveryId, array $lines): void
    {
        $now = Db::now();
        foreach ($lines as $l) {
            Db::insert('subscription_delivery_items', [
                'id' => self::uuid(),
                'delivery_id' => $deliveryId,
                'product_id' => $l['product_id'],
                'price_id' => $l['price_id'],
                'product_name' => mb_substr($l['product_name'], 0, 250),
                'pack' => mb_substr($l['pack'], 0, 100),
                'quantity' => $l['quantity'],
                'mrp' => $l['mrp'],
                'unit_price' => $l['unit_price'],
                'c_gst' => $l['c_gst'],
                's_gst' => $l['s_gst'],
                'line_total' => $l['line_total'],
                'created_at' => $now,
            ]);
        }
    }

    /** Items of many deliveries in one query: [deliveryId => items]. */
    public static function itemsFor(array $deliveryIds): array
    {
        if (!$deliveryIds) return [];
        $rows = Db::rows(
            'SELECT di.*, p.image_path FROM subscription_delivery_items di
             LEFT JOIN product_nutrition p ON p.id = di.product_id
             WHERE di.delivery_id IN ' . Db::in($deliveryIds) . ' ORDER BY di.created_at, di.price_id',
            array_values($deliveryIds)
        );
        $out = [];
        foreach ($rows as $r) {
            $out[$r['delivery_id']][] = [
                'productId' => (int) $r['product_id'],
                'priceId' => (int) $r['price_id'],
                'name' => $r['product_name'],
                'pack' => $r['pack'],
                'imagePath' => $r['image_path'] ?? null,
                'quantity' => (int) $r['quantity'],
                'unitPrice' => (float) $r['unit_price'],
                'mrp' => (float) $r['mrp'],
                'gstPercent' => (float) $r['c_gst'] + (float) $r['s_gst'],
                'lineTotal' => (float) $r['line_total'],
            ];
        }
        return $out;
    }

    /**
     * One delivery as the API shows it, with what the customer can do with it.
     * @param array $sub the subscriptions row (status, pause window)
     */
    public static function present(array $d, array $items, array $sub, ?array $slot, string $cutoff, ?int $now = null): array
    {
        $changeable = Schedule::isChangeable($d['delivery_date'], $cutoff, $now);
        $open = in_array($sub['status'], ['ACTIVE', 'PAUSED'], true);
        $inPause = Schedule::inPause($d['delivery_date'], $sub['pause_start'] ?? null, $sub['pause_end'] ?? null);
        return [
            'id' => $d['id'],
            'date' => $d['delivery_date'],
            'weekday' => Schedule::weekday($d['delivery_date']),
            'dayName' => Schedule::dayName($d['delivery_date']),
            'status' => $d['status'],
            'paymentMethod' => $sub['payment_method'],
            'paymentStatus' => $d['payment_status'],
            'totalAmount' => (float) $d['total_amount'],
            'totalQuantity' => array_sum(array_column($items, 'quantity')),
            'items' => $items,
            'timeSlot' => $slot,
            'orderId' => $d['order_id'] !== null ? (int) $d['order_id'] : null,
            'reasonCode' => $d['reason_code'],
            'reason' => self::reasonText($d['reason_code'], $d['reason']),
            'changeDeadline' => Schedule::deadline($d['delivery_date'], $cutoff),
            'canModify' => $open && $changeable && in_array($d['status'], ['SCHEDULED', 'SKIPPED'], true),
            'canSkip' => $open && $changeable && $d['status'] === 'SCHEDULED',
            'canUnskip' => $open && $changeable && $d['status'] === 'SKIPPED' && in_array($d['reason_code'], ['CUSTOMER', 'PAUSED'], true) && !$inPause,
            'projected' => false,
        ];
    }

    /**
     * Days after the generated window that will be delivered if nothing
     * changes, so a calendar or list can show the whole period. Nothing is
     * stored for them; the amount is today's price.
     * @param array $known dates that already have a row
     */
    public static function projected(array $sub, array $weekdays, string $from, string $to, array $known, float $amount, int $quantity, ?array $slot, string $cutoff, ?int $now = null): array
    {
        if (!in_array($sub['status'], ['ACTIVE', 'PAUSED'], true)) return [];
        $from = max($from, $sub['start_date'], Schedule::firstChangeable($cutoff, $now));
        $to = min($to, $sub['end_date']);
        if ($from > $to) return [];
        $known = array_flip($known);
        $out = [];
        foreach (Schedule::dates($from, $to, $weekdays, self::holidays((int) $sub['store_id'], $from, $to), $sub['pause_start'], $sub['pause_end'], Plans::alternateFrom($sub)) as $date) {
            if (isset($known[$date])) continue;
            $out[] = [
                'id' => null,
                'date' => $date,
                'weekday' => Schedule::weekday($date),
                'dayName' => Schedule::dayName($date),
                'status' => 'SCHEDULED',
                'paymentMethod' => $sub['payment_method'],
                'paymentStatus' => self::openPaymentStatus($sub),
                'totalAmount' => $amount,
                'totalQuantity' => $quantity,
                'items' => null,
                'timeSlot' => $slot,
                'orderId' => null,
                'reasonCode' => null,
                'reason' => null,
                'changeDeadline' => Schedule::deadline($date, $cutoff),
                'canModify' => true,
                'canSkip' => true,
                'canUnskip' => false,
                'projected' => true,
            ];
        }
        return $out;
    }
}
