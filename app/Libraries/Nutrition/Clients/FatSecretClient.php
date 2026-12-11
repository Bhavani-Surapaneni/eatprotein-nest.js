<?php

namespace App\Libraries\Nutrition\Clients;

use App\Libraries\Nutrition\Sources\FatSecret;

/**
 * FatSecret Platform API (OAuth 2 client credentials, "basic" scope). Needs
 * nutrition.fatsecretClientId and nutrition.fatsecretClientSecret; without
 * them FatSecret is skipped. FatSecret only answers from IP addresses
 * allowed in its developer dashboard (My Account -> API Keys -> IP Restrictions).
 */
class FatSecretClient
{
    private const TOKEN_URL = 'https://oauth.fatsecret.com/connect/token';
    private const API_URL = 'https://platform.fatsecret.com/rest/server.api';
    /** FatSecret error codes: 21 = calling IP not allowed, 12/22 = too many requests. */
    private const IP_NOT_ALLOWED = 21;
    private const RATE_LIMITED = [12, 22];
    private const TOKEN_CACHE = 'nutrition_fatsecret_token';

    public static function isConfigured(): bool
    {
        $c = config('Nutrition');
        return $c->fatsecretClientId !== '' && $c->fatsecretClientSecret !== '';
    }

    /** Foods whose name matches (summary only: no servings). */
    public static function search(string $query, int $maxResults = 8): array
    {
        if (!self::isConfigured() || trim($query) === '') return [];
        $body = self::call(['method' => 'foods.search', 'search_expression' => $query, 'max_results' => (string) $maxResults]);
        return FatSecret::asArray($body['foods']['food'] ?? null);
    }

    /** Full food with every serving's nutrition, vitamins and minerals included (v5). */
    public static function get(string $foodId): ?array
    {
        $body = self::call(['method' => 'food.get.v5', 'food_id' => $foodId]);
        return !empty($body['food']) ? $body['food'] + ['apiVersion' => 'v5'] : null;
    }

    private static function call(array $params): array
    {
        if ($reason = Http::blocked('FatSecret')) throw new \RuntimeException($reason);
        // Free tier: 5,000 calls/day.
        Http::throttle('fatsecret', 400);

        $url = self::API_URL . '?' . http_build_query($params + ['format' => 'json']);
        try {
            $res = Http::request('GET', $url, ['Authorization: Bearer ' . self::accessToken()]);
        } catch (\Throwable $e) {
            log_message('warning', 'FatSecret request failed: ' . $e->getMessage());
            throw new \RuntimeException('FatSecret is not reachable');
        }
        if ($res['status'] === 401) \Config\Services::cache()->delete(self::TOKEN_CACHE);
        if ($res['status'] < 200 || $res['status'] >= 300) throw new \RuntimeException("FatSecret HTTP {$res['status']}");

        $body = $res['body'] ?? [];
        if (!empty($body['error'])) {
            $code = $body['error']['code'] ?? null;
            $message = trim((string) ($body['error']['message'] ?? ''));
            if ($code === self::IP_NOT_ALLOWED) {
                // Not worth retrying for every product of a batch.
                $reason = "FatSecret refused this server's IP; allow it in the FatSecret dashboard ($message)";
                Http::block('FatSecret', time() + 600, $reason);
                log_message('warning', $reason);
                throw new \RuntimeException($reason);
            }
            if (in_array($code, self::RATE_LIMITED, true)) {
                throw new \RuntimeException(Http::rateLimitMessage('FatSecret', time() + 60));
            }
            throw new \RuntimeException("FatSecret error $code: $message");
        }
        return $body;
    }

    /** Client-credentials token, reused until shortly before it expires (24 h). */
    private static function accessToken(): string
    {
        $cache = \Config\Services::cache();
        $cached = $cache->get(self::TOKEN_CACHE);
        if (is_string($cached) && $cached !== '') return $cached;

        $c = config('Nutrition');
        $res = Http::request(
            'POST',
            self::TOKEN_URL,
            [
                'Authorization: Basic ' . base64_encode("{$c->fatsecretClientId}:{$c->fatsecretClientSecret}"),
                'Content-Type: application/x-www-form-urlencoded',
            ],
            http_build_query(['grant_type' => 'client_credentials', 'scope' => 'basic'])
        );
        $token = $res['body']['access_token'] ?? null;
        if ($res['status'] < 200 || $res['status'] >= 300 || !$token) {
            $error = $res['body']['error'] ?? "HTTP {$res['status']}";
            throw new \RuntimeException("FatSecret sign-in failed: $error; check nutrition.fatsecretClientId/Secret");
        }
        $cache->save(self::TOKEN_CACHE, $token, max(60, (int) ($res['body']['expires_in'] ?? 86400) - 300));
        return $token;
    }
}
