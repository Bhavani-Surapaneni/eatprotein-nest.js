<?php

namespace App\Libraries\Nutrition\Clients;

use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Sources\OpenFoodFacts;

/**
 * Open Food Facts: barcode lookup and product-name search (packaged foods,
 * good coverage of Indian brands). Rate limits: ~100 product reads and ~10
 * searches per minute.
 */
class OpenFoodFactsClient
{
    private const SEARCH_URL = 'https://search.openfoodfacts.org/search';

    private static function config(): \Config\Nutrition
    {
        return config('Nutrition');
    }

    private static function get(string $url, bool $notFoundIsEmpty = false): ?array
    {
        try {
            $res = Http::request('GET', $url, ['User-Agent: ' . self::config()->openFoodFactsUserAgent, 'Accept: application/json']);
        } catch (\Throwable $e) {
            log_message('warning', 'Open Food Facts request failed: ' . $e->getMessage());
            throw new \RuntimeException('Open Food Facts is not reachable');
        }
        if ($res['status'] === 404 && $notFoundIsEmpty) return null;
        if ($res['status'] === 429) {
            throw new \RuntimeException(Http::rateLimitMessage('Open Food Facts', time() + 60));
        }
        if ($res['status'] < 200 || $res['status'] >= 300) throw new \RuntimeException("Open Food Facts HTTP {$res['status']}");
        return $res['body'];
    }

    /** Raw OFF product for a barcode, or null when OFF does not know it. */
    public static function fetchProduct(string $barcode): ?array
    {
        if (!preg_match('/^\d{8,14}$/D', $barcode)) throw ApiError::badRequest('Barcode must be 8-14 digits (EAN/UPC)');
        Http::throttle('off-product', 700);
        $base = rtrim(trim(self::config()->openFoodFactsBaseUrl) ?: 'https://world.openfoodfacts.org', '/');
        $body = self::get("$base/api/v2/product/$barcode.json?fields=" . OpenFoodFacts::FIELDS, true);
        return ($body['status'] ?? null) === 1 && !empty($body['product']) ? $body['product'] : null;
    }

    /** Products whose name matches, Indian products first. */
    public static function search(string $query, int $pageSize = 8): array
    {
        if (trim($query) === '') return [];
        Http::throttle('off-search', 6500);
        $url = self::SEARCH_URL . '?' . http_build_query(['q' => $query, 'page_size' => $pageSize, 'fields' => OpenFoodFacts::FIELDS]);
        $hits = self::get($url)['hits'] ?? [];
        $india = function ($p) { return in_array('en:india', $p['countries_tags'] ?? [], true); };
        return array_merge(array_values(array_filter($hits, $india)), array_values(array_filter($hits, function ($p) use ($india) { return !$india($p); })));
    }

    /** Barcode lookup as shown in the admin form (the quick-fill endpoint). */
    public static function lookup(string $barcode): array
    {
        try {
            $product = self::fetchProduct($barcode);
        } catch (ApiError $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw ApiError::badGateway('Open Food Facts is not reachable right now; try again');
        }
        if (!$product) return ['found' => false, 'barcode' => $barcode];
        return array_merge(['found' => true, 'barcode' => $barcode, 'source' => 'OPEN_FOOD_FACTS'], OpenFoodFacts::map($product));
    }
}
