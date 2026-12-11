<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Additives;
use App\Libraries\Nutrition\Engine\Diet;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\KitContents;
use App\Libraries\Nutrition\Engine\NutritionEngine;
use App\Libraries\Nutrition\Engine\Portion;
use App\Libraries\Nutrition\Engine\StoreCategory;
use App\Libraries\Nutrition\Engine\Targets;
use App\Libraries\Nutrition\Sources\Merge;

/**
 * Nutrition intelligence over the catalog. Products and packs are the
 * legacy shop tables (read only); this service owns the nutrition tables.
 */
class NutritionService
{
    private const GOAL_SORT = ['MUSCLE_GAIN' => 'protein', 'WEIGHT_LOSS' => 'protein_density', 'MAINTENANCE' => 'protein_score'];

    public static function paginate(array $items, int $page, int $limit): array
    {
        $items = array_values($items);
        return [
            'items' => array_slice($items, ($page - 1) * $limit, $limit),
            'page' => $page,
            'limit' => $limit,
            'total' => count($items),
            'totalPages' => (int) ceil(count($items) / $limit),
        ];
    }

    /** Full nutrition card with the customer-safe health report; storeId adds per-pack nutrition. */
    public static function getProduct(int $productId, ?int $storeId): array
    {
        [$product, $profile] = self::load($productId);
        $cached = Catalog::get($productId);
        $view = array_merge(
            Catalog::analyze($profile, $product, $profile['dietType'] ?? ($cached['dietType'] ?? null), true),
            [
                // Public route: the grade stays hidden until the values are verified.
                'health' => Catalog::customerReport(Catalog::health($profile), Profiles::isVerified($profile)),
                'label' => self::labelFacts($profile),
            ]
        );
        if ($storeId === null) return $view;

        $kit = $cached['kit'] ?? null;
        $view['packs'] = array_map(function ($price) use ($kit, $profile) {
            $grams = KitContents::packGrams($kit, $price['quantity'], $price['measure'], $profile['servingGrams']);
            return [
                'priceId' => $price['id'],
                'label' => $price['label'],
                'grams' => $grams,
                'nutrition' => $grams === null ? null : NutritionEngine::scaleMacros($profile, $grams),
                // Everything on record for the whole pack, vitamins and minerals included.
                'facts' => $grams === null ? null : Portion::scaleFacts($profile, $grams),
            ];
        }, Shop::prices([$productId], $storeId));
        return $view;
    }

