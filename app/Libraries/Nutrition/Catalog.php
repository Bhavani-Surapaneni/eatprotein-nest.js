<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Diet;
use App\Libraries\Nutrition\Engine\HealthScore;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\KitContents;
use App\Libraries\Nutrition\Engine\NutritionEngine;

/**
 * Profile analysis shared by every route, and the analysed view of every
 * active product with nutrition data. Rankings and recommendations scan
 * the cached catalog instead of re-reading and re-analysing ~5k rows per
 * request; it is rebuilt every few minutes and right after an edit.
 */
class Catalog
{
    private const CACHE_KEY = 'nutrition_catalog_v1';
    /** @var array|null Per-request copy. */
    private static $foods;

    /** A stored profile as engine input, per 100 g (saved with each score in history). */
    public static function healthInput(array $profile): array
    {
        $factor = 100 / $profile['basisGrams'];
        $scale = function ($v) use ($factor) {
            return $v === null ? null : Js::round($v * $factor * 100) / 100;
        };
        $micronutrients = $profile['micronutrients'] ?? null;
        if (is_array($micronutrients)) {
            $scaled = [];
            foreach ($micronutrients as $code => $v) $scaled[$code] = $scale($v);
            $micronutrients = $scaled;
        }

        return [
            'per100' => NutritionEngine::per100g($profile),
            'saturatedFat' => $scale($profile['saturatedFat'] ?? null),
            'transFat' => $scale($profile['transFat'] ?? null),
            'addedSugar' => $scale($profile['addedSugar'] ?? null),
            'sodium' => $scale($profile['sodium'] ?? null),
            'cholesterol' => $scale($profile['cholesterol'] ?? null),
            'micronutrients' => $micronutrients,
            'ingredients' => $profile['ingredients'] ?? null,
            'additives' => $profile['additives'] ?? [],
            'allergens' => $profile['allergens'] ?? [],
            'novaGroup' => $profile['novaGroup'] ?? null,
            'nutriScoreDeclared' => $profile['nutriScoreDeclared'] ?? null,
            'fruitVegLegumePct' => $profile['fruitVegLegumePct'] ?? null,
            'isBeverage' => !empty($profile['isBeverage']),
            'proteinSource' => $profile['proteinSource'] ?? null,
            'pdcaas' => $profile['pdcaas'] ?? null,
            'servingGrams' => $profile['servingGrams'] ?? null,
            'foodCategory' => $profile['foodCategory'] ?? null,
            // Packaged, loose or freshly prepared: FSSAI's HFSS rule is for packaged food.
            'productForm' => $profile['productForm'] ?? null,
            'provenance' => [
                'source' => $profile['source'] ?? null,
                'verified' => Profiles::isVerified($profile),
                'needsReview' => $profile['needsReview'] ?? null,
            ],
        ];
    }

    /** Full health report (EatProtein Score, grade, colours...) for a profile. */
    public static function health(array $profile, string $version = HealthScore::SCORE_VERSION): array
    {
        // A weekly / monthly pack is graded from its items, not as one mixed food.
        return PackScore::apply($profile, HealthScore::report(self::healthInput($profile), $version));
    }

    /** The full report as a customer may see it: the facts, but no grade until verified. */
    public static function customerReport(array $report, bool $verified): array
    {
        if ($verified) return $report;
        $p = HealthScore::PENDING_VERIFICATION;
        return array_merge($report, [
            'eatProteinScore' => null,
            'grade' => $p['grade'],
            'color' => $p['color'],
            'tone' => 'GREY',
            'label' => $p['label'],
            'advice' => $p['advice'],
            'verdict' => ['code' => $p['verdict'], 'label' => $p['label'], 'summary' => $p['advice'] . '.'],
            'breakdown' => null,
            'nutriScore' => null,
            'who' => null,
            // A pack's item scores stay hidden until the pack is verified, like its grade.
            'pack' => null,
        ]);
    }

    /** What a customer may see of a list badge: no score, grade or verdict until verified. */
    public static function customerFood(array $food): array
    {
        if ($food['verified']) return $food;
        $p = HealthScore::PENDING_VERIFICATION;
        $food['health'] = array_merge($food['health'], [
            'eatProteinScore' => null,
            'grade' => $p['grade'],
            'color' => $p['color'],
            'label' => $p['label'],
            'verdict' => $p['verdict'],
            'nutriScore' => null,
        ]);
        return $food;
    }

