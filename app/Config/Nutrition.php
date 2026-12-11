<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Nutrition intelligence settings. Secrets come from .env, e.g.
 *
 *   nutrition.jwtSecret = <a long random string>
 *   nutrition.usdaApiKey = <api.data.gov key>
 *   nutrition.fatsecretClientId = ...
 *   nutrition.fatsecretClientSecret = ...
 */
class Nutrition extends BaseConfig
{
    /** Signs the Bearer tokens of POST /nutrition/auth/*. Admin routes refuse to run without it. */
    public $jwtSecret = '';

    /** Hours a token stays valid. */
    public $tokenHours = 12;

    /** USDA FoodData Central key; DEMO_KEY allows only a few lookups an hour. */
    public $usdaApiKey = 'DEMO_KEY';

    /** FatSecret Platform API (OAuth 2 client credentials); empty = FatSecret is skipped. */
    public $fatsecretClientId = '';
    public $fatsecretClientSecret = '';

    /** Open Food Facts asks API users to identify themselves. */
    public $openFoodFactsUserAgent = 'EatProtein Admin/1.0 (https://eatprotein.in)';
    public $openFoodFactsBaseUrl = 'https://world.openfoodfacts.org';

    /** Firebase service account, for customers signing in with a Firebase ID token. */
    public $firebaseServiceAccount = APPPATH . 'Config/serviceKey.json';

    /**
     * Permissions by legacy role name (`role.name`). Roles in `adminRoles`
     * pass every check except approving / rejecting nutrition, which only
     * NUTRITION_EXPERT can do (Auth::requireReviewer); admins view reviews.
     */
    public $adminRoles = ['SUPER_ADMIN', 'ADMIN'];
    public $rolePermissions = [
        'NUTRITION_EXPERT' => ['NUTRITION_REVIEW'],
        'CMS_EMPLOYEE' => ['PRODUCT_UPDATE'],
    ];

    /** Seconds the analysed catalog is cached (refreshed at once after an edit). */
    public $catalogTtl = 300;

    /** Seconds one request may spend advancing the auto-fill batch. */
    public $batchSecondsPerRequest = 20;

    /** Seconds a signed family-photo link stays valid (GET nutrition/photo/:id). */
    public $photoUrlSeconds = 3600;

    /** Public calculators (no login): requests allowed per IP address per window. */
    public $publicRateLimit = 30;
    public $publicRateWindowSeconds = 60;

    /**
     * AI features: the food photo scan (POST nutrition/scan/photo) and the
     * admin "AI check" (POST nutrition/admin/ai-assess) both use OpenAI. The
     * key stays on the server (nutrition.openaiApiKey in .env); empty turns
     * both off with a clear message, the barcode scan keeps working.
     */
    public $openaiApiKey = '';
    public $openaiModel = 'gpt-5.5';
    /** An OpenAI-compatible API to use instead of OpenAI (empty = OpenAI). */
    public $openaiBaseUrl = '';
    /** Photo scans one user may run per day (each one is a paid API call). */
    public $photoScansPerDay = 30;

    /** Minutes a scanned food that is not in the catalogue can still be logged. */
    public $scanItemMinutes = 120;

    /**
     * Legacy shop endpoints (/Cart, /Order, /UserAddress, ...) take a userId.
     * A customer Bearer token is always checked against it. With this on, a
     * request that sends a userId without a token is refused as well; leave it
     * off until every shipped app sends the token.
     */
    public $requireUserToken = false;
}
