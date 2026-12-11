<?php

namespace App\Libraries\Nutrition\Clients;

use App\Libraries\Nutrition\Sources\Usda;

/**
 * USDA FoodData Central search. Needs nutrition.usdaApiKey (free); DEMO_KEY
 * works for trying things out but allows only a handful of requests per hour.
 */
class UsdaClient
{
    private const SEARCH_URL = 'https://api.nal.usda.gov/fdc/v1/foods/search';

    private static function apiKey(): string
    {
        return config('Nutrition')->usdaApiKey ?: 'DEMO_KEY';
    }

    public static function usesDemoKey(): bool
    {
        return self::apiKey() === 'DEMO_KEY';
    }

    public static function search(string $query, int $pageSize = 8): array
    {
        if (trim($query) === '') return [];
        if ($reason = Http::blocked('USDA')) throw new \RuntimeException($reason);
        // A real key allows 1,000 requests/hour.
        Http::throttle('usda', 3700);

        // POST with a JSON body: FDC's gateway rejects "Survey (FNDDS)" in a
        // GET query string with a bare HTTP 400.
        $res = Http::request(
            'POST',
            self::SEARCH_URL . '?api_key=' . rawurlencode(self::apiKey()),
            ['Content-Type: application/json'],
            json_encode(['query' => $query, 'dataType' => Usda::DATA_TYPES, 'pageSize' => $pageSize])
        );
        if ($res['status'] === 429) {
            // Limits are per rolling hour.
            $until = time() + 3600;
            $message = Http::rateLimitMessage('USDA', $until);
            Http::block('USDA', $until, $message);
            log_message('warning', 'USDA rate limit reached' . (self::usesDemoKey() ? ' (DEMO_KEY: set nutrition.usdaApiKey)' : ''));
            throw new \RuntimeException($message);
        }
        if ($res['status'] < 200 || $res['status'] >= 300) {
            log_message('warning', "USDA search \"$query\" failed: HTTP {$res['status']} " . substr(preg_replace('/\s+/', ' ', $res['text']), 0, 200));
            throw new \RuntimeException("USDA search failed: HTTP {$res['status']}");
        }
        return $res['body']['foods'] ?? [];
    }
}