    /** Everything the app shows about a product's nutrition. product: id, name, imagePath. */
    public static function analyze(array $profile, array $product, ?string $dietType = null, bool $dietGiven = false): array
    {
        $p100 = NutritionEngine::per100g($profile);
        return [
            'productId' => $product['id'],
            'name' => $product['name'],
            'imagePath' => $product['imagePath'] ?? null,
            'per100g' => $p100,
            'servingGrams' => $profile['servingGrams'],
            'dietType' => $dietGiven ? $dietType : $profile['dietType'],
            'energySplit' => NutritionEngine::energySplit($p100),
            'labels' => NutritionEngine::classify($p100),
            'proteinDensity' => NutritionEngine::proteinDensity($p100),
            'proteinScore' => NutritionEngine::proteinScore($p100),
            'summary' => NutritionEngine::summarize($product['name'], $p100),
            'quality' => NutritionEngine::checkQuality($p100),
            // Score, grade and colour for list screens; the product screen has the full report.
            'health' => HealthScore::badge(self::health($profile)),
            'source' => $profile['source'],
            // Every source behind the values, most used first.
            'sources' => SourceLinks::sourcesOf($profile),
            'isVerified' => $profile['isVerified'],
            // Checked by an admin or approved by a nutrition expert: only then do customers see the grade.
            'verified' => Profiles::isVerified($profile),
            // Auto-filled from an external database by name: an admin should check it.
            'needsReview' => $profile['needsReview'],
            'matchConfidence' => $profile['matchConfidence'],
            'verifiedAt' => $profile['verifiedAt'],
            'lastUpdatedAt' => $profile['updatedAt'],
        ];
    }

    private const CONDIMENTS = '/spice|masala|\boils?\b|pickle|\bghee\b|\bbutter\b(?!\s*milk)/i';
    /** Values describe the dry product (tea leaves, coffee powder), not what is consumed. */
    private const NOT_EATEN_AS_IS = '/\btea\b|\bcoffee\b|\bsalt\b/i';
    // IMPLAUSIBLE_FOR_DRY_FOOD rows are mostly cooked values for dry products:
    // protein per 100 kcal is still right (rankable), portions are not.
    private const UNRANKABLE = ['MACROS_EXCEED_WEIGHT', 'NO_MACROS'];
    private const MEAL_TAGS = ['breakfast' => 'BREAKFAST', 'lunch' => 'LUNCH', 'snacks' => 'SNACKS', 'dinner' => 'DINNER'];

    /** Every analysed food, keyed by product id. */
    public static function all(): array
    {
        if (self::$foods !== null) return self::$foods;
        $cache = \Config\Services::cache();
        $cached = $cache->get(self::CACHE_KEY);
        if (is_array($cached)) return self::$foods = $cached;

        self::$foods = self::load();
        $cache->save(self::CACHE_KEY, self::$foods, (int) config('Nutrition')->catalogTtl);
        return self::$foods;
    }

    public static function get(int $productId): ?array
    {
        return self::all()[$productId] ?? null;
    }

    /** After any nutrition edit. */
    public static function invalidate(): void
    {
        self::$foods = null;
        PackScore::forget();
        \Config\Services::cache()->delete(self::CACHE_KEY);
    }

    private static function load(): array
    {
        $products = Shop::activeProducts();
        $profiles = Profiles::all();
        $tags = Shop::tagNames(array_keys($products));
        $foods = [];

        foreach ($profiles as $profile) {
            $product = $products[$profile['productId']] ?? null;
            if (!$product) continue;

            $dietType = $profile['dietType'] ?? Diet::classify([
                'name' => $product['name'],
                'categoryName' => $product['categoryName'],
                'subCategoryName' => $product['subCategoryName'],
            ]);
            $view = self::analyze($profile, $product, $dietType, true);
            $view['quality'] = array_merge($view['quality'], NutritionEngine::checkPlausibility($view['per100g'], $product['subCategoryName']));
            $meals = [];
            foreach ($tags[$product['id']] ?? [] as $tag) {
                $key = preg_replace('/\s+/', '', strtolower($tag));
                if (isset(self::MEAL_TAGS[$key])) $meals[] = self::MEAL_TAGS[$key];
            }

            $rankable = !Js::some($view['quality'], function ($i) { return in_array($i['code'], self::UNRANKABLE, true); });
            $kit = KitContents::productKit($product['name'], $product['description'], $profile);
            // Whole-kit totals say nothing about 100 g: no "high protein" claim.
            if (($kit['kind'] ?? null) === 'TOTALS') $view['labels'] = [];
            $foods[$product['id']] = array_merge($view, [
                'categoryId' => $product['categoryId'],
                'subCategoryId' => $product['subCategoryId'],
                'meals' => $meals,
                'rankable' => $rankable,
                'kit' => $kit,
                // Only trustworthy, actually-eaten foods are recommended to users.
                'suggestible' => !$view['quality']
                    && !preg_match(self::CONDIMENTS, $product['subCategoryName'] ?? '')
                    && !preg_match(self::NOT_EATEN_AS_IS, $product['name']),
            ]);
        }
        return $foods;
    }
}
