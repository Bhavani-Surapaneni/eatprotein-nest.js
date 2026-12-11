<?php

namespace App\Libraries\Nutrition;

/**
 * The "Recommended Protein Packs" row on the Family Protein Planner: products
 * an admin picks (nutrition_family_pack), each with the pack size "Add to Cart"
 * adds, priced like the storefront (Storefront::packPricing).
 */
class FamilyPacks
{
    /** Active packs in order, ready for the planner card row. */
    public static function forPlanner(): array
    {
        $rows = Db::rows(
            "SELECT f.*, p.product_name, p.image_path AS product_image, p.status AS product_status
             FROM nutrition_family_pack f JOIN product_nutrition p ON p.id = f.product_id
             WHERE f.active = 1 AND p.status = 'ACTIVE'
             ORDER BY f.sort_order, f.id"
        );
        $out = [];
        foreach ($rows as $r) {
            $price = self::price((int) $r['product_id'], $r['price_id'] !== null ? (int) $r['price_id'] : null);
            if (!$price) continue; // nothing on sale: leave the card out
            $out[] = self::present($r, $price);
        }
        return $out;
    }

    /** Every pack, active or not, for the admin screen. */
    public static function all(): array
    {
        $rows = Db::rows(
            'SELECT f.*, p.product_name, p.image_path AS product_image, p.status AS product_status
             FROM nutrition_family_pack f LEFT JOIN product_nutrition p ON p.id = f.product_id
             ORDER BY f.sort_order, f.id'
        );
        return array_map(function ($r) {
            $price = self::price((int) $r['product_id'], $r['price_id'] !== null ? (int) $r['price_id'] : null);
            return self::present($r, $price) + ['active' => (bool) $r['active'], 'sortOrder' => (int) $r['sort_order']];
        }, $rows);
    }

    /** Replaces the whole list (order = list order). Each pack must point at an existing product. */
    public static function replace(array $packs): array
    {
        $ids = array_values(array_unique(array_column($packs, 'productId')));
        $found = array_keys(Shop::products($ids));
        $missing = array_values(array_diff($ids, $found));
        if ($missing) throw ApiError::badRequest('Products not on this platform: ' . implode(', ', $missing));

        Db::transaction(function () use ($packs) {
            Db::exec('DELETE FROM nutrition_family_pack');
            $now = Db::now();
            foreach ($packs as $i => $p) {
                Db::insert('nutrition_family_pack', [
                    'product_id' => $p['productId'],
                    'price_id' => $p['priceId'] ?? null,
                    'title' => $p['title'] ?? null,
                    'subtitle' => $p['subtitle'] ?? null,
                    'image_path' => $p['imagePath'] ?? null,
                    'badge' => $p['badge'] ?? null,
                    'tags' => Db::json($p['tags'] ?? []),
                    'sort_order' => $i,
                    'active' => isset($p['active']) ? (int) $p['active'] : 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
        return self::all();
    }

    /** The chosen pack size, or the cheapest active one: [priceId, quantity, price, mrp, discountPct] or null. */
    private static function price(int $productId, ?int $priceId): ?array
    {
        $rows = Db::rows(
            "SELECT id, quantity, price, offer_price, mrp FROM product_price
             WHERE product_id = ? AND status = 'YES'" . ($priceId !== null ? ' AND id = ?' : ''),
            $priceId !== null ? [$productId, $priceId] : [$productId]
        );
        $best = null;
        foreach ($rows as $r) {
            $pricing = Storefront::packPricing([
                'offerPrice' => (float) $r['offer_price'],
                'price' => (float) $r['price'],
                'mrp' => (float) $r['mrp'],
            ]);
            if ($pricing['price'] <= 0) continue;
            if ($best === null || $pricing['price'] < $best['price']) {
                $best = ['priceId' => (int) $r['id'], 'quantity' => trim((string) $r['quantity'])] + $pricing;
            }
        }
        return $best;
    }

    private static function present(array $r, ?array $price): array
    {
        $name = Storefront::splitLocalName((string) ($r['product_name'] ?? ''))['name'];
        $image = trim((string) ($r['image_path'] ?: ($r['product_image'] ?? '')));
        return [
            'id' => (int) $r['id'],
            'productId' => (int) $r['product_id'],
            'priceId' => $price['priceId'] ?? null,
            'name' => $r['title'] ?: $name,
            'subtitle' => $r['subtitle'],
            'imagePath' => $image === '' ? null : $image,
            'badge' => $r['badge'],
            'tags' => Db::decode($r['tags']) ?: [],
            'quantity' => $price['quantity'] ?? null,
            'price' => $price['price'] ?? null,
            'mrp' => $price['mrp'] ?? null,
            'discountPct' => $price['discountPct'] ?? 0,
        ];
    }
}
