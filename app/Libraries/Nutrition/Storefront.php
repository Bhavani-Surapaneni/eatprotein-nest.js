<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Benefits;
use App\Libraries\Nutrition\Engine\HealthScore;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\KitContents;
use App\Libraries\Nutrition\Engine\NutritionEngine;
use App\Libraries\Nutrition\Engine\Portion;

/**
 * What the customer shop screens show: store listings and packs (legacy
 * shop tables, read only) joined with nutrition, grades and benefits. One
 * call per screen, so the app never stitches services together itself.
 */
class Storefront
{
    /** Shop filter chips, in display order. */
    public const FILTERS = ['ALL', 'HIGH_PROTEIN', 'LOW_GI', 'ORGANIC', 'GLUTEN_FREE'];
    public const SORTS = ['relevance', 'price_asc', 'price_desc', 'protein', 'eatprotein_score'];
    /**
     * Product facts shown as icons and used as shop filters. LOW_GI and
     * GLUTEN_FREE are regulated claims: only set when the pack or a lab report states them.
     */
    public const ATTRIBUTES = ['ORGANIC', 'GLUTEN_FREE', 'LOW_GI', 'UNPOLISHED', 'NO_ADDITIVES', 'NATURAL', 'FARM_FRESH', 'VEGAN'];

    private const ORGANIC_NAME = '/\borganic\b/i';
    private const RECIPE_PREVIEW = 3;
    /** A product listed in the store within this many days shows the "NEW" tag. */
    private const NEW_DAYS = 30;
    /** Shown instead of a grade for a kit whose contents cannot be weighed. */
    private const KIT_NOT_RATED = 'Kits with dishes we cannot weigh are not rated; the values are for the whole kit';
    /** Telugu block; extend when other languages are added to the catalog. */
    private const LOCAL_SCRIPT = '/[\x{0C00}-\x{0C7F}]/u';
    private const BRACKETED = '/\s*\(([^()]*)\)\s*$/u';

