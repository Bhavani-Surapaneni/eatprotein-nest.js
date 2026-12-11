<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Combo;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\KitContents;
use App\Libraries\Nutrition\Engine\NutritionEngine;

/**
 * Combos and weekly / monthly packs built from catalog products. The pack's
 * nutrition is never typed in: it is summed from the items (Engine/Combo.php)
 * on every save, and again whenever an item's nutrition is edited,
 * auto-filled or reviewed.
 */
class Combos
{
    private static function combo(int $productId): ?array
    {
        $row = Db::row('SELECT * FROM nutrition_combo WHERE product_id = ?', [$productId]);
        if (!$row) return null;
        $items = array_map(function ($i) {
            return [
                'productId' => (int) $i['product_id'],
                'priceId' => Db::int($i['price_id']),
                'grams' => Db::num($i['grams']),
                'quantity' => (float) $i['quantity'],
            ];
        }, Db::rows('SELECT * FROM nutrition_combo_item WHERE combo_id = ? ORDER BY sort_order, id', [$productId]));
        return [
            'productId' => (int) $row['product_id'],
            'days' => Db::int($row['days']),
            'people' => Db::int($row['people']),
            'problem' => $row['problem'],
            'updatedAt' => Db::iso($row['updated_at']),
            'items' => $items,
        ];
    }

    /** Products to add to a combo, with their packs (and pack weights) and nutrition status. */
    public static function searchProducts(array $q): array
    {
        // Filtered on their nutrition below.
        $products = Shop::searchProducts(trim($q['search']), $q['ready'] ? 300 : $q['limit']);
        $ids = array_map(function ($p) { return $p['id']; }, $products);
        $profiles = [];
        foreach (Profiles::all($ids) as $p) $profiles[$p['productId']] = $p;
        $combos = $ids ? array_flip(array_map('intval', array_column(Db::rows('SELECT product_id FROM nutrition_combo WHERE product_id IN ' . Db::in($ids), $ids), 'product_id'))) : [];
        $prices = self::pricesByProduct($ids);

        $all = array_map(function ($product) use ($profiles, $combos, $prices) {
            $profile = $profiles[$product['id']] ?? null;
            // What the grade still needs (sugars, saturated fat, sodium...).
            $missing = $profile ? Catalog::health($profile)['missingFacts'] : [];
            $verified = $profile && Profiles::isVerified($profile);
            return [
                'id' => $product['id'],
                'name' => $product['name'],
                'imagePath' => $product['imagePath'],
                'hasNutrition' => (bool) $profile,
                'verified' => $verified,
                'missing' => $missing,
                // Verified and complete: adds to a pack without anything to fill in.
                'ready' => $verified && !$missing,
                'servingGrams' => $profile['servingGrams'] ?? null,
                'per100g' => $profile ? NutritionEngine::per100g($profile) : null,
                'isCombo' => isset($combos[$product['id']]),
                'packs' => self::packsOf($product, $prices[$product['id']] ?? [], $profile),
            ];
        }, $products);
        $items = $q['ready'] ? array_slice(Js::filter($all, function ($p) { return $p['ready']; }), 0, $q['limit']) : $all;
        return [
            'items' => $items,
            // Matches left out by `ready` (so the admin knows to look wider).
            'hidden' => $q['ready'] ? count(array_filter($all, function ($p) { return !$p['ready']; })) : 0,
        ];
    }

    private static function pricesByProduct(array $ids): array
    {
        $out = [];
        foreach (Shop::prices($ids) as $price) $out[$price['productId']][] = $price;
        return $out;
    }

