<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Js;

/**
 * Nutrition experts check every product's nutrition and approve or reject
 * it. Approval marks the values verified for customers; every decision is
 * kept with the expert's name.
 */
class Review
{
    /**
     * Who stands behind the values, for the expert review filter: USDA,
     * FatSecret, the FSSAI pack label (Open Food Facts is crowd-copied pack
     * labels) or the EatProtein team.
     */
    public const SOURCE_GROUPS = [
        'USDA' => ['USDA'],
        'FATSECRET' => ['FATSECRET'],
        'FSSAI' => ['PRODUCT_LABEL', 'OPEN_FOOD_FACTS'],
        'EATPROTEIN' => ['MANUAL', 'LAB_TESTED', 'LEGACY_IMPORT', 'ICMR_NIN', 'INDIAN_RECIPE', 'COMBO_CONTENTS'],
    ];

    public static function sourceGroup(?string $source): ?string
    {
        foreach (self::SOURCE_GROUPS as $group => $sources) {
            if (in_array($source ?? '', $sources, true)) return $group;
        }
        return null;
    }

    /** Products with nutrition data, filtered by review state and source. */
    public static function list(array $q): array
    {
        $items = Worklist::items();
        $profiles = [];
        foreach (Profiles::all() as $p) $profiles[$p['productId']] = $p;

        $rows = [];
        foreach ($items as $item) {
            $profile = $profiles[$item['productId']] ?? null;
            if (!$profile || $item['status'] === 'NO_DATA') continue;
            $rows[] = array_merge($item, [
                'sourceGroup' => self::sourceGroup($item['source']),
                'isVerified' => $profile['isVerified'],
                'review' => $profile['reviewStatus'] ?? 'PENDING',
                'reviewNote' => $profile['reviewNote'],
                'reviewedByName' => $profile['reviewedByName'],
                'reviewedAt' => $profile['reviewedAt'],
            ]);
        }

        $inReview = function ($r) use ($q) { return $q['review'] === 'ALL' || $r['review'] === $q['review']; };
        $bySource = Js::filter($rows, function ($r) use ($q) { return !$q['source'] || $r['sourceGroup'] === $q['source']; });
        $wanted = Js::filter($bySource, $inReview);

        $counts = ['PENDING' => 0, 'APPROVED' => 0, 'REJECTED' => 0, 'ALL' => count($bySource)];
        foreach ($bySource as $r) $counts[$r['review']]++;
        $sourceCounts = array_fill_keys(array_keys(self::SOURCE_GROUPS), 0);
        foreach ($rows as $r) if ($r['sourceGroup'] && $inReview($r)) $sourceCounts[$r['sourceGroup']]++;

        $categories = [];
        foreach ($wanted as $r) {
            $id = $r['categoryId'];
            $categories[$id] = $categories[$id] ?? ['id' => $id, 'name' => $r['categoryName'], 'count' => 0];
            $categories[$id]['count']++;
        }
        $categoryList = array_values($categories);
        usort($categoryList, function ($a, $b) { return $b['count'] - $a['count']; });

        $filtered = Worklist::search(
            Js::filter($wanted, function ($r) use ($q) { return $q['categoryId'] === null || $r['categoryId'] === $q['categoryId']; }),
            $q['q']
        );
        // Latest decision first; products waiting: most widely stocked first.
        $time = function ($r) { return $r['reviewedAt'] ? strtotime($r['reviewedAt']) : 0; };
        usort($filtered, function ($a, $b) use ($time) {
            return ($time($b) - $time($a)) ?: ($b['storeCount'] - $a['storeCount']) ?: Js::localeCompare($a['name'], $b['name']);
        });

        return ['counts' => $counts, 'sourceCounts' => $sourceCounts, 'categories' => $categoryList]
            + NutritionService::paginate($filtered, $q['page'], $q['limit']);
    }

    private static function fromRow(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'productId' => (int) $r['product_id'],
            'status' => $r['status'],
            'note' => $r['note'],
            'source' => $r['source'],
            'score' => Db::int($r['score']),
            'grade' => $r['grade'],
            'reviewedBy' => $r['reviewed_by'],
            'reviewedByName' => $r['reviewed_by_name'],
            'createdAt' => Db::iso($r['created_at']),
        ];
    }

    /** Every decision on a product, latest first. */
    public static function history(int $productId): array
    {
        return array_map([self::class, 'fromRow'], Db::rows(
            'SELECT * FROM nutrition_review WHERE product_id = ? ORDER BY created_at DESC, id DESC',
            [$productId]
        ));
    }

    /**
     * Records the expert's decision on the values as stored now. Approving
     * marks them verified for customers; rejecting removes the verified mark.
     */
    public static function decide(int $productId, string $status, ?string $note, array $user): array
    {
        $profile = Profiles::find($productId);
        if (!$profile) throw ApiError::notFound("Product $productId has no nutrition data to review");

        $reviewedByName = $user['name'] ?? null ?: Shop::userName($user['sub']);
        $health = Catalog::health($profile);
        $now = Db::now();
        $approved = $status === 'APPROVED';
        $reviewNote = $note === null || trim($note) === '' ? null : trim($note);

        $id = Db::transaction(function () use ($productId, $status, $reviewNote, $profile, $health, $user, $reviewedByName, $now, $approved) {
            $id = Db::insert('nutrition_review', [
                'product_id' => $productId,
                'status' => $status,
                'note' => $reviewNote,
                'source' => $profile['source'],
                'score' => $health['breakdown']['score'],
                'grade' => $health['grade'],
                'reviewed_by' => $user['sub'],
                'reviewed_by_name' => $reviewedByName,
                'created_at' => $now,
            ]);
            Db::conn()->table('nutrition_profile')->where('product_id', $productId)->update([
                'review_status' => $status,
                'review_note' => $reviewNote,
                'reviewed_by' => $user['sub'],
                'reviewed_by_name' => $reviewedByName,
                'reviewed_at' => $now,
                'is_verified' => $approved ? 1 : 0,
                'verified_at' => $approved ? $now : null,
                // An expert looked at it: no longer "auto-filled, please check".
                'needs_review' => 0,
                'updated_at' => $now,
            ]);
            return $id;
        });
        Catalog::invalidate();
        // Combos holding the product are verified only while all their items are.
        Combos::recalculateContaining($productId, $user['sub']);

        return self::fromRow(Db::row('SELECT * FROM nutrition_review WHERE id = ?', [$id]));
    }
}
