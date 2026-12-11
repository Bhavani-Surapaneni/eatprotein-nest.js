<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\Db;

/**
 * FCM notifications for subscriptions, through the same Firebase library the
 * order flow uses. Sent only after the change is committed; a failed
 * notification is logged and never affects the subscription or the order.
 * Turned off with `subscription.notifications = false` in .env.
 *
 * Every message carries data { type, subscriptionId, orderId? } so the apps
 * can open the right screen:
 *   SUBSCRIPTION_REQUEST   store: a paid subscription waits for acceptance
 *   SUBSCRIPTION_ACCEPTED  customer: the store accepted it
 *   SUBSCRIPTION_REJECTED  customer: the store rejected it (full refund)
 *   SUBSCRIPTION_ORDER     store + customer: a delivery became an order
 */
class Notifier
{
    /** Store: a paid subscription to accept or reject. */
    public static function subscriptionRequest(array $sub): void
    {
        $name = self::customerName((int) $sub['user_id']);
        $body = sprintf(
            'New subscription request%s: %d deliveries from %s. Accept or reject it in Subscriptions.',
            $name ? " from $name" : '',
            (int) $sub['plan_deliveries'],
            Schedule::dayLabel($sub['start_date'])
        );
        self::toStore((int) $sub['store_id'], 'EatProtein Subscriptions', $body, ['type' => 'SUBSCRIPTION_REQUEST', 'subscriptionId' => $sub['id']]);
    }

    /** Customer: the store accepted the subscription. */
    public static function subscriptionAccepted(array $sub): void
    {
        $store = self::storeName((int) $sub['store_id']) ?: 'The store';
        $body = "$store accepted your subscription. Your first delivery is on " . Schedule::dayLabel($sub['start_date']) . '.';
        self::toCustomer((int) $sub['user_id'], 'Subscription accepted', $body, ['type' => 'SUBSCRIPTION_ACCEPTED', 'subscriptionId' => $sub['id']]);
    }

    /** Customer: the store rejected the subscription; the full amount is refunded. */
    public static function subscriptionRejected(array $sub, ?string $reason): void
    {
        $store = self::storeName((int) $sub['store_id']) ?: 'The store';
        $body = "$store could not accept your subscription" . ($reason ? " ($reason)" : '') . '. Your full payment is being refunded.';
        self::toCustomer((int) $sub['user_id'], 'Subscription not accepted', $body, ['type' => 'SUBSCRIPTION_REJECTED', 'subscriptionId' => $sub['id']]);
    }

    public static function orderCreated(int $orderId, int $storeId, int $userId, string $date): void
    {
        $data = ['type' => 'SUBSCRIPTION_ORDER', 'orderId' => (string) $orderId];
        self::toStore($storeId, 'EatProtein Orders', 'New subscription order for ' . $date, $data);
        self::toCustomer($userId, 'EatProtein Subscription', "Your delivery for $date is confirmed", $data);
    }

    // ---------------------------------------------------------------- helpers

    /** The store's device: a user whose organization_id is the store, as Order::placeOrder notifies. */
    private static function toStore(int $storeId, string $title, string $body, array $data): void
    {
        if (!config('Subscription')->notifications) return;
        $r = Db::row("SELECT notification_token FROM user WHERE organization_id = ? AND notification_token <> '' ORDER BY id LIMIT 1", [$storeId]);
        if ($r) self::send($r['notification_token'], $title, $body, $data);
    }

    private static function toCustomer(int $userId, string $title, string $body, array $data): void
    {
        if (!config('Subscription')->notifications) return;
        $r = Db::row("SELECT notification_token FROM user WHERE id = ? AND notification_token <> ''", [$userId]);
        if ($r) self::send($r['notification_token'], $title, $body, $data);
    }

    private static function storeName(int $storeId): ?string
    {
        $r = Db::row('SELECT name FROM store WHERE id = ?', [$storeId]);
        return $r ? $r['name'] : null;
    }

    private static function customerName(int $userId): ?string
    {
        $r = Db::row('SELECT name FROM user WHERE id = ?', [$userId]);
        return $r && trim((string) $r['name']) !== '' ? trim($r['name']) : null;
    }

    private static function send(string $token, string $title, string $body, array $data): void
    {
        try {
            require_once APPPATH . 'Libraries/Firebase.php';
            $messaging = (new \Firebase())->getMessaging();
            $messaging->send(\Kreait\Firebase\Messaging\CloudMessage::fromArray([
                'token' => $token,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => array_map('strval', $data),
            ]));
        } catch (\Throwable $e) {
            log_message('error', 'Subscription notification failed (' . ($data['type'] ?? '') . ' ' . ($data['subscriptionId'] ?? $data['orderId'] ?? '') . '): ' . get_class($e));
        }
    }
}