    /** The combo's contents and its nutrition worked out from them; `combo` null when it has none. */
    public static function get(int $productId): array
    {
        $product = Shop::findProduct($productId);
        if (!$product) throw ApiError::notFound("Product $productId is not on this platform yet; save the product first");
        $combo = self::combo($productId);
        $profile = Profiles::find($productId);
        $fromName = KitContents::duration($product['name']);
        $calculation = $combo ? self::calculate($combo['items']) : null;
        if ($calculation) {
            // Pack sizes of each item, so the admin can switch between them.
            $ids = array_map(function ($i) { return $i['productId']; }, $calculation['items']);
            $products = Shop::products($ids);
            $profiles = [];
            foreach (Profiles::all($ids) as $p) $profiles[$p['productId']] = $p;
            $prices = self::pricesByProduct($ids);
            foreach ($calculation['items'] as &$row) {
                $item = $products[$row['productId']] ?? null;
                $row['packs'] = $item ? self::packsOf($item, $prices[$item['id']] ?? [], $profiles[$item['id']] ?? null) : [];
            }
            unset($row);
        }

        return array_merge(
            [
                'productId' => $productId,
                'name' => $product['name'],
                'combo' => $combo ? [
                    'days' => $combo['days'],
                    'people' => $combo['people'],
                    // Why the saved nutrition is not up to date with the items; null when it is.
                    'problem' => $combo['problem'],
                    'updatedAt' => $combo['updatedAt'],
                ] : null,
                // Days and people read from the name, used when the combo sets none.
                'fromName' => $fromName,
            ],
            $calculation ?? ['items' => [], 'problems' => [], 'nutrition' => null],
            [
                'saved' => $profile ? [
                    'source' => $profile['source'],
                    'verified' => Profiles::isVerified($profile),
                    'reviewStatus' => $profile['reviewStatus'],
                    'updatedAt' => $profile['updatedAt'],
                ] : null,
            ]
        );
    }

    /** Nutrition of a list of items, without saving (live preview while the combo is built). */
    public static function calculate(array $items): array
    {
        $resolved = self::resolve($items);
        if ($resolved['problems'] || !$resolved['parts']) {
            return ['items' => $resolved['rows'], 'problems' => $resolved['problems'], 'nutrition' => null];
        }
        $result = Combo::nutrition($resolved['parts']);
        $verified = Js::every($resolved['parts'], function ($p) { return Profiles::isVerified($p['profile']); });
        $health = Catalog::health(array_merge($result['values'], [
            'nutriScoreDeclared' => null,
            'fruitVegLegumePct' => null,
            'source' => 'COMBO_CONTENTS',
            'isVerified' => $verified,
        ]));
        return [
            'items' => $resolved['rows'],
            'problems' => $resolved['problems'],
            'nutrition' => [
                // Whole pack.
                'total' => array_merge($result['values'], ['micronutrients' => $result['values']['micronutrients'] ?? []]),
                'per100g' => NutritionEngine::per100g($result['values']),
                // What each item adds.
                'items' => $result['items'],
                'assumedZero' => $result['assumedZero'],
                'unknown' => $result['unknown'],
                // Vitamins / minerals some items do not list: the pack has at least the amount shown.
                'partial' => $result['partial'],
                // True when every item's nutrition is verified; the pack's grade is then shown to customers.
                'verified' => $verified,
                'health' => $health,
            ],
        ];
    }