    /** Products without nutrition data are simply left out. */
    public static function getProducts(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $food = Catalog::get($id);
            if ($food) $out[] = Catalog::customerFood($food);
        }
        return $out;
    }

    public static function portion(int $productId, array $query): array
    {
        [$product, $profile] = self::load($productId);
        $item = self::resolveItem(['productId' => $productId] + $query, $profile, $product);
        return $item + ['energySplit' => NutritionEngine::energySplit($item['nutrition'])];
    }

    /**
     * Admin save of a product's full label. Additives and allergens found in
     * the ingredient text are added to the declared ones, and the resulting
     * score is recorded in the score history.
     */
    public static function upsert(int $productId, array $dto, array $user): array
    {
        if (Combos::isCombo($productId)) {
            throw ApiError::conflict("Product $productId is a combo: its nutrition is calculated from its contents. Edit the contents instead");
        }
        $product = self::product($productId);
        $existing = Profiles::find($productId);

        // Only a nutrition expert marks values as checked; anyone else's save
        // needs an expert's approval again before customers see a grade.
        if (!Auth::isReviewer($user)) $dto['isVerified'] = false;

        $label = $dto['label'] ?? null;
        $facts = array_diff_key($dto, array_flip(['label', 'isVerified', 'source', 'product', 'fills', 'calculatedFields']));
        $data = array_merge($facts, self::labelData($label, $existing), [
            'source' => $dto['source'] ?? 'MANUAL',
            // An admin saved the label, so any auto-filled values are now checked.
            'needsReview' => false,
            'updatedBy' => $user['sub'],
        ], Profiles::CLEARED_REVIEW);
        if (array_key_exists('isVerified', $dto)) {
            $data['isVerified'] = $dto['isVerified'];
            // Shown to users as "last verified" next to the source.
            $data['verifiedAt'] = $dto['isVerified'] ? Js::iso(time()) : null;
        }

        $saved = Profiles::upsert($productId, $data);
        $provenance = self::savedProvenance($existing, $saved, $user['sub'], $dto['fills'] ?? [], $dto['calculatedFields'] ?? []);
        // Left on "auto": the store category says what the food is (e.g. a loose vegetable).
        $hint = StoreCategory::withProductForm(
            StoreCategory::hint($product['categoryName'], $product['subCategoryName'], $product['name']),
            $saved
        );
        $profile = Profiles::update($productId, array_merge(['provenance' => $provenance], StoreCategory::hintDefaults($hint, $saved)));
        Catalog::invalidate();

        $health = ScoreHistory::record($profile, 'EDIT', $user['sub']);
        Combos::recalculateContaining($productId, $user['sub']);

        return array_merge(Catalog::analyze($profile, $product), ['health' => $health, 'label' => self::labelFacts($profile)]);
    }

    /**
     * Where each saved value came from. Unchanged values keep their origin;
     * a value equal to the record the form was filled from is credited to that
     * record (now linked to the product); anything else was typed by the
     * admin from the source they chose.
     */
    private static function savedProvenance(?array $existing, array $saved, string $userId, array $fills, array $calculatedFields): array
    {
        $record = $saved['sourceRecordId'] ? SourceLinks::findRecord($saved['sourceRecordId']) : null;
        if ($record && $record['id'] !== ($existing['sourceRecordId'] ?? null)) {
            $barcode = $record['source'] === 'OPEN_FOOD_FACTS' && preg_match('/^\d{8,14}$/D', $record['externalId']);
            SourceLinks::link($saved['productId'], [['recordId' => $record['id'], 'kind' => $barcode ? 'BARCODE' : 'ADMIN_PICK', 'confidence' => 1]], $userId);
        }

        // Entries that filled the gaps of the main one were matched by name: linked as such.
        $fillRecords = $fills ? SourceLinks::records(array_map(function ($f) { return $f['recordId']; }, $fills)) : [];
        if ($fillRecords) {
            SourceLinks::link($saved['productId'], array_map(function ($r) use ($fills) {
                $fill = Js::find($fills, function ($f) use ($r) { return $f['recordId'] === $r['id']; });
                return ['recordId' => $r['id'], 'kind' => 'NAME_MATCH', 'confidence' => $fill['confidence']];
            }, $fillRecords), $userId);
        }

        $fromRecord = $record ? Merge::flatten($record['values']) : [];
        $fromFills = array_map(function ($r) { return ['r' => $r, 'flat' => Merge::flatten($r['values'])]; }, $fillRecords);
        // Typed by hand while the form says e.g. "USDA": that value is the admin's.
        $typedSource = $saved['source'] === ($record['source'] ?? null) ? 'MANUAL' : $saved['source'];
        return Merge::provenanceAfterEdit(
            $existing ? Merge::flatten(SourceLinks::profileLabelValues($existing)) : [],
            Merge::flatten(SourceLinks::profileLabelValues($saved)),
            $existing ? SourceLinks::provenanceOf($existing) : [],
            function ($field, $value) use ($record, $fromRecord, $fromFills, $calculatedFields, $typedSource) {
                if ($record && array_key_exists($field, $fromRecord) && Merge::same($fromRecord[$field], $value)) {
                    return ['source' => $record['source'], 'recordId' => $record['id']];
                }
                $fill = Js::find($fromFills, function ($f) use ($field, $value) {
                    return array_key_exists($field, $f['flat']) && Merge::same($f['flat'][$field], $value);
                });
                if ($fill) return ['source' => $fill['r']['source'], 'recordId' => $fill['r']['id']];
                if (in_array($field, $calculatedFields, true)) return ['source' => 'CALCULATED', 'recordId' => null];
                return ['source' => $typedSource, 'recordId' => null];
            }
        );
    }

    /** Raw stored values for the admin edit form. Never 404s: product/profile are null when missing. */
    public static function adminProduct(int $productId): array
    {
        $found = Shop::findProduct($productId);
        $product = $found ? [
            'id' => $found['id'],
            'name' => $found['name'],
            'description' => $found['description'],
            'categoryId' => $found['categoryId'],
            'subCategoryId' => $found['subCategoryId'],
        ] : null;
        $profile = Profiles::find($productId);
        if (!$profile) return ['product' => $product, 'profile' => null, 'health' => null, 'ingredientFacts' => null];

        // Split stored lists so the form edits only what the admin typed;
        // detected entries come back from the ingredient text on every save.
        $detectedAdditives = Additives::extract($profile['ingredients']);
        $detectedAllergens = Additives::detectAllergens($profile['ingredients']);
        return [
            'product' => $product,
            'profile' => $profile,
            'health' => Catalog::health($profile),
            'ingredientFacts' => [
                'detectedAdditives' => $detectedAdditives,
                'extraAdditives' => Js::filter($profile['additives'], function ($c) use ($detectedAdditives) { return !in_array($c, $detectedAdditives, true); }),
                'detectedAllergens' => $detectedAllergens,
                'declaredAllergens' => Js::filter($profile['allergens'], function ($a) use ($detectedAllergens) { return !in_array($a, $detectedAllergens, true); }),
            ],
        ];
    }

    /**
     * Grade a label without saving it, for the admin form's live preview.
     * Fields left on "auto" get the same store-category defaults a save
     * applies (food category; unprocessed for loose vegetables, dal, meat), so
     * the preview grade is the grade customers see after saving.
     */
    public static function previewScore(array $dto): array
    {
        $label = $dto['label'] ?? [];
        $product = $dto['product'] ?? null;
        if ($product && trim((string) ($product['name'] ?? '')) !== '') {
            [$hint] = Enrichment::hintFor(
                $product['categoryId'] ?? null,
                $product['subCategoryId'] ?? null,
                $product['name'],
                $label['productForm'] ?? null,
                $dto['barcode'] ?? null
            );
            $label = array_merge($label, StoreCategory::hintDefaults($hint, [
                'foodCategory' => $label['foodCategory'] ?? null,
                'novaGroup' => $label['novaGroup'] ?? null,
                'ingredients' => $label['ingredients'] ?? null,
                'productForm' => $label['productForm'] ?? null,
            ]));
        }
        $facts = self::ingredientFacts($label, null);
        return Catalog::health([
            // A weekly / monthly pack is graded from the items in its description.
            'packName' => $product['name'] ?? null,
            'packDescription' => $product['description'] ?? null,
            'basisGrams' => $dto['basisGrams'] ?? 100,
            'calories' => $dto['calories'],
            'protein' => $dto['protein'],
            'carbs' => $dto['carbs'],
            'fat' => $dto['fat'],
            'fiber' => $dto['fiber'] ?? null,
            'sugar' => $dto['sugar'] ?? null,
            'servingGrams' => $dto['servingGrams'] ?? null,
            'saturatedFat' => $label['saturatedFat'] ?? null,
            'transFat' => $label['transFat'] ?? null,
            'addedSugar' => $label['addedSugar'] ?? null,
            'sodium' => $label['sodium'] ?? null,
            'cholesterol' => $label['cholesterol'] ?? null,
            'micronutrients' => $label['micronutrients'] ?? null,
            'ingredients' => $label['ingredients'] ?? null,
            'additives' => $facts['additives'] ?? [],
            'allergens' => $facts['allergens'] ?? [],
            'novaGroup' => $label['novaGroup'] ?? null,
            'nutriScoreDeclared' => $label['nutriScoreDeclared'] ?? null,
            'fruitVegLegumePct' => $label['fruitVegLegumePct'] ?? null,
            'isBeverage' => $label['isBeverage'] ?? false,
            'proteinSource' => $label['proteinSource'] ?? null,
            'pdcaas' => $label['pdcaas'] ?? null,
            'foodCategory' => $label['foodCategory'] ?? null,
            'productForm' => $label['productForm'] ?? null,
            'source' => $dto['source'] ?? null,
            'isVerified' => $dto['isVerified'] ?? null,
        ]);
    }

    /** Score changes over time, newest first. */
    public static function scoreHistory(int $productId): array
    {
        // One more than shown, to explain the oldest shown change. The full
        // engine input stays in the database for audits.
        $rows = Db::rows('SELECT * FROM nutrition_score_history WHERE product_id = ? ORDER BY created_at DESC, id DESC LIMIT 51', [$productId]);
        return array_slice(ScoreHistory::withChanges(array_map([ScoreHistory::class, 'fromRow'], $rows)), 0, 50);
    }

    /** Discover / rank foods: filters by category, store, labels, goal. */
    public static function listFoods(array $q): array
    {
        $inStore = $q['storeId'] ? array_flip(Shop::storeProductIds($q['storeId'])) : null;
        // One value keeps its old meaning (EGG = veg + egg); several values = exactly those types.
        $diets = $q['diet'] ? (count($q['diet']) === 1 ? Diet::allowed($q['diet'][0]) : $q['diet']) : null;
        $labels = $q['labels'];

        // Hidden grades before sorting, so "best score" does not reveal them either.
        $foods = [];
        $perCategory = [];   // foods per category under the other filters, for the category chips
        $perSub = [];
        $words = self::searchWords($q['q'] ?? null);
        $nameMatches = function ($name) use ($words) {
            // Every word of the search must be in the name.
            return !$words || !array_filter($words, function ($w) use ($name) { return mb_stripos($name, $w) === false; });
        };
        $keep = function (array $food) use (&$foods, &$perCategory, &$perSub, $q) {
            $perCategory[$food['categoryId']] = ($perCategory[$food['categoryId']] ?? 0) + 1;
            if ($food['subCategoryId'] !== null) $perSub[$food['subCategoryId']] = ($perSub[$food['subCategoryId']] ?? 0) + 1;
            if (
                ($q['categoryId'] === null || $food['categoryId'] === $q['categoryId'])
                && ($q['subCategoryId'] === null || $food['subCategoryId'] === $q['subCategoryId'])
            ) {
                $foods[] = $food;
            }
        };
        $withNutrition = [];
        foreach (Catalog::all() as $food) {
            $food = Catalog::customerFood($food);
            // Values that cannot be per 100 g (e.g. combo packs entered as
            // whole-pack totals) would dominate every ranking.
            if (!$food['rankable']) continue;
            $withNutrition[$food['productId']] = true;
            if (
                $nameMatches($food['name'])
                && ($inStore === null || isset($inStore[$food['productId']]))
                && ($diets === null || in_array($food['dietType'], $diets, true))
                && !array_diff($labels, $food['labels'])
                && ($q['minProtein'] === null || $food['per100g']['protein'] >= $q['minProtein'])
                && ($q['maxCalories'] === null || $food['per100g']['calories'] <= $q['maxCalories'])
            ) {
                $keep($food + ['hasNutrition' => true]);
            }
        }

        // Every other active product is listed too, without nutrition values,
        // so the list is the whole catalogue. Filters on nutrition leave them out.
        $others = [];
        if (!$labels && $q['minProtein'] === null && $q['maxCalories'] === null) {
            foreach (Shop::activeProducts() as $p) {
                if (isset($withNutrition[$p['id']])) continue;
                $diet = Diet::classify(['name' => $p['name'], 'categoryName' => $p['categoryName'], 'subCategoryName' => $p['subCategoryName']]);
                if (
                    $nameMatches($p['name'])
                    && ($inStore === null || isset($inStore[$p['id']]))
                    && ($diets === null || in_array($diet, $diets, true))
                ) {
                    $others[] = [
                        'productId' => $p['id'],
                        'name' => $p['name'],
                        'imagePath' => $p['imagePath'],
                        'categoryId' => $p['categoryId'],
                        'subCategoryId' => $p['subCategoryId'],
                        'categoryName' => $p['categoryName'] === null ? null : trim(preg_split('/\R/', trim($p['categoryName']))[0]),
                        // Stored as "English\n(Telugu)"; the list shows the English line.
                        'subCategoryName' => $p['subCategoryName'] === null ? null : trim(preg_split('/\R/', trim($p['subCategoryName']))[0]),
                        'dietType' => $diet,
                        'hasNutrition' => false,
                        'per100g' => null,
                        'health' => null,
                        'labels' => [],
                    ];
                }
            }
        }
        $withValues = $foods;
        $foods = [];
        foreach ($others as $o) $keep($o);
        $withoutValues = $foods;
        usort($withoutValues, function ($a, $b) { return Js::localeCompare($a['name'], $b['name']); });
        $foods = $withValues;

        // Every category of the admin panel, for the filter chips.
        // A switched-off category or sub-category is shown only while it still has products.
        $categories = [];
        foreach (Shop::categories() as $c) {
            $subs = [];
            foreach ($c['subCategories'] as $s) {
                $s['count'] = $perSub[$s['id']] ?? 0;
                if ($s['active'] || $s['count'] > 0) $subs[] = $s;
            }
            $c['subCategories'] = $subs;
            $c['count'] = $perCategory[$c['id']] ?? 0;
            if ($c['active'] || $c['count'] > 0) $categories[] = $c;
        }

        $sort = $q['sort'] ?? ($q['goal'] ? self::GOAL_SORT[$q['goal']] : 'protein_score');
        usort($foods, self::comparator($sort));
        $foods = array_merge($foods, $withoutValues);   // foods without values come last
        return self::paginate($foods, $q['page'], $q['limit']) + ['sort' => $sort, 'categories' => $categories];
    }

    /** Words of a search text, lower case. */
    private static function searchWords(?string $text): array
    {
        return array_values(array_filter(preg_split('/\s+/u', trim((string) $text)), function ($w) { return $w !== ''; }));
    }

    private static function comparator(string $sort): callable
    {
        $by = function (callable $pick, int $dir) {
            return function ($a, $b) use ($pick, $dir) {
                $d = $dir * ($pick($a) - $pick($b));
                return ($d > 0 ? 1 : ($d < 0 ? -1 : 0)) ?: Js::localeCompare($a['name'], $b['name']);
            };
        };
        switch ($sort) {
            case 'protein':
                return $by(function ($f) { return $f['per100g']['protein']; }, -1);
            case 'eatprotein_score':
                // Unrated products last
                return $by(function ($f) { return $f['health']['eatProteinScore'] ?? -1; }, -1);
            case 'protein_density':
                return $by(function ($f) { return $f['proteinDensity']; }, -1);
            case 'calories_asc':
                return $by(function ($f) { return $f['per100g']['calories']; }, 1);
            case 'calories_desc':
                return $by(function ($f) { return $f['per100g']['calories']; }, -1);
            default:
                return $by(function ($f) { return $f['proteinScore']; }, -1);
        }
    }

    public static function calculateMeal(array $dto): array
    {
        $resolved = array_map(function ($item) { return self::resolveItem($item); }, $dto['items']);
        $totals = NutritionEngine::sumMacros(array_map(function ($r) { return $r['nutrition']; }, $resolved));
        $result = [
            'items' => $resolved,
            'totals' => $totals,
            // Every fact summed over the items; `incompleteFacts` lists those some items lack.
            'totalFacts' => Portion::sumFacts(array_map(function ($r) { return $r['facts']; }, $resolved)),
            'energySplit' => NutritionEngine::energySplit($totals),
            'proteinDensity' => NutritionEngine::proteinDensity($totals),
            'proteinScore' => NutritionEngine::proteinScore($totals),
        ];
        if ($dto['profile']) {
            $targets = Targets::daily($dto['profile']);
            $result['targets'] = $targets;
            $result['coverage'] = Targets::coverage($totals, $targets);
        }
        return $result;
    }

    /** Catalog rows whose nutrition data looks wrong, for cleanup by admins. */
    public static function dataQuality(array $q): array
    {
        $foods = Catalog::all();
        $flagged = [];
        $counts = [];
        foreach ($foods as $food) {
            foreach ($food['quality'] as $issue) $counts[$issue['code']] = ($counts[$issue['code']] ?? 0) + 1;
            $match = $q['code']
                ? Js::some($food['quality'], function ($i) use ($q) { return $i['code'] === $q['code']; })
                : count($food['quality']) > 0;
            if ($match) {
                $flagged[] = [
                    'productId' => $food['productId'],
                    'name' => $food['name'],
                    'per100g' => $food['per100g'],
                    'issues' => $food['quality'],
                    'source' => $food['source'],
                ];
            }
        }
        usort($flagged, function ($a, $b) { return $a['productId'] - $b['productId']; });
        return ['counts' => $counts] + self::paginate($flagged, $q['page'], $q['limit']);
    }

    /** Turns a meal item (grams of a product, N packs or N servings) into macros and full facts. */
    public static function resolveItem(array $item, ?array $knownProfile = null, ?array $knownProduct = null): array
    {
        $quantity = $item['quantity'] ?? 1;

        if (isset($item['priceId'])) {
            $price = Shop::findPrice($item['priceId']);
            if (!$price || (isset($item['productId']) && $price['productId'] !== $item['productId'])) {
                throw ApiError::notFound("Pack {$item['priceId']} not found");
            }
            [$product, $profile] = $knownProfile && $knownProduct ? [$knownProduct, $knownProfile] : self::load($price['productId']);

            $kit = Catalog::get($product['id'])['kit'] ?? null;
            $perPack = KitContents::packGrams($kit, $price['quantity'], $price['measure'], $profile['servingGrams']);
            if ($perPack === null) {
                throw ApiError::unprocessable(($kit['kind'] ?? null) === 'TOTALS'
                    ? "Kit {$product['id']} has whole-kit totals but no weight; enter the kit weight to log it"
                    : "Weight of pack \"{$price['label']}\" is unknown; set servingGrams for product {$product['id']}");
            }

            $grams = $perPack * $quantity;
            return [
                'productId' => $product['id'],
                'name' => $product['name'],
                'priceId' => $price['id'],
                'label' => $price['label'],
                'quantity' => $quantity,
                'grams' => $grams,
                'nutrition' => NutritionEngine::scaleMacros($profile, $grams),
                'facts' => Portion::scaleFacts($profile, $grams),
            ];
        }

        if (!isset($item['productId']) || (!isset($item['grams']) && !isset($item['quantity']))) {
            throw ApiError::badRequest('Each item needs productId + grams, productId + quantity (servings), or priceId');
        }
        [$product, $profile] = $knownProfile && $knownProduct ? [$knownProduct, $knownProfile] : self::load($item['productId']);

        $grams = $item['grams'] ?? null;
        if ($grams === null) {
            if (!$profile['servingGrams']) {
                throw ApiError::unprocessable("Serving size unknown for product {$product['id']}; send grams instead");
            }
            $grams = $profile['servingGrams'] * $quantity;
        }

        return [
            'productId' => $product['id'],
            'name' => $product['name'],
            'quantity' => $quantity,
            'grams' => $grams,
            'nutrition' => NutritionEngine::scaleMacros($profile, $grams),
            'facts' => Portion::scaleFacts($profile, $grams),
        ];
    }

    /** The product, or 404. */
    public static function product(int $productId): array
    {
        $product = Shop::findProduct($productId);
        if (!$product) throw ApiError::notFound("Product $productId not found");
        return $product;
    }

    /** [product, profile]; 404 when either is missing. */
    public static function load(int $productId): array
    {
        $product = self::product($productId);
        $profile = Profiles::find($productId);
        if (!$profile) throw ApiError::notFound("No nutrition data for product $productId");
        return [$product, $profile];
    }

    /** Label DTO -> profile columns. Omitted fields stay unchanged. */
    private static function labelData(?array $label, ?array $existing): array
    {
        if (!$label) return [];
        $data = $label;
        foreach (self::ingredientFacts($label, $existing) as $key => $value) {
            if ($value !== null) $data[$key] = $value;
        }
        return $data;
    }

    /**
     * Additives and allergens = declared + found in the ingredient text.
     * Recomputed only when the ingredients or the lists are being changed.
     */
    private static function ingredientFacts(array $label, ?array $existing): array
    {
        $ingredients = array_key_exists('ingredients', $label) ? $label['ingredients'] : ($existing['ingredients'] ?? null);
        $changed = function (string $field) use ($label) {
            return array_key_exists('ingredients', $label) || array_key_exists($field, $label);
        };
        $declaredAdditives = Js::filter(array_map([Additives::class, 'normalize'], $label['additives'] ?? $existing['additives'] ?? []), function ($c) {
            return $c !== null;
        });
        $declaredAllergens = $label['allergens'] ?? $existing['allergens'] ?? [];

        return [
            'additives' => $changed('additives')
                ? Js::sortStrings(Js::unique(array_merge($declaredAdditives, Additives::extract($ingredients))))
                : null,
            'allergens' => $changed('allergens')
                ? Js::unique(array_merge($declaredAllergens, Additives::detectAllergens($ingredients)))
                : null,
        ];
    }

    /** Raw label facts for the product screen, per 100 g. */
    private static function labelFacts(array $profile): array
    {
        $factor = 100 / $profile['basisGrams'];
        $scale = function ($v) use ($factor) {
            return $v === null ? null : Js::round($v * $factor * 100) / 100;
        };
        return [
            'saturatedFat' => $scale($profile['saturatedFat']),
            'transFat' => $scale($profile['transFat']),
            'addedSugar' => $scale($profile['addedSugar']),
            'sodium' => $scale($profile['sodium']),
            'cholesterol' => $scale($profile['cholesterol']),
            'ingredients' => $profile['ingredients'],
            'brandName' => $profile['brandName'],
            'barcode' => $profile['barcode'],
            'isBeverage' => $profile['isBeverage'],
            'productForm' => $profile['productForm'],
        ];
    }
}
