<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Subscription module settings. Each one can be overridden in api/.env,
 * e.g. `subscription.cutoffTime = 21:00`.
 */
class Subscription extends BaseConfig
{
    /**
     * Changes and skips for a delivery close at this IST time on the day before
     * it. The scheduler turns each delivery into a normal order right after this.
     */
    public $cutoffTime = '22:00';

    /** How many days ahead deliveries are generated (rolling window, 7-30). */
    public $scheduleDays = 14;

    /** Longest subscription period, in days. */
    public $maxPeriodDays = 366;

    /** Most packs in one subscription, and most of one pack per delivery. */
    public $maxItems = 20;
    public $maxQuantity = 50;

    /** Widest date range for the deliveries list. */
    public $maxRangeDays = 62;

    /** Send FCM notifications to the store and customer when an order is created. */
    public $notifications = true;

    /** Most orders the scheduler creates in one run (it continues on the next run). */
    public $ordersPerRun = 500;

    /**
     * Prepaid plans the customer can buy: number of deliveries. In .env as a
     * comma list, e.g. `subscription.plans = 7,15,30`.
     */
    public $plans = '7,15,30';

    /**
     * Payment gateway: 'razorpay' (keys razorpay.keyId / razorpay.keySecret in
     * .env). 'fake' is for local tests only and is refused in production.
     */
    public $paymentGateway = 'razorpay';

    /** A subscription not paid within this many hours is cancelled. */
    public $paymentWindowHours = 24;

    /** How many times the scheduler retries a refund that failed at the gateway. */
    public $refundAttempts = 5;

    /** Shown on the Razorpay checkout. */
    public $merchantName = 'EatProtein';

    /** @return int[] plan sizes, ascending */
    public function planSizes(): array
    {
        $sizes = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $this->plans)), function ($n) { return $n > 0 && $n <= 366; })));
        sort($sizes);
        return $sizes ?: [7, 15, 30];
    }
}
