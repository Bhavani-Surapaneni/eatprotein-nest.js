<?php

namespace App\Libraries\Nutrition;

/**
 * nutrition_profile rows <-> profile arrays (the NestJS NutritionProfile
 * shape): productId, basisGrams, calories ... reviewedAt.
 */
class Profiles
{
    /** camelCase field -> column, for every writable column. */
    public const COLUMNS = [
        'productId' => 'product_id',
        'basisGrams' => 'basis_grams',
        'calories' => 'calories',
        'protein' => 'protein',
        'carbs' => 'carbs',
        'fat' => 'fat',
        'fiber' => 'fiber',
        'sugar' => 'sugar',
        'servingGrams' => 'serving_grams',
        'dietType' => 'diet_type',
        'saturatedFat' => 'saturated_fat',
        'transFat' => 'trans_fat',
        'addedSugar' => 'added_sugar',
        'sodium' => 'sodium',
        'cholesterol' => 'cholesterol',
        'micronutrients' => 'micronutrients',
        'ingredients' => 'ingredients',
        'allergens' => 'allergens',
        'additives' => 'additives',
        'novaGroup' => 'nova_group',
        'nutriScoreDeclared' => 'nutri_score_declared',
        'fruitVegLegumePct' => 'fruit_veg_legume_pct',
        'isBeverage' => 'is_beverage',
        'proteinSource' => 'protein_source',
        'pdcaas' => 'pdcaas',
        'foodCategory' => 'food_category',
        'productForm' => 'product_form',
        'barcode' => 'barcode',
        'brandName' => 'brand_name',
        'sourceRecordId' => 'source_record_id',
        'matchConfidence' => 'match_confidence',
        'needsReview' => 'needs_review',
        'provenance' => 'provenance',
        'source' => 'source',
        'isVerified' => 'is_verified',
        'verifiedAt' => 'verified_at',
        'updatedBy' => 'updated_by',
        'reviewStatus' => 'review_status',
        'reviewNote' => 'review_note',
        'reviewedBy' => 'reviewed_by',
        'reviewedByName' => 'reviewed_by_name',
        'reviewedAt' => 'reviewed_at',
    ];

    private const NUMBERS = [
        'basisGrams', 'calories', 'protein', 'carbs', 'fat', 'fiber', 'sugar', 'servingGrams', 'saturatedFat',
        'transFat', 'addedSugar', 'sodium', 'cholesterol', 'fruitVegLegumePct', 'pdcaas', 'matchConfidence',
    ];
    private const INTS = ['productId', 'novaGroup', 'sourceRecordId'];
    private const BOOLS = ['isBeverage', 'needsReview', 'isVerified'];
    private const JSON = ['micronutrients', 'provenance'];
    private const LISTS = ['allergens', 'additives'];
    private const DATES = ['verifiedAt', 'reviewedAt'];

    public static function fromRow(?array $row): ?array
    {
        if (!$row) return null;
        $p = ['id' => (int) $row['id']];
        foreach (self::COLUMNS as $field => $column) {
            $v = $row[$column] ?? null;
            if (in_array($field, self::NUMBERS, true)) $v = Db::num($v);
            elseif (in_array($field, self::INTS, true)) $v = Db::int($v);
            elseif (in_array($field, self::BOOLS, true)) $v = (bool) $v;
            elseif (in_array($field, self::JSON, true)) $v = Db::decode($v);
            elseif (in_array($field, self::LISTS, true)) $v = Db::decode($v) ?? [];
            elseif (in_array($field, self::DATES, true)) $v = Db::iso($v);
            $p[$field] = $v;
        }
        // An empty JSON object decodes to []: no micronutrients is the same as none.
        if ($p['micronutrients'] === []) $p['micronutrients'] = [];
        $p['createdAt'] = Db::iso($row['created_at']);
        $p['updatedAt'] = Db::iso($row['updated_at']);
        return $p;
    }

    /** Profile fields -> column values (only the fields given). */
    public static function toRow(array $data): array
    {
        $row = [];
        foreach ($data as $field => $v) {
            if (!isset(self::COLUMNS[$field])) continue;
            if (in_array($field, self::BOOLS, true)) $v = $v ? 1 : 0;
            elseif (in_array($field, self::JSON, true)) $v = $v === null ? null : Db::json($v === [] ? new \stdClass() : $v);
            elseif (in_array($field, self::LISTS, true)) $v = Db::json(array_values($v ?? []));
            elseif (in_array($field, self::DATES, true)) $v = $v === null ? null : Db::toDb($v);
            $row[self::COLUMNS[$field]] = $v;
        }
        return $row;
    }

    public static function find(int $productId): ?array
    {
        return self::fromRow(Db::row('SELECT * FROM nutrition_profile WHERE product_id = ?', [$productId]));
    }

    /** Every profile, or those of the given products. */
    public static function all(?array $productIds = null): array
    {
        if ($productIds !== null && !$productIds) return [];
        $rows = $productIds === null
            ? Db::rows('SELECT * FROM nutrition_profile')
            : Db::rows('SELECT * FROM nutrition_profile WHERE product_id IN ' . Db::in($productIds), array_values($productIds));
        return array_map([self::class, 'fromRow'], $rows);
    }

    /** Insert or update by product; returns the saved profile. */
    public static function upsert(int $productId, array $data): array
    {
        $row = self::toRow($data);
        $now = Db::now();
        $exists = Db::row('SELECT id FROM nutrition_profile WHERE product_id = ?', [$productId]);
        if ($exists) {
            $row['updated_at'] = $now;
            Db::conn()->table('nutrition_profile')->where('product_id', $productId)->update($row);
        } else {
            $row += ['product_id' => $productId, 'created_at' => $now, 'updated_at' => $now];
            $row['allergens'] = $row['allergens'] ?? '[]';
            $row['additives'] = $row['additives'] ?? '[]';
            Db::insert('nutrition_profile', $row);
        }
        return self::find($productId);
    }

    public static function update(int $productId, array $data): array
    {
        $row = self::toRow($data);
        $row['updated_at'] = Db::now();
        Db::conn()->table('nutrition_profile')->where('product_id', $productId)->update($row);
        return self::find($productId);
    }

    /** Values an admin checked against the pack, or a nutrition expert approved. */
    public static function isVerified(array $profile): bool
    {
        return !empty($profile['isVerified']) || ($profile['reviewStatus'] ?? null) === 'APPROVED';
    }

    /** Saving new values ends the last expert decision (the decision stays in nutrition_review). */
    public const CLEARED_REVIEW = [
        'reviewStatus' => null,
        'reviewNote' => null,
        'reviewedBy' => null,
        'reviewedByName' => null,
        'reviewedAt' => null,
    ];
}
