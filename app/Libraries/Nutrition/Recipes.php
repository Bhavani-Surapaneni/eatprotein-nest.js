<?php

namespace App\Libraries\Nutrition;

/** Recipe ideas shown on product screens, entered by the content team. */
class Recipes
{
    private const COLUMNS = [
        'name' => 'name',
        'imagePath' => 'image_path',
        'imageCredit' => 'image_credit',
        'cookMinutes' => 'cook_minutes',
        'servings' => 'servings',
        'description' => 'description',
        'ingredients' => 'ingredients',
        'steps' => 'steps',
        'isActive' => 'is_active',
    ];

    private static function fromRow(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'imagePath' => $r['image_path'],
            'imageCredit' => $r['image_credit'],
            'cookMinutes' => (int) $r['cook_minutes'],
            'servings' => Db::int($r['servings']),
            'description' => $r['description'],
            'ingredients' => Db::decode($r['ingredients']) ?? [],
            'steps' => Db::decode($r['steps']) ?? [],
            'isActive' => (bool) $r['is_active'],
            'updatedBy' => $r['updated_by'],
            'createdAt' => Db::iso($r['created_at']),
            'updatedAt' => Db::iso($r['updated_at']),
            'deletedAt' => Db::iso($r['deleted_at']),
        ];
    }

    private static function card(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'imagePath' => $r['image_path'],
            'cookMinutes' => (int) $r['cook_minutes'],
            'servings' => Db::int($r['servings']),
        ];
    }

    /** Recipe cards for a product screen. */
    public static function forProduct(int $productId, int $limit): array
    {
        $from = 'FROM nutrition_recipe_product rp JOIN nutrition_recipe r ON r.id = rp.recipe_id
            WHERE rp.product_id = ? AND r.deleted_at IS NULL AND r.is_active = 1';
        $rows = Db::rows("SELECT r.* $from ORDER BY rp.sort_order, r.name LIMIT ?", [$productId, $limit]);
        $total = (int) Db::row("SELECT COUNT(*) AS n $from", [$productId])['n'];
        return ['items' => array_map([self::class, 'card'], $rows), 'total' => $total];
    }

    public static function get(int $id): array
    {
        $row = Db::row('SELECT * FROM nutrition_recipe WHERE id = ? AND deleted_at IS NULL AND is_active = 1', [$id]);
        if (!$row) throw ApiError::notFound("Recipe $id not found");
        return self::fromRow($row);
    }

    /** Admin list, including inactive recipes. */
    public static function list(array $q): array
    {
        $where = 'r.deleted_at IS NULL';
        $binds = [];
        if ($q['q']) {
            $where .= " AND r.name LIKE ? ESCAPE '!'";
            $binds[] = '%' . Shop::likeEscape($q['q']) . '%';
        }
        if ($q['productId']) {
            $where .= ' AND EXISTS (SELECT 1 FROM nutrition_recipe_product rp WHERE rp.recipe_id = r.id AND rp.product_id = ?)';
            $binds[] = $q['productId'];
        }
        $total = (int) Db::row("SELECT COUNT(*) AS n FROM nutrition_recipe r WHERE $where", $binds)['n'];
        $rows = Db::rows(
            "SELECT r.* FROM nutrition_recipe r WHERE $where ORDER BY r.updated_at DESC, r.id DESC LIMIT ? OFFSET ?",
            array_merge($binds, [$q['limit'], ($q['page'] - 1) * $q['limit']])
        );

        $ids = array_map(function ($r) { return (int) $r['id']; }, $rows);
        $links = $ids ? Db::rows('SELECT recipe_id, product_id FROM nutrition_recipe_product WHERE recipe_id IN ' . Db::in($ids) . ' ORDER BY sort_order', $ids) : [];
        $names = Shop::products(array_values(array_unique(array_map(function ($l) { return (int) $l['product_id']; }, $links))));
        $byRecipe = [];
        foreach ($links as $l) {
            $byRecipe[(int) $l['recipe_id']][] = ['id' => (int) $l['product_id'], 'name' => $names[(int) $l['product_id']]['name'] ?? null];
        }

        return [
            'items' => array_map(function ($r) use ($byRecipe) {
                return self::fromRow($r) + ['products' => $byRecipe[(int) $r['id']] ?? []];
            }, $rows),
            'page' => $q['page'],
            'limit' => $q['limit'],
            'total' => $total,
            'totalPages' => (int) ceil($total / $q['limit']),
        ];
    }

    private static function toRow(array $data): array
    {
        $row = [];
        foreach ($data as $field => $v) {
            if (!isset(self::COLUMNS[$field])) continue;
            if ($field === 'ingredients' || $field === 'steps') $v = Db::json(array_values($v ?? []));
            if ($field === 'isActive') $v = $v ? 1 : 0;
            $row[self::COLUMNS[$field]] = $v;
        }
        return $row;
    }

    private static function linkProducts(int $recipeId, array $productIds): void
    {
        Db::exec('DELETE FROM nutrition_recipe_product WHERE recipe_id = ?', [$recipeId]);
        foreach (array_values($productIds) as $sortOrder => $productId) {
            Db::insert('nutrition_recipe_product', ['recipe_id' => $recipeId, 'product_id' => $productId, 'sort_order' => $sortOrder]);
        }
    }

    public static function create(array $dto, array $user): array
    {
        self::assertProducts($dto['productIds']);
        $now = Db::now();
        $id = Db::transaction(function () use ($dto, $user, $now) {
            $id = Db::insert('nutrition_recipe', self::toRow($dto) + [
                'ingredients' => '[]', 'steps' => '[]', 'is_active' => 1,
                'updated_by' => $user['sub'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            self::linkProducts($id, $dto['productIds']);
            return $id;
        });
        return self::fromRow(Db::row('SELECT * FROM nutrition_recipe WHERE id = ?', [$id]));
    }

    public static function update(int $id, array $dto, array $user): array
    {
        self::findForAdmin($id);
        if (isset($dto['productIds'])) self::assertProducts($dto['productIds']);
        Db::transaction(function () use ($id, $dto, $user) {
            Db::conn()->table('nutrition_recipe')->where('id', $id)->update(self::toRow($dto) + ['updated_by' => $user['sub'], 'updated_at' => Db::now()]);
            // Passing productIds replaces the linked products.
            if (isset($dto['productIds'])) self::linkProducts($id, $dto['productIds']);
        });
        return self::fromRow(Db::row('SELECT * FROM nutrition_recipe WHERE id = ?', [$id]));
    }

    public static function remove(int $id, array $user): void
    {
        self::findForAdmin($id);
        $now = Db::now();
        Db::exec('UPDATE nutrition_recipe SET deleted_at = ?, is_active = 0, updated_by = ?, updated_at = ? WHERE id = ?', [$now, $user['sub'], $now, $id]);
    }

    private static function findForAdmin(int $id): array
    {
        $row = Db::row('SELECT * FROM nutrition_recipe WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$row) throw ApiError::notFound("Recipe $id not found");
        return $row;
    }

    private static function assertProducts(array $productIds): void
    {
        if (!$productIds) throw ApiError::badRequest('Link the recipe to at least one product');
        $found = Shop::products($productIds);
        $missing = array_values(array_filter($productIds, function ($id) use ($found) { return !isset($found[$id]); }));
        if ($missing) throw ApiError::badRequest('Products not on this platform: ' . implode(', ', $missing));
    }
}