    /** Replaces the combo's contents and recalculates its nutrition. */
    public static function save(int $productId, array $dto, array $user): array
    {
        if (!Shop::findProduct($productId)) throw ApiError::notFound("Product $productId not found");
        self::assertNoCycle($productId, array_map(function ($i) { return $i['productId']; }, $dto['items']));

        Db::transaction(function () use ($productId, $dto, $user) {
            $now = Db::now();
            if (Db::row('SELECT product_id FROM nutrition_combo WHERE product_id = ?', [$productId])) {
                Db::exec('UPDATE nutrition_combo SET days = ?, people = ?, updated_by = ?, updated_at = ? WHERE product_id = ?',
                    [$dto['days'], $dto['people'], $user['sub'], $now, $productId]);
            } else {
                Db::insert('nutrition_combo', [
                    'product_id' => $productId, 'days' => $dto['days'], 'people' => $dto['people'],
                    'updated_by' => $user['sub'], 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            Db::exec('DELETE FROM nutrition_combo_item WHERE combo_id = ?', [$productId]);
            foreach (array_values($dto['items']) as $sortOrder => $item) {
                Db::insert('nutrition_combo_item', [
                    'combo_id' => $productId,
                    'product_id' => $item['productId'],
                    'price_id' => $item['priceId'],
                    'grams' => $item['priceId'] === null ? $item['grams'] : null,
                    'quantity' => $item['quantity'],
                    'sort_order' => $sortOrder,
                ]);
            }
        });
        self::recalculate($productId, $user['sub']);
        return self::get($productId);
    }

    /**
     * Stops building the product's nutrition from contents. The last
     * calculated values stay, and can be edited by hand from now on.
     */
    public static function remove(int $productId): void
    {
        Db::exec('DELETE FROM nutrition_combo WHERE product_id = ?', [$productId]);
    }

    public static function isCombo(int $productId): bool
    {
        return (bool) Db::row('SELECT 1 AS yes FROM nutrition_combo WHERE product_id = ?', [$productId]);
    }

    /** Every combo's product id (kept out of the external-database auto-fill). */
    public static function comboIds(): array
    {
        return array_map('intval', array_column(Db::rows('SELECT product_id FROM nutrition_combo'), 'product_id'));
    }

    /** Recalculates every combo holding the product, after its nutrition changed. */
    public static function recalculateContaining(int $productId, ?string $userId, array $path = []): void
    {
        foreach (Db::rows('SELECT DISTINCT combo_id FROM nutrition_combo_item WHERE product_id = ?', [$productId]) as $r) {
            self::recalculate((int) $r['combo_id'], $userId, $path);
        }
    }

    /**
     * Sums the combo's items into its nutrition profile. When an item has no
     * nutrition or no weight the profile is left as it was and the reason is
     * kept on the combo; it is filled in as soon as the item is fixed.
     */
    public static function recalculate(int $comboId, ?string $userId, array $path = []): void
    {
        // Cycles are refused on save; this only guards against old data.
        if (in_array($comboId, $path, true)) return;
        $combo = self::combo($comboId);
        if (!$combo) return;

        $resolved = self::resolve($combo['items']);
        $problems = $resolved['problems'];
        if (!$resolved['parts'] && !$problems) $problems[] = 'Add at least one product';
        if ($problems) {
            Db::exec('UPDATE nutrition_combo SET problem = ? WHERE product_id = ?', [implode('; ', $problems), $comboId]);
            return;
        }

        $values = Combo::nutrition($resolved['parts'])['values'];
        $verified = Js::every($resolved['parts'], function ($p) { return Profiles::isVerified($p['profile']); });
        $existing = Profiles::find($comboId);

        if (!$existing || $existing['source'] !== 'COMBO_CONTENTS' || self::differs($existing, $values)) {
            $data = array_merge($values, [
                // Pack-label fields of a kit entered by hand do not describe the contents.
                'nutriScoreDeclared' => null,
                'fruitVegLegumePct' => null,
                'source' => 'COMBO_CONTENTS',
                // Verified when every item is: the sum of checked values is checked.
                'isVerified' => $verified,
                'verifiedAt' => $verified ? Js::iso(time()) : null,
                'sourceRecordId' => null,
                'matchConfidence' => null,
                'provenance' => null,
                'needsReview' => false,
                'updatedBy' => $userId,
            ], Profiles::CLEARED_REVIEW);
            $profile = Profiles::upsert($comboId, $data);
            ScoreHistory::record($profile, 'COMBO', $userId);
        } elseif ($existing['isVerified'] !== $verified) {
            Profiles::update($comboId, ['isVerified' => $verified, 'verifiedAt' => $verified ? Js::iso(time()) : null]);
        }

        Db::exec('UPDATE nutrition_combo SET problem = NULL WHERE product_id = ?', [$comboId]);
        Catalog::invalidate();
        // A combo can itself be an item of a bigger pack.
        self::recalculateContaining($comboId, $userId, array_merge($path, [$comboId]));
    }

    /** Each item's product, nutrition and grams in one pack. */
    private static function resolve(array $items): array
    {
        $ids = Js::unique(array_map(function ($i) { return $i['productId']; }, $items));
        $priceIds = array_values(array_filter(array_map(function ($i) { return $i['priceId'] ?? null; }, $items), function ($id) { return $id !== null; }));
        $products = Shop::products($ids);
        $profiles = [];
        foreach (Profiles::all($ids) as $p) $profiles[$p['productId']] = $p;
        $prices = Shop::pricesById($priceIds);

        $rows = [];
        $parts = [];
        $problems = [];
        foreach ($items as $item) {
            $product = $products[$item['productId']] ?? null;
            $profile = $profiles[$item['productId']] ?? null;
            $priceId = $item['priceId'] ?? null;
            $price = $priceId === null ? null : ($prices[$priceId] ?? null);
            $row = [
                'productId' => $item['productId'],
                'name' => $product['name'] ?? null,
                'priceId' => $priceId,
                'packLabel' => $price['label'] ?? null,
                'grams' => $item['grams'] ?? null,
                'quantity' => $item['quantity'],
                'totalGrams' => null,
                'estimated' => false,
                'hasNutrition' => (bool) $profile,
                'verified' => $profile && Profiles::isVerified($profile),
            ];

            if (!$product) {
                $rows[] = $row;
                $problems[] = "Product {$item['productId']} is not on this platform (or was deleted)";
                continue;
            }
            if ($priceId !== null && ($price['productId'] ?? null) !== $product['id']) {
                $rows[] = $row;
                $problems[] = "Pack $priceId is not a pack of {$product['name']}: pick it again";
                continue;
            }

            // Grams of one unit: the pack's weight, the grams entered, or one serving.
            $weight = $price ? self::packWeight($product, $profile, $price) : null;
            $unit = $weight ? $weight['grams'] : ($item['grams'] ?? ($profile['servingGrams'] ?? null));
            $row['estimated'] = !empty($weight['estimated']);
            $row['totalGrams'] = $unit === null ? null : Js::round($unit * $item['quantity'] * 10) / 10;
            $rows[] = $row;

            if (!$profile) {
                $problems[] = "{$product['name']} has no nutrition yet: add it on that product first";
            } elseif ($row['totalGrams'] === null || $row['totalGrams'] <= 0) {
                $problems[] = $price
                    ? "Weight of {$product['name']} \"{$price['label']}\" is unknown: enter grams instead, or set its serving size"
                    : "Enter the grams of {$product['name']} (it has no serving size)";
            } else {
                $parts[] = [
                    'name' => $product['name'],
                    'grams' => $row['totalGrams'],
                    'profile' => $profile,
                    'health' => Catalog::health($profile),
                    'dietType' => $profile['dietType'] ?? (Catalog::get($product['id'])['dietType'] ?? null),
                ];
            }
        }
        return ['rows' => $rows, 'parts' => $parts, 'problems' => $problems];
    }

    /** A combo cannot hold itself, directly or through another combo. */
    private static function assertNoCycle(int $comboId, array $itemIds): void
    {
        $seen = [];
        $level = Js::unique($itemIds);
        while ($level) {
            if (in_array($comboId, $level, true)) {
                throw ApiError::badRequest('A combo cannot contain itself (directly or inside another combo)');
            }
            foreach ($level as $id) $seen[$id] = true;
            $rows = Db::rows('SELECT DISTINCT product_id FROM nutrition_combo_item WHERE combo_id IN ' . Db::in($level), $level);
            $level = array_values(array_filter(array_map('intval', array_column($rows, 'product_id')), function ($id) use ($seen) { return !isset($seen[$id]); }));
        }
    }

    /**
     * Grams of one pack: its weight, or count x the product's serving size.
     * Counted packs of a product without a serving size get the usual weight
     * kits use ("Eggs 30 Nos" = 30 x 50 g), marked as estimated.
     */
    private static function packWeight(array $product, ?array $profile, array $price): array
    {
        $kit = $profile ? KitContents::productKit($product['name'], $product['description'], $profile) : null;
        $grams = $profile
            ? KitContents::packGrams($kit, $price['quantity'], $price['measure'], $profile['servingGrams'])
            : NutritionEngine::packGrams($price['quantity'], $price['measure']);
        if ($grams !== null || $kit) return ['grams' => $grams, 'estimated' => false];
        $usual = KitContents::itemGrams("{$product['name']} {$price['label']}");
        return ['grams' => $usual, 'estimated' => $usual !== null];
    }

    /** Each pack size of a product once ("500g" and "500 g" in many stores), lightest first. */
    private static function packsOf(array $product, array $prices, ?array $profile): array
    {
        $unique = [];
        foreach ($prices as $price) $unique[preg_replace('/\s+/', '', mb_strtolower($price['label']))] = $price;
        $packs = array_map(function ($price) use ($product, $profile) {
            return array_merge(['priceId' => $price['id'], 'label' => $price['label']], self::packWeight($product, $profile, $price));
        }, array_values($unique));
        usort($packs, function ($a, $b) {
            return ($a['grams'] ?? INF) <=> ($b['grams'] ?? INF);
        });
        return $packs;
    }

    /** Same values whatever the key order. */
    private static function canonical($value): string
    {
        $sort = function ($v) use (&$sort) {
            if (!is_array($v)) return $v;
            $isList = $v === [] || array_keys($v) === range(0, count($v) - 1);
            if (!$isList) ksort($v);
            return array_map($sort, $v);
        };
        return json_encode($sort($value));
    }

    private static function differs(array $existing, array $values): bool
    {
        foreach ($values as $key => $after) {
            $before = $existing[$key] ?? null;
            if (Js::isNumber($before) && Js::isNumber($after)) {
                if (abs($before - $after) > 1e-6) return true;
                continue;
            }
            if (is_array($before) && $before === [] && $after === null) continue;
            if (self::canonical($before) !== self::canonical($after)) return true;
        }
        return false;
    }
}
