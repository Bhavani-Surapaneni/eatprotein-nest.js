<?php

namespace App\Libraries\Nutrition;

/**
 * Read-only access to the legacy shop tables, in the shape of the
 * platform's commerce models. The platform import treated `status` as the
 * only soft delete (deleted_at holds default timestamps), so "live" means
 * status YES / ACTIVE.
 */
class Shop
{
    private const LIVE = "IN ('YES', 'ACTIVE')";

    private static function product(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => trim((string) $r['product_name']),
            'description' => trim((string) ($r['description'] ?? '')) === '' ? null : trim((string) $r['description']),
            'imagePath' => trim((string) ($r['image_path'] ?? '')) === '' ? null : trim((string) $r['image_path']),
            'categoryId' => (int) $r['category_id'],
            'subCategoryId' => isset($r['subcategory_id']) && (int) $r['subcategory_id'] && ($r['sub_category_name'] ?? null) !== null ? (int) $r['subcategory_id'] : null,
            'categoryName' => $r['category_name'] ?? null,
            'subCategoryName' => $r['sub_category_name'] ?? null,
            'isActive' => in_array($r['status'] ?? null, ['YES', 'ACTIVE'], true),
        ];
    }

    private const PRODUCT_SELECT = 'SELECT p.id, p.product_name, p.description, p.image_path, p.category_id, p.subcategory_id, p.status,
        c.name AS category_name, s.name AS sub_category_name
        FROM product_nutrition p
        LEFT JOIN category c ON c.id = p.category_id
        LEFT JOIN sub_category s ON s.id = p.subcategory_id';

    /** One product (active or not); null when it does not exist. */
    public static function findProduct(int $id): ?array
    {
        $row = Db::row(self::PRODUCT_SELECT . ' WHERE p.id = ?', [$id]);
        return $row ? self::product($row) : null;
    }

    /** Products by id (active or not), keyed by id. */
    public static function products(array $ids): array
    {
        if (!$ids) return [];
        $out = [];
        foreach (Db::rows(self::PRODUCT_SELECT . ' WHERE p.id IN ' . Db::in($ids), array_values($ids)) as $r) {
            $p = self::product($r);
            $out[$p['id']] = $p;
        }
        return $out;
    }

    /** Every active product, keyed by id. */
    public static function activeProducts(): array
    {
        $out = [];
        foreach (Db::rows(self::PRODUCT_SELECT . " WHERE p.status = 'ACTIVE' ORDER BY p.id") as $r) {
            $p = self::product($r);
            $out[$p['id']] = $p;
        }
        return $out;
    }

    /** Active products whose name contains `search` (or with that id), by name. */
    public static function searchProducts(string $search, int $limit): array
    {
        $binds = ['%' . self::likeEscape($search) . '%'];
        $byId = '';
        if (preg_match('/^\d+$/', $search)) {
            $byId = ' OR p.id = ?';
            $binds[] = (int) $search;
        }
        $binds[] = $limit;
        $rows = Db::rows(self::PRODUCT_SELECT . " WHERE p.status = 'ACTIVE' AND (p.product_name LIKE ? ESCAPE '!'$byId) ORDER BY p.product_name LIMIT ?", $binds);
        return array_map([self::class, 'product'], $rows);
    }

    public static function likeEscape(string $text): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);
    }

    /** Meal tags of products (breakfast, lunch...), keyed by product id. */
    public static function tagNames(array $productIds): array
    {
        if (!$productIds) return [];
        $out = [];
        $rows = Db::rows(
            'SELECT DISTINCT pt.product_id, t.name FROM product_tag pt JOIN tag t ON t.id = pt.tag_id WHERE pt.product_id IN ' . Db::in($productIds),
            array_values($productIds)
        );
        foreach ($rows as $r) $out[(int) $r['product_id']][] = $r['name'];
        return $out;
    }

    /** Stores currently listing each product (a proxy for popularity). */
    public static function storeCounts(): array
    {
        $out = [];
        foreach (Db::rows('SELECT product_id, COUNT(DISTINCT store_id) AS n FROM store_product WHERE status = \'YES\' GROUP BY product_id') as $r) {
            $out[(int) $r['product_id']] = (int) $r['n'];
        }
        return $out;
    }

    /** Products a store currently sells (available and in stock). */
    public static function storeProductIds(int $storeId): array
    {
        $rows = Db::rows(
            "SELECT DISTINCT product_id FROM store_product WHERE store_id = ? AND status = 'YES' AND product_availability = 'YES' AND stock_availability = 'YES'",
            [$storeId]
        );
        return array_map(function ($r) { return (int) $r['product_id']; }, $rows);
    }

    private static function price(array $r): array
    {
        $money = function ($v) { return is_numeric(trim((string) $v)) ? (float) trim((string) $v) : 0.0; };
        return [
            'id' => (int) $r['id'],
            'productId' => (int) $r['product_id'],
            'storeId' => (int) $r['store_id'],
            'label' => trim((string) $r['quantity']),
            'quantity' => is_numeric($r['qty']) ? (float) $r['qty'] : 0.0,
            'measure' => trim((string) $r['measure']),
            'mrp' => $money($r['mrp']),
            'price' => $money($r['price']),
            'offerPrice' => $money($r['offer_price']),
            'isActive' => ($r['status'] ?? null) === 'YES',
        ];
    }

    /** A pack (price row), live or not; null when missing. */
    public static function findPrice(int $id): ?array
    {
        $row = Db::row('SELECT * FROM product_price WHERE id = ?', [$id]);
        return $row ? self::price($row) : null;
    }

    public static function pricesById(array $ids): array
    {
        if (!$ids) return [];
        $out = [];
        foreach (Db::rows('SELECT * FROM product_price WHERE id IN ' . Db::in($ids), array_values($ids)) as $r) {
            $p = self::price($r);
            $out[$p['id']] = $p;
        }
        return $out;
    }

    /** Live packs of products, optionally in one store, smallest quantity first. */
    public static function prices(array $productIds, ?int $storeId = null): array
    {
        if (!$productIds) return [];
        $sql = "SELECT * FROM product_price WHERE status = 'YES' AND product_id IN " . Db::in($productIds);
        $binds = array_values($productIds);
        if ($storeId !== null) {
            $sql .= ' AND store_id = ?';
            $binds[] = $storeId;
        }
        return array_map([self::class, 'price'], Db::rows($sql . ' ORDER BY qty, id', $binds));
    }

    /**
     * The live categories of the admin panel in its order, each with its live
     * sub-categories: [{ id, name, subCategories: [{ id, name, nameLocal }] }].
     * A sub-category name is stored as "English\n(Telugu)".
     */
    public static function categories(): array
    {
        $subs = [];
        // Switched-off ones are returned too, flagged `active`: the caller keeps those that still have products.
        foreach (Db::rows("SELECT id, category_id, name, status FROM sub_category ORDER BY sort_order, id") as $r) {
            $parts = preg_split('/\R/', trim($r['name']), 2);
            $subs[(int) $r['category_id']][] = [
                'id' => (int) $r['id'],
                'name' => trim($parts[0]),
                'nameLocal' => isset($parts[1]) ? trim($parts[1], " ()\t") : null,
                'active' => $r['status'] === 'ACTIVE',
            ];
        }
        return array_map(function ($r) use ($subs) {
            return [
                'id' => (int) $r['id'],
                'name' => trim($r['name']),
                'active' => $r['status'] === 'YES',
                'subCategories' => $subs[(int) $r['id']] ?? [],
            ];
        }, Db::rows("SELECT id, name, status FROM category ORDER BY sort_order, id"));
    }

    public static function categoryName(?int $id): ?string
    {
        if (!$id) return null;
        $row = Db::row('SELECT name FROM category WHERE id = ?', [$id]);
        return $row['name'] ?? null;
    }

    public static function subCategory(?int $id): ?array
    {
        if (!$id) return null;
        $row = Db::row('SELECT id, name, category_id, status FROM sub_category WHERE id = ?', [$id]);
        return $row ? ['id' => (int) $row['id'], 'name' => $row['name'], 'categoryId' => (int) $row['category_id']] : null;
    }

    public static function store(int $id): ?array
    {
        $r = Db::row("SELECT * FROM store WHERE id = ? AND status " . self::LIVE, [$id]);
        if (!$r) return null;
        return [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'deliveryTime' => ($r['delivery_time'] ?? '') === '' ? null : $r['delivery_time'],
            'deliveryCharge' => (float) ($r['delivery_charge'] ?? 0),
            'freeDeliveryMin' => (float) ($r['free_delivery_min'] ?? 0),
            'latitude' => (float) ($r['latitude'] ?? 0),
            'longitude' => (float) ($r['longitude'] ?? 0),
        ];
    }

    /** A user's display name, for review records. */
    public static function userName(string $userId): ?string
    {
        if (!preg_match('/^\d+$/', $userId)) return null;
        $r = Db::row('SELECT name, email, phone FROM user WHERE id = ?', [(int) $userId]);
        if (!$r) return null;
        foreach (['name', 'email', 'phone'] as $f) {
            if (trim((string) $r[$f]) !== '') return trim((string) $r[$f]);
        }
        return null;
    }
}
