<?php

namespace App\Libraries\Nutrition\Clients;

/**
 * HTTP for the external nutrition databases (curl), and the spacing between
 * calls that keeps batch runs within each provider's rate limits. PHP has
 * no long-lived process, so the spacing is kept in a lock file shared by
 * every request.
 */
class Http
{
    private const TIMEOUT_SECONDS = 10;

    /** status, body (decoded JSON or null), text */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $text = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($text === false) throw new \RuntimeException($error ?: 'request failed');
        return ['status' => $status, 'body' => json_decode($text, true), 'text' => $text];
    }

    /** Waits until at least `intervalMs` has passed since the last call for `key`. */
    public static function throttle(string $key, int $intervalMs): void
    {
        $dir = WRITEPATH . 'cache';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $handle = fopen("$dir/nutrition-throttle-$key.lock", 'c+');
        if (!$handle) return;
        try {
            flock($handle, LOCK_EX);
            $last = (float) stream_get_contents($handle);
            $wait = $last + $intervalMs / 1000 - microtime(true);
            if ($wait > 0) usleep((int) ($wait * 1e6));
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) microtime(true));
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** A provider said "too many requests": skip it until `until` (unix time). */
    public static function block(string $source, int $until, string $reason): void
    {
        \Config\Services::cache()->save('nutrition_blocked_' . $source, ['until' => $until, 'reason' => $reason], max(1, $until - time()));
    }

    /** The reason while `source` is blocked, else null. */
    public static function blocked(string $source): ?string
    {
        $b = \Config\Services::cache()->get('nutrition_blocked_' . $source);
        return is_array($b) && $b['until'] > time() ? $b['reason'] : null;
    }

    public static function rateLimitMessage(string $source, int $retryAt): string
    {
        $minutes = max(1, (int) ceil(($retryAt - time()) / 60));
        return "$source lookup limit reached; $source results will be back in about $minutes min";
    }
}