    /**
     * Legacy product names carry the local name in brackets:
     * "Toor Dal (కందిపప్పు)" -> name "Toor Dal", localName "కందిపప్పు".
     * A stored localName wins; brackets without local script stay in the name.
     */
    public static function splitLocalName(string $fullName, ?string $storedLocalName = null): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', $fullName) ?? $fullName);
        $local = preg_match(self::BRACKETED, $name, $m, PREG_OFFSET_CAPTURE) && preg_match(self::LOCAL_SCRIPT, $m[1][0]) ? $m : null;
        $stored = $storedLocalName === null ? '' : trim($storedLocalName);
        return [
            'name' => $local ? trim(substr($name, 0, $local[0][1])) : $name,
            'localName' => $stored !== '' ? $stored : ($local ? trim($local[1][0]) : null),
        ];
    }

    /** Price the customer pays and the struck-through price, from a legacy pack row. */
    public static function packPricing(array $row): array
    {
        $selling = $row['offerPrice'] > 0 ? $row['offerPrice'] : $row['price'];
        // MRP is rarely filled in; the pre-offer price is shown struck through instead.
        $original = $row['mrp'] > $selling ? $row['mrp'] : ($row['price'] > $selling ? $row['price'] : null);
        return [
            'price' => $selling,
            'mrp' => $original,
            'discountPct' => $original ? Js::round((($original - $selling) * 100) / $original) : 0,
        ];
    }

    /** A label fact on the profile basis -> per 100 g; null stays unknown. */
    private static function per100Fact($value, $basisGrams, int $dp)
    {
        return $value === null ? null : Js::roundTo(($value * 100) / $basisGrams, $dp);
    }

    /** What `share` of one kit holds (1 = the whole kit). Grams are unknown for unweighed kits. */
    private static function kitFacts(array $profile, array $kit, $share = 1): array
    {
        $facts = Portion::scaleFacts($profile, KitContents::kitAmount($kit, $profile) * $share);
        if ($kit['kind'] !== 'WEIGHED') $facts['grams'] = null;
        return $facts;
    }

    private static function toPack(array $row, $servingGrams, ?array $profile, ?array $kit): array
    {
        $grams = KitContents::packGrams($kit, $row['quantity'], $row['measure'], $servingGrams);
        // A counted pack of an unweighed kit is still one whole kit.
        $wholeKit = ($kit['kind'] ?? null) === 'TOTALS' && NutritionEngine::packGrams($row['quantity'], $row['measure']) === null;
        $nutrition = null;
        if ($profile && $grams !== null) $nutrition = Portion::scaleFacts($profile, $grams);
        elseif ($profile && $kit && $wholeKit) $nutrition = self::kitFacts($profile, $kit);
        return array_merge([
            'priceId' => $row['id'],
            'label' => $row['label'],
            'quantity' => $row['quantity'],
            'measure' => $row['measure'],
            // Null when the pack weight is unknown (e.g. "1 pc" without a serving size, or a kit of dishes).
            'grams' => $grams,
            // Everything the whole pack holds; null without nutrition data or a known weight.
            'nutrition' => $nutrition,
        ], self::packPricing($row));
    }

    /** Smallest pack first; packs of unknown weight last. */
    private static function toPacks(array $rows, $servingGrams, ?array $profile, ?array $kit): array
    {
        $packs = array_map(function ($row) use ($servingGrams, $profile, $kit) {
            return self::toPack($row, $servingGrams, $profile, $kit);
        }, $rows);
        usort($packs, function ($a, $b) {
            return (($a['grams'] ?? INF) <=> ($b['grams'] ?? INF)) ?: ($a['price'] <=> $b['price']);
        });
        return $packs;
    }

    /**
     * Weekly / monthly kits: what one kit gives each day, for the whole
     * household and per person. A combo's own days and people beat its name.
     */
    private static function perDay(array $profile, string $name, ?array $kit, ?array $combo): ?array
    {
        $fromName = KitContents::duration($name);
        $comboDays = $combo['days'] ?? ($fromName['days'] ?? null);
        $duration = $comboDays ? ['days' => $comboDays, 'people' => $combo['people'] ?? ($fromName['people'] ?? 1)] : null;
        if (!$duration || !$kit) return null;
        $days = $duration['days'];
        $people = $duration['people'];
        return [
            'days' => $days,
            'people' => $people,
            'total' => self::kitFacts($profile, $kit, 1 / $days),
            'perPerson' => self::kitFacts($profile, $kit, 1 / $days / $people),
        ];
    }

    private static function shopDetails(array $ids): array
    {
        if (!$ids) return [];
        $out = [];
        foreach (Db::rows('SELECT * FROM nutrition_product_shop WHERE product_id IN ' . Db::in($ids), $ids) as $r) {
            $out[(int) $r['product_id']] = [
                'localName' => $r['local_name'],
                'qualityTags' => Db::decode($r['quality_tags']) ?? [],
                'attributes' => Db::decode($r['attributes']) ?? [],
                'badge' => $r['badge'],
            ];
        }
        return $out;
    }

    private const NO_DETAILS = ['localName' => null, 'qualityTags' => [], 'attributes' => [], 'badge' => null];

    private static function images(array $ids): array
    {
        if (!$ids) return [];
        $out = [];
        foreach (Db::rows('SELECT product_id, image_path FROM product_image WHERE product_id IN ' . Db::in($ids) . ' ORDER BY id', $ids) as $r) {
            if (trim((string) $r['image_path']) !== '') $out[(int) $r['product_id']][] = $r['image_path'];
        }
        return $out;
    }

    private static function store(int $storeId): array
    {
        $store = Shop::store($storeId);
        if (!$store) throw ApiError::notFound("Store $storeId not found");
        return $store;
    }

    /** Store listings: available, active products with a pack in this store. */
    private static function listings(int $storeId, array $q): array
    {
        $sql = "SELECT sp.product_id, MAX(sp.stock_availability = 'YES') AS in_stock, MIN(sp.created_at) AS listed_at
            FROM store_product sp JOIN product_nutrition p ON p.id = sp.product_id
            WHERE sp.store_id = ? AND sp.status = 'YES' AND sp.product_availability = 'YES' AND p.status = 'ACTIVE'
              AND EXISTS (SELECT 1 FROM product_price pp WHERE pp.product_id = p.id AND pp.store_id = sp.store_id AND pp.status = 'YES')";
        $binds = [$storeId];
        if ($q['categoryId'] !== null) { $sql .= ' AND p.category_id = ?'; $binds[] = $q['categoryId']; }
        if ($q['subCategoryId'] !== null) { $sql .= ' AND p.subcategory_id = ?'; $binds[] = $q['subCategoryId']; }
        $search = $q['search'] === null ? '' : trim($q['search']);
        if ($search !== '') {
            $sql .= " AND (p.product_name LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM nutrition_product_shop s WHERE s.product_id = p.id AND s.local_name LIKE ? ESCAPE '!'))";
            $like = '%' . Shop::likeEscape($search) . '%';
            $binds[] = $like;
            $binds[] = $like;
        }
        $rows = Db::rows("$sql GROUP BY sp.product_id", $binds);
        $out = [];
        foreach ($rows as $r) {
            $listedAt = $r['listed_at'] ? strtotime($r['listed_at']) : false;
            $out[(int) $r['product_id']] = [
                'inStock' => (bool) $r['in_stock'],
                'isNew' => $listedAt !== false && $listedAt >= time() - self::NEW_DAYS * 86400,
            ];
        }
        return $out;
    }

    /** The user's cart lines in this store, by pack: priceId => { cartId, cartQuantity }. */
    private static function cart(?int $userId, int $storeId, array $productIds): array
    {
        if ($userId === null || !$productIds) return [];
        $rows = Db::rows(
            'SELECT id, price_id, quantity FROM user_cart WHERE user_id = ? AND store_id = ? AND product_id IN ' . Db::in($productIds) . ' ORDER BY id',
            array_merge([$userId, $storeId], array_values($productIds))
        );
        $out = [];
        foreach ($rows as $r) {
            $priceId = (int) $r['price_id'];
            $out[$priceId] = [
                'cartId' => $out[$priceId]['cartId'] ?? (int) $r['id'],
                'cartQuantity' => ($out[$priceId]['cartQuantity'] ?? 0) + (int) $r['quantity'],
            ];
        }
        return $out;
    }

    /** Packs with the user's cart quantity, so the app shows "Add" or the − n + stepper. */
    private static function withCart(array $packs, array $cart): array
    {
        return array_map(function ($pack) use ($cart) {
            return array_merge($pack, $cart[$pack['priceId']] ?? ['cartId' => null, 'cartQuantity' => 0]);
        }, $packs);
    }

    private static function cartQuantity(array $packs): int
    {
        return array_sum(array_column($packs, 'cartQuantity'));
    }

    public static function listProducts(int $storeId, array $q): array
    {
        self::store($storeId);
        $listings = self::listings($storeId, $q);
        $ids = array_keys($listings);
        $products = Shop::products($ids);
        $prices = [];
        foreach (Shop::prices($ids, $storeId) as $p) $prices[$p['productId']][] = $p;
        $details = self::shopDetails($ids);
        $images = self::images($ids);
        $cart = self::cart($q['userId'], $storeId, $ids);

        $cards = [];
        foreach ($listings as $id => $listing) {
            if (!isset($products[$id])) continue;
            $cards[] = self::card($products[$id], $listing, $prices[$id] ?? [], $details[$id] ?? self::NO_DETAILS, $images[$id] ?? [], $cart);
        }
        $filters = array_map(function ($code) use ($cards) {
            return ['code' => $code, 'count' => $code === 'ALL' ? count($cards) : count(array_filter($cards, function ($c) use ($code) { return self::matches($c, $code); }))];
        }, self::FILTERS);

        $shown = Js::filter($cards, function ($c) use ($q) { return self::matches($c, $q['filter']); });
        usort($shown, self::comparator($q['sort']));

        $subCategory = $q['subCategoryId'] === null ? null : Shop::subCategory($q['subCategoryId']);
        return array_merge([
            'subCategory' => $subCategory ? array_merge($subCategory, self::splitLocalName($subCategory['name'])) : null,
            'filters' => $filters,
            'filter' => $q['filter'],
            'sort' => $q['sort'],
        ], NutritionService::paginate($shown, $q['page'], $q['limit']));
    }

    private static function card(array $product, array $listing, array $prices, array $details, array $images, array $cart): array
    {
        $food = Catalog::get($product['id']);
        $names = self::splitLocalName($product['name'], $details['localName']);
        $profile = $food ? array_merge($food['per100g'], ['basisGrams' => 100]) : null;
        $kit = $food['kit'] ?? null;
        $packs = self::withCart(self::toPacks($prices, $food['servingGrams'] ?? null, $profile, $kit), $cart);
        $totalsOnly = ($kit['kind'] ?? null) === 'TOTALS';
        $perKit = $profile && $kit ? self::kitFacts($profile, $kit) : null;
        $pending = HealthScore::PENDING_VERIFICATION;

        return [
            'productId' => $product['id'],
            'name' => $names['name'],
            'localName' => $names['localName'],
            'imagePath' => $product['imagePath'] ?? ($images[0] ?? null),
            'badge' => $details['badge'],
            // Listed in this store within the last NEW_DAYS days: show the "NEW" tag.
            'isNew' => $listing['isNew'],
            'attributes' => $details['attributes'],
            'inStock' => $listing['inStock'],
            // Smallest pack; the card offers it for quick add.
            'pack' => $packs[0] ?? null,
            'packCount' => count($packs),
            // Every pack of this product in the user's cart (0 without userId): "Add" or the − n + stepper.
            'cartQuantity' => self::cartQuantity($packs),
            'nutrition' => $food ? [
                // Null for a kit of dishes that cannot be weighed: show `perKit`.
                'per100g' => $totalsOnly ? null : $food['per100g'],
                'perKit' => $perKit ? [
                    'grams' => $perKit['grams'],
                    'calories' => $perKit['calories'],
                    'protein' => $perKit['protein'],
                    'carbs' => $perKit['carbs'],
                    'fat' => $perKit['fat'],
                ] : null,
                'labels' => $totalsOnly ? [] : $food['labels'],
                'health' => $food['verified'] && !$totalsOnly
                    ? [
                        'verified' => true,
                        'eatProteinScore' => $food['health']['eatProteinScore'],
                        'grade' => $food['health']['grade'],
                        'color' => $food['health']['color'],
                        'label' => $food['health']['label'],
                        'verdict' => $food['health']['verdict'],
                        'nutriScore' => $food['health']['nutriScore'],
                    ]
                    : [
                        'verified' => false,
                        'eatProteinScore' => null,
                        'grade' => $pending['grade'],
                        'color' => $pending['color'],
                        'label' => $pending['label'],
                        'verdict' => $pending['verdict'],
                        'nutriScore' => null,
                    ],
            ] : null,
        ];
    }

    public static function getProduct(int $storeId, int $productId, array $q): array
    {
        $store = self::store($storeId);
        $listing = Db::row(
            "SELECT MAX(sp.stock_availability = 'YES') AS in_stock FROM store_product sp JOIN product_nutrition p ON p.id = sp.product_id
             WHERE sp.store_id = ? AND sp.product_id = ? AND sp.status = 'YES' AND p.status = 'ACTIVE' GROUP BY sp.product_id",
            [$storeId, $productId]
        );
        if (!$listing) throw ApiError::notFound("Product $productId is not sold in this store");

        $product = Shop::findProduct($productId);
        $details = self::shopDetails([$productId])[$productId] ?? self::NO_DETAILS;
        $images = self::images([$productId])[$productId] ?? [];
        $profile = Profiles::find($productId);
        $food = Catalog::get($productId);
        $recipes = Recipes::forProduct($productId, self::RECIPE_PREVIEW);
        $comboRow = Db::row('SELECT days, people FROM nutrition_combo WHERE product_id = ?', [$productId]);
        $combo = $comboRow ? ['days' => Db::int($comboRow['days']), 'people' => Db::int($comboRow['people'])] : null;

        $nutrition = null;
        $kit = $profile ? KitContents::productKit($product['name'], $product['description'], $profile) : null;
        if ($profile) $nutrition = self::nutrition($profile, $product, $food, $kit, $combo);

        $packs = self::withCart(
            self::toPacks(Shop::prices([$productId], $storeId), $profile['servingGrams'] ?? null, $profile, $kit),
            self::cart($q['userId'], $storeId, [$productId])
        );
        $names = self::splitLocalName($product['name'], $details['localName']);
        $subCategory = $product['subCategoryId'] ? ['id' => $product['subCategoryId'], 'name' => $product['subCategoryName']] : null;
        $distance = $q['lat'] === null || $q['lng'] === null
            ? null
            : Js::round(self::distanceKm($q['lat'], $q['lng'], $store['latitude'], $store['longitude']) * 10) / 10;

        return [
            'productId' => $product['id'],
            'name' => $names['name'],
            'localName' => $names['localName'],
            'description' => $product['description'],
            'qualityTags' => $details['qualityTags'],
            'attributes' => $details['attributes'],
            'badge' => $details['badge'],
            'imagePath' => $product['imagePath'] ?? ($images[0] ?? null),
            'images' => Js::unique(array_values(array_filter(array_merge([$product['imagePath']], $images)))),
            'category' => ['id' => $product['categoryId'], 'name' => $product['categoryName']],
            'subCategory' => $subCategory ? array_merge($subCategory, self::splitLocalName((string) $subCategory['name'])) : null,
            'inStock' => (bool) $listing['in_stock'],
            'packs' => $packs,
            'cartQuantity' => self::cartQuantity($packs),
            // Null when the product has no nutrition data yet: show "unavailable", never zeros.
            'nutrition' => $nutrition,
            'delivery' => [
                'storeId' => $store['id'],
                'storeName' => $store['name'],
                'deliveryTime' => $store['deliveryTime'],
                'deliveryCharge' => $store['deliveryCharge'],
                'freeDeliveryMin' => $store['freeDeliveryMin'],
                'distanceKm' => $distance,
            ],
            'recipes' => $recipes,
        ];
    }

    private static function nutrition(array $profile, array $product, ?array $food, ?array $kit, ?array $combo): array
    {
        $report = Catalog::health($profile);
        $verified = Profiles::isVerified($profile);
        // An unweighed kit has only whole-kit totals: no per-100 g, no grade.
        $totalsOnly = ($kit['kind'] ?? null) === 'TOTALS';
        $kitTotal = $kit ? self::kitFacts($profile, $kit) : null;
        $per100 = $totalsOnly ? null : NutritionEngine::per100g($profile);
        $transFat = $profile['transFat'] === null ? null : ($profile['transFat'] * 100) / $profile['basisGrams'];
        $pending = HealthScore::PENDING_VERIFICATION;
        $unrated = HealthScore::UNRATED;

        if ($totalsOnly) {
            $health = [
                'verified' => $verified,
                'notRatedReason' => self::KIT_NOT_RATED,
                'eatProteinScore' => null,
                'grade' => $unrated['grade'],
                'color' => $pending['color'],
                'label' => $unrated['label'],
                'advice' => self::KIT_NOT_RATED,
                'verdict' => ['code' => $unrated['verdict'], 'label' => $unrated['label'], 'summary' => self::KIT_NOT_RATED . '.'],
                'nutriScore' => null,
                'scoreVersion' => $report['scoreVersion'],
                'nova' => $report['nova'],
                'missingFacts' => [],
                'ignoredFacts' => [],
                'highlights' => [],
                'warnings' => [],
                'dataCompleteness' => $report['dataCompleteness'],
            ];
        } else {
            $grade = $verified
                ? [
                    'eatProteinScore' => $report['eatProteinScore'],
                    'grade' => $report['grade'],
                    'color' => $report['color'],
                    'label' => $report['label'],
                    'advice' => $report['advice'],
                    'verdict' => $report['verdict'],
                    'nutriScore' => $report['nutriScore'],
                ]
                : [
                    'eatProteinScore' => null,
                    'grade' => $pending['grade'],
                    'color' => $pending['color'],
                    'label' => $pending['label'],
                    'advice' => $pending['advice'],
                    'verdict' => ['code' => $pending['verdict'], 'label' => $pending['label'], 'summary' => $pending['advice'] . '.'],
                    'nutriScore' => null,
                ];
            $health = array_merge(['verified' => $verified, 'notRatedReason' => null], $grade, [
                'scoreVersion' => $report['scoreVersion'],
                'nova' => $report['nova'],
                'missingFacts' => $report['missingFacts'],
                // Not on the label and left out of the grade: it is based on partial data.
                'ignoredFacts' => $report['ignoredFacts'],
                'highlights' => $report['highlights'],
                'warnings' => $report['warnings'],
                'dataCompleteness' => $report['dataCompleteness'],
            ]);
        }

        return [
            'basisGrams' => 100,
            // "Per 100 ml" for drinks, "per 100 g" for everything else.
            'basisUnit' => !empty($profile['isBeverage']) ? 'ml' : 'g',
            // Null for a kit of dishes that cannot be weighed: show `kit.total` instead.
            'per100g' => $per100,
            'energySplit' => NutritionEngine::energySplit($per100 ?? $kitTotal),
            'labels' => $totalsOnly ? [] : ($food['labels'] ?? []),
            'servingGrams' => $profile['servingGrams'],
            // Kits and combo packs: everything one kit holds (grams null when it cannot be weighed).
            'kit' => $kitTotal ? ['grams' => $kitTotal['grams'], 'total' => $kitTotal] : null,
            // Values entered for a whole pack (more than 100 g): its weight and totals. Kits use `kit`.
            'wholePack' => !$kit && $profile['basisGrams'] > 100
                ? ['grams' => $profile['basisGrams'], 'total' => Portion::scaleFacts($profile, $profile['basisGrams'])]
                : null,
            // One serving / piece; for a kit, the whole kit.
            'perServing' => $kitTotal ?? ($profile['servingGrams'] ? Portion::scaleFacts($profile, $profile['servingGrams']) : null),
            'perDay' => self::perDay($profile, $product['name'], $kit, $combo),
            // Healthy or not only once verified; the nutrition facts are shown either way.
            'health' => $health,
            'micronutrients' => $totalsOnly ? [] : $report['micronutrients'],
            // Low / medium / high for fat, saturated fat, sugars and salt, with their colours.
            'trafficLights' => $totalsOnly ? null : ($report['trafficLights'] ?? null),
            // Per 100 g; for an unweighed kit, per kit.
            'label' => $totalsOnly
                ? [
                    'saturatedFat' => $kitTotal['saturatedFat'] ?? null,
                    'sodium' => $kitTotal['sodium'] ?? null,
                    'transFat' => $kitTotal['transFat'] ?? null,
                    'addedSugar' => $kitTotal['addedSugar'] ?? null,
                    'cholesterol' => $kitTotal['cholesterol'] ?? null,
                    'allergens' => $report['allergens'],
                ]
                : [
                    'saturatedFat' => $report['trafficLights']['saturatedFat']['per100'],
                    'sodium' => $profile['sodium'] === null ? null : Js::round(($profile['sodium'] * 100) / $profile['basisGrams']),
                    'transFat' => $transFat,
                    'addedSugar' => self::per100Fact($profile['addedSugar'], $profile['basisGrams'], 1),
                    'cholesterol' => self::per100Fact($profile['cholesterol'], $profile['basisGrams'], 0),
                    'allergens' => $report['allergens'],
                ],
            'benefits' => $per100 ? Benefits::forProduct($report, $per100, $transFat) : [],
            // Values the nutrition team flagged as doubtful (e.g. cooked values on a dry product).
            'quality' => $food['quality'] ?? [],
            'source' => $profile['source'],
            'isVerified' => $profile['isVerified'],
            'reviewStatus' => $profile['reviewStatus'],
            'lastUpdatedAt' => $profile['updatedAt'],
        ];
    }

    private static function matches(array $card, string $filter): bool
    {
        switch ($filter) {
            case 'HIGH_PROTEIN':
                return in_array('HIGH_PROTEIN', $card['nutrition']['labels'] ?? [], true);
            case 'ORGANIC':
                // The pack name saying "Organic" is the seller's declaration too.
                return in_array('ORGANIC', $card['attributes'], true) || preg_match(self::ORGANIC_NAME, $card['name']);
            case 'LOW_GI':
                return in_array('LOW_GI', $card['attributes'], true);
            case 'GLUTEN_FREE':
                return in_array('GLUTEN_FREE', $card['attributes'], true);
            default:
                return true;
        }
    }

    private static function comparator(string $sort): callable
    {
        // Products without the value go last whatever the direction.
        $by = function (callable $pick, int $dir) {
            return function ($a, $b) use ($pick, $dir) {
                $x = $pick($a);
                $y = $pick($b);
                if ($x === null || $y === null) {
                    return $x === null && $y === null ? Js::localeCompare($a['name'], $b['name']) : ($x === null ? 1 : -1);
                }
                $d = $dir * ($x - $y);
                return ($d > 0 ? 1 : ($d < 0 ? -1 : 0)) ?: Js::localeCompare($a['name'], $b['name']);
            };
        };
        switch ($sort) {
            case 'price_asc':
                return $by(function ($c) { return $c['pack']['price'] ?? null; }, 1);
            case 'price_desc':
                return $by(function ($c) { return $c['pack']['price'] ?? null; }, -1);
            case 'protein':
                return $by(function ($c) { return $c['nutrition']['per100g']['protein'] ?? null; }, -1);
            case 'eatprotein_score':
                return $by(function ($c) { return $c['nutrition']['health']['eatProteinScore'] ?? null; }, -1);
            default:
                // In stock first, then by name.
                return function ($a, $b) {
                    return ((int) $b['inStock'] - (int) $a['inStock']) ?: Js::localeCompare($a['name'], $b['name']);
                };
        }
    }

    /** Great-circle distance in km. */
    private static function distanceKm($lat1, $lng1, $lat2, $lng2): float
    {
        $rad = function ($deg) { return ($deg * M_PI) / 180; };
        $dLat = $rad($lat2 - $lat1);
        $dLng = $rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos($rad($lat1)) * cos($rad($lat2)) * sin($dLng / 2) ** 2;
        return 2 * 6371 * asin(sqrt($a));
    }
}
