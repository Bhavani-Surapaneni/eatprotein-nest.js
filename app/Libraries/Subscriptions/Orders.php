<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\Db;

/**
 * Turns a subscription delivery into a normal order at the cutoff, so the
 * store and delivery apps handle it like any other order (no changes there).
 *
 * The rows match what Order::placeOrder writes: user_order (with the time
 * slot in slot_date / slot_start_time / slot_end_time), order_address,
 * store_order, order_log "Order Placed", order_item and order_payment.
 * A prepaid plan (payment_method ONLINE) was paid upfront: its order uses the
 * prices frozen at purchase and is created as paid online; if any of its
 * packs is not available that day, the day fails and moves to the end of
 * the plan. Older subscriptions: COD orders are paid on delivery, PREPAID
 * ones from the wallet, at today's prices.
 *
 * Legacy tables keep local IST times and '0000-00-00 00:00:00' in deleted_at,
 * as the legacy models write them.
 */
class Orders
{
    private const ZERO = '0000-00-00 00:00:00';

    /**
     * Creates the order for one SCHEDULED delivery, in one transaction.
     * Returns ['result' => CREATED | FAILED | CANCELLED | NOTHING, ...].
     */
    public static function createFor(string $deliveryId, ?int $now = null): array
    {
        $out = Db::transaction(function () use ($deliveryId, $now) {
            $d = Db::row('SELECT * FROM subscription_deliveries WHERE id = ? FOR UPDATE', [$deliveryId]);
            if (!$d || $d['status'] !== 'SCHEDULED' || $d['order_id'] !== null) return ['result' => 'NOTHING'];
            $sub = Db::row('SELECT * FROM subscriptions WHERE id = ?', [$d['subscription_id']]);
            if (!$sub || in_array($sub['status'], ['CANCELLED', 'COMPLETED'], true)) {
                self::close($deliveryId, 'CANCELLED', 'SUBSCRIPTION_CANCELLED');
                return ['result' => 'CANCELLED'];
            }
            $date = $d['delivery_date'];
            if ($date < Schedule::today($now)) return self::fail($deliveryId, 'MISSED_SCHEDULE');

            $address = Db::row("SELECT * FROM user_address WHERE id = ? AND user_id = ? AND status = 'ACTIVE'", [$sub['delivery_address_id'], $sub['user_id']]);
            if (!$address) return self::fail($deliveryId, 'ADDRESS_UNAVAILABLE');
            $slot = Db::row('SELECT start_time, end_time FROM subscription_time_slots WHERE id = ?', [$sub['delivery_time_slot_id']]);

            $planned = Db::rows('SELECT price_id, quantity FROM subscription_delivery_items WHERE delivery_id = ?', [$deliveryId]);
            $packs = Pricing::packs(array_map('intval', array_column($planned, 'price_id')));
            $online = $sub['payment_method'] === 'ONLINE';
            $lines = [];
            $anySellable = false;
            if ($online) {
                // Prepaid plan: the prices paid for; every pack must be there, or the day moves to the end.
                $locked = [];
                foreach (json_decode((string) $sub['locked_lines'], true) ?: [] as $l) $locked[(int) $l['price_id']] = $l;
                foreach ($planned as $p) {
                    $pack = $packs[(int) $p['price_id']] ?? null;
                    $l = $locked[(int) $p['price_id']] ?? null;
                    if ($pack && $pack['sellable']) $anySellable = true;
                    if (!$pack || !$l || !$pack['available'] || (int) $pack['store_id'] !== (int) $sub['store_id']) { $lines = []; break; }
                    $lines[] = $l + ['_pack' => ['price' => $l['pack_price'], 'offer_price' => $l['pack_offer_price']]];
                }
            } else {
                // Today's prices; packs no longer sold or out of stock are left out of this day.
                foreach ($planned as $p) {
                    $pack = $packs[(int) $p['price_id']] ?? null;
                    if ($pack && $pack['sellable']) $anySellable = true;
                    if ($pack && $pack['available'] && (int) $pack['store_id'] === (int) $sub['store_id']) $lines[] = Pricing::line($pack, (int) $p['quantity']) + ['_pack' => $pack];
                }
            }
            if (!$lines) return self::fail($deliveryId, $anySellable ? 'OUT_OF_STOCK' : 'PRODUCTS_UNAVAILABLE');

            $t = self::totals($lines);
            $prepaid = $sub['payment_method'] === 'PREPAID';
            $wallet = null;
            $planPayment = null;
            if ($online) {
                $planPayment = Db::row("SELECT gateway_payment_id FROM subscription_payments WHERE subscription_id = ? AND kind = 'PLAN' AND status = 'PAID' LIMIT 1", [$sub['id']]);
                if (!$planPayment) return self::fail($deliveryId, 'PAYMENT_MISSING');
            }
            if ($prepaid) {
                $wallet = Db::row('SELECT id, available_total FROM user_wallet WHERE user_id = ? ORDER BY id LIMIT 1 FOR UPDATE', [$sub['user_id']]);
                if (!$wallet || (float) $wallet['available_total'] < $t['totalRoundoff']) return self::fail($deliveryId, 'INSUFFICIENT_WALLET_BALANCE');
            }

            $ist = self::istNow($now);
            $userId = (int) $sub['user_id'];
            $storeId = (int) $sub['store_id'];
            $orderId = Db::insert('user_order', [
                'user_id' => $userId,
                'total_items' => count($lines),
                'cart_total' => $t['cartTotal'],
                'items_cost' => $t['itemsCost'],
                'offer_price' => $t['offer'],
                'item_total' => $t['itemTotal'],
                'total_tax' => $t['tax'],
                'total_roundoff' => $t['totalRoundoff'],
                'address_id' => (int) $sub['delivery_address_id'],
                'payment_type' => $online ? 'ONLINE' : ($prepaid ? 'WALLET' : 'COD'),
                'order_status' => 0,
                'created_at' => $ist, 'updated_at' => $ist, 'deleted_at' => self::ZERO,
                'notes' => mb_substr("Subscription delivery for $date (subscription {$sub['id']})", 0, 250),
                'coupon_applied' => 'NO', 'coupon_percentage' => 0, 'coupon_amount' => 0, 'coupon_type' => '', 'coupon_code' => '',
                'delivery_charge' => 0,
                'slot_date' => $date,
                'slot_start_time' => $slot['start_time'] ?? '00:00:00',
                'slot_end_time' => $slot['end_time'] ?? '00:00:00',
                'dated' => $date,
                'app_amount' => 0,
            ]);
            Db::insert('order_address', [
                'order_id' => $orderId,
                'address' => (string) $address['address'],
                'landmark' => (string) $address['flat_apartment'], // as placeOrder does
                'latitude' => (float) $address['latitude'],
                'longitude' => (float) $address['longitude'],
                'created_at' => $ist, 'updated_at' => $ist, 'deleted_at' => self::ZERO,
            ]);
            Db::insert('store_order', [
                'order_id' => $orderId,
                'store_id' => $storeId,
                'tax' => $t['tax'],
                'store_price' => $t['totalRoundoff'],
                'items_price' => $t['itemTotal'],
                'offer_price' => $t['offer'],
                'total_price' => $t['itemTotal'],
                'accepted_manager_id' => 0, 'assigned_boy_id' => 0, 'status' => 0,
                'dated' => $date,
                'created_at' => $ist, 'updated_at' => $ist, 'deleted_at' => self::ZERO,
            ]);
            Db::insert('order_log', [
                'order_id' => $orderId, 'store_id' => $storeId, 'status' => 0, 'status_text' => 'Order Placed',
                'updated_by' => $userId, 'notes' => "Subscription delivery for $date.",
                'created_at' => $ist, 'updated_at' => $ist, 'deleted_at' => self::ZERO,
            ]);
            foreach ($lines as $l) {
                Db::insert('order_item', [
                    'product_id' => $l['product_id'], 'price_id' => $l['price_id'], 'name' => mb_substr($l['product_name'], 0, 250),
                    'quantity' => $l['quantity'], 'size' => '', 'measure' => mb_substr($l['pack'], 0, 250),
                    'price' => (float) $l['_pack']['price'], 'c_gst' => $l['c_gst'], 's_gst' => $l['s_gst'],
                    'total_tax' => round($l['tax'], 2), 'offer_price' => (float) $l['_pack']['offer_price'],
                    'item_total' => round($l['item_cost'] + $l['tax'], 2),
                    'order_id' => $orderId, 'store_id' => $storeId,
                    'app_share' => round($l['app_share'], 2), 'f_share' => 0, 'store_amount' => 0,
                    'created_at' => $ist, 'updated_at' => $ist, 'deleted_at' => self::ZERO,
                ]);
            }
            Db::insert('order_payment', [
                'order_id' => $orderId,
                'pay_mode' => $online ? 'ONLINE' : ($prepaid ? 'WALLET' : 'COD'),
                'pay_partner' => $online ? 'RAZORPAY' : ($prepaid ? 'WALLET' : 'APP_COD'),
                'amount' => $t['totalRoundoff'],
                'ref_id' => $online ? (string) $planPayment['gateway_payment_id'] : ($prepaid ? "SUB-$deliveryId" : 'APP_COD'),
                'notes' => $online ? 'subscription_prepaid_plan' : ($prepaid ? 'subscription_wallet_payment' : 'subscription_cod_payment'),
                'created_at' => $ist, 'updated_at' => $ist, 'deleted_at' => self::ZERO, 'status' => '',
            ]);
            if ($prepaid) {
                Db::exec('UPDATE user_wallet SET available_total = ?, updated_at = ? WHERE id = ?', [(string) round((float) $wallet['available_total'] - $t['totalRoundoff'], 2), $ist, $wallet['id']]);
                Db::insert('wallet_transaction', [
                    'wallet_id' => (int) $wallet['id'], 'user_id' => $userId, 'amount' => (string) $t['totalRoundoff'],
                    'reason' => "Order Placed $orderId", 'ref_id' => "Order Placed $orderId", 'note' => "Subscription delivery for $date",
                    'type' => 'DEBIT', 'created_at' => $ist, 'updated_at' => $ist, 'deleted_at' => self::ZERO,
                ]);
            }

            // The delivery keeps exactly what was ordered, at the prices charged.
            Deliveries::replaceItems($deliveryId, array_map(function ($l) { unset($l['_pack']); return $l; }, $lines));
            Db::exec(
                "UPDATE subscription_deliveries SET order_id = ?, status = 'CONFIRMED', payment_status = ?, total_amount = ?, reason_code = NULL, reason = NULL, updated_at = ? WHERE id = ?",
                [$orderId, ($online || $prepaid) ? 'PAID' : 'PENDING', $t['totalRoundoff'], Db::now(), $deliveryId]
            );
            return ['result' => 'CREATED', 'orderId' => $orderId, 'storeId' => $storeId, 'userId' => $userId, 'date' => $date, 'dropped' => count($planned) - count($lines)];
        });

        if ($out['result'] === 'CREATED') Notifier::orderCreated($out['orderId'], $out['storeId'], $out['userId'], $out['date']);
        return $out;
    }

