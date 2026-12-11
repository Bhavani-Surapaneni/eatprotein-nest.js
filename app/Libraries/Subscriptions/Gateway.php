<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\ApiError;

/**
 * The payment gateway for prepaid subscription plans: Razorpay.
 *
 * Keys come from api/.env (razorpay.keyId, razorpay.keySecret); they are
 * never sent to the app except the public key id, which the Razorpay checkout
 * needs. Amounts are in paise.
 *
 * subscription.paymentGateway = fake runs the same flow without calling
 * Razorpay (local tests only; refused when ENVIRONMENT is production): the
 * checkout signature is made with razorpay.fakeSecret and refunds succeed
 * unless razorpay.fakeRefundFail is true.
 */
class Gateway
{
    private static $api = null;

    public static function isFake(): bool
    {
        $mode = strtolower((string) config('Subscription')->paymentGateway);
        if ($mode !== 'fake') return false;
        if (ENVIRONMENT === 'production') throw new \RuntimeException('The fake payment gateway cannot run in production');
        return true;
    }

    /** The public key id for the app's Razorpay checkout. */
    public static function keyId(): string
    {
        return self::isFake() ? 'rzp_test_fake' : (string) env('razorpay.keyId', '');
    }

    private static function secret(): string
    {
        $secret = self::isFake() ? (string) env('razorpay.fakeSecret', 'fake_secret') : (string) env('razorpay.keySecret', '');
        if ($secret === '') throw ApiError::badGateway('Online payment is not set up');
        return $secret;
    }

    private static function api(): \Razorpay\Api\Api
    {
        if (self::$api === null) {
            require_once APPPATH . 'Libraries/razorpay/Razorpay.php';
            $key = self::keyId();
            if ($key === '') throw ApiError::badGateway('Online payment is not set up');
            self::$api = new \Razorpay\Api\Api($key, self::secret());
        }
        return self::$api;
    }

    /** Creates a gateway order the app pays with the Razorpay checkout. */
    public static function createOrder(int $paise, string $receipt, array $notes): array
    {
        if (self::isFake()) return ['id' => 'order_fake_' . bin2hex(random_bytes(7)), 'amount' => $paise, 'currency' => 'INR'];
        try {
            $o = self::api()->order->create(['amount' => $paise, 'currency' => 'INR', 'receipt' => mb_substr($receipt, 0, 40), 'notes' => $notes, 'payment_capture' => 1]);
            return ['id' => (string) $o->id, 'amount' => (int) $o->amount, 'currency' => (string) $o->currency];
        } catch (\Throwable $e) {
            throw self::failure('Creating the payment', $e);
        }
    }

    /** The signature the Razorpay checkout returns for a successful payment. */
    public static function signature(string $orderId, string $paymentId): string
    {
        return hash_hmac('sha256', $orderId . '|' . $paymentId, self::secret());
    }

    public static function signatureOk(string $orderId, string $paymentId, string $signature): bool
    {
        return hash_equals(self::signature($orderId, $paymentId), $signature);
    }

    /**
     * The captured payment of a gateway order for exactly $paise, capturing an
     * authorised one first. With $paymentId only that payment is checked.
     * Returns ['id' => payment id] or null when the order is not paid.
     */
    public static function paidPayment(string $orderId, ?string $paymentId, int $paise): ?array
    {
        if (self::isFake()) return $paymentId !== null ? ['id' => $paymentId] : null;
        try {
            $api = self::api();
            $list = $paymentId !== null ? [$api->payment->fetch($paymentId)] : ($api->order->fetch($orderId)->payments()->items ?? []);
            foreach ($list as $p) {
                if ((string) $p->order_id !== $orderId || (int) $p->amount !== $paise) continue;
                if ((string) $p->status === 'authorized') $p = $p->capture(['amount' => $paise, 'currency' => 'INR']);
                if ((string) $p->status === 'captured') return ['id' => (string) $p->id];
            }
            return null;
        } catch (\Throwable $e) {
            throw self::failure('Checking the payment', $e);
        }
    }

    /** Refunds $paise of a captured payment to where it came from. */
    public static function refund(string $paymentId, int $paise, array $notes): array
    {
        if (self::isFake()) {
            if (filter_var(env('razorpay.fakeRefundFail', false), FILTER_VALIDATE_BOOLEAN)) throw new \RuntimeException('Fake refund failure');
            return ['id' => 'rfnd_fake_' . bin2hex(random_bytes(7)), 'status' => 'processed'];
        }
        try {
            $r = self::api()->payment->fetch($paymentId)->refund(['amount' => $paise, 'notes' => $notes]);
            return ['id' => (string) $r->id, 'status' => (string) $r->status];
        } catch (\Throwable $e) {
            throw self::failure('Refunding the payment', $e);
        }
    }

    private static function failure(string $what, \Throwable $e): ApiError
    {
        log_message('error', "Razorpay: $what failed: " . get_class($e) . ': ' . $e->getMessage());
        return ApiError::badGateway('The payment service is not responding; please try again');
    }
}