    /** Order figures, as CartModel::getCartTotal computes them for a store. */
    private static function totals(array $lines): array
    {
        $itemTotal = $itemsCost = $tax = 0.0;
        foreach ($lines as $l) {
            $itemTotal += $l['item_cost'];
            $itemsCost += $l['mrp_cost'];
            $tax += $l['tax'];
        }
        return [
            'itemTotal' => round($itemTotal, 2),
            'itemsCost' => round($itemsCost, 2),
            'offer' => round($itemsCost - $itemTotal, 2),
            'tax' => round($tax, 2),
            'cartTotal' => round($itemTotal + $tax, 2),
            'totalRoundoff' => Pricing::total($lines),
        ];
    }

    private static function fail(string $deliveryId, string $code): array
    {
        self::close($deliveryId, 'FAILED', $code);
        return ['result' => 'FAILED', 'reasonCode' => $code];
    }

    /** Closes a delivery without an order: nothing to collect. */
    private static function close(string $deliveryId, string $status, string $code): void
    {
        Db::exec(
            "UPDATE subscription_deliveries SET status = ?, payment_status = 'NOT_REQUIRED', reason_code = ?, updated_at = ? WHERE id = ?",
            [$status, $code, Db::now(), $deliveryId]
        );
    }

    private static function istNow(?int $now): string
    {
        return (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone(new \DateTimeZone('Asia/Kolkata'))->format('Y-m-d H:i:s');
    }
}
