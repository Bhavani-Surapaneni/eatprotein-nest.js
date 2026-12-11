<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\StoreCategory;

/**
 * Products whose nutrition needs an admin: no data, suspicious values or
 * not enough facts for a grade. Most widely stocked first, so the team
 * fixes what customers see most.
 */
class Worklist
{
    /** Values that are wrong, not just incomplete. */
    private const SUSPECT = ['MACROS_EXCEED_WEIGHT', 'NO_MACROS', 'CALORIES_MISMATCH', 'IMPLAUSIBLE_FOR_DRY_FOOD'];
    private const NEEDS_WORK = ['NO_DATA', 'SUSPECT', 'CONFLICT', 'UNRATED', 'REVIEW'];
    /** Admin-friendly wording for the quality checks. */
    private const ISSUE_HINTS = [
        'MACROS_EXCEED_WEIGHT' => 'Values look like whole-pack totals, not per 100 g',
        'NO_MACROS' => 'Protein, carbs and fat are all zero',
    ];

    private static function matchesForm(?string $form, ?string $wanted): bool
    {
        if (!$wanted) return true;
        if ($wanted === 'UNKNOWN') return $form === null;
        if ($wanted === 'LOOSE_OR_FRESH') return $form === 'LOOSE' || $form === 'FRESH_PREPARED';
        return $form === $wanted;
    }

    private static function categoryCounts(array $items): array
    {
        $categories = [];
        foreach ($items as $item) {
            $id = $item['categoryId'];
            $categories[$id] = $categories[$id] ?? ['id' => $id, 'name' => $item['categoryName'], 'count' => 0];
            $categories[$id]['count']++;
        }
        $list = array_values($categories);
        $position = array_flip(array_keys($categories));
        usort($list, function ($a, $b) use ($position) { return ($b['count'] - $a['count']) ?: ($position[$a['id']] - $position[$b['id']]); });
        return $list;
    }

    public static function search(array $items, ?string $q): array
    {
        $search = $q === null ? '' : mb_strtolower(trim($q));
        if ($search === '') return $items;
        return Js::filter($items, function ($item) use ($search) {
            return mb_strpos(mb_strtolower($item['name']), $search) !== false || (string) $item['productId'] === $search;
        });
    }

    public static function worklist(array $q): array
    {
        $items = self::items();
        $wanted = $q['status'] ? [$q['status']] : self::NEEDS_WORK;

        $counts = array_fill_keys(['NO_DATA', 'SUSPECT', 'CONFLICT', 'UNRATED', 'REVIEW', 'RATED'], 0);
        foreach ($items as $item) $counts[$item['status']]++;

        $byStatus = Js::filter($items, function ($item) use ($wanted, $q) {
            return in_array($item['status'], $wanted, true)
                && (!$q['micronutrients'] || ($item['micronutrientCount'] > 0) === ($q['micronutrients'] === 'PRESENT'));
        });
        $forms = array_fill_keys(['PACKAGED', 'LOOSE_OR_FRESH', 'LOOSE', 'FRESH_PREPARED', 'UNKNOWN'], 0);
        foreach ($byStatus as $item) {
            if ($item['productForm'] === 'LOOSE' || $item['productForm'] === 'FRESH_PREPARED') $forms['LOOSE_OR_FRESH']++;
            $forms[$item['productForm'] ?? 'UNKNOWN']++;
        }

        $byForm = Js::filter($byStatus, function ($item) use ($q) { return self::matchesForm($item['productForm'], $q['form']); });
        $filtered = self::search(
            Js::filter($byForm, function ($item) use ($q) { return $q['categoryId'] === null || $item['categoryId'] === $q['categoryId']; }),
            $q['q']
        );
        usort($filtered, function ($a, $b) {
            return ($b['storeCount'] - $a['storeCount']) ?: Js::localeCompare($a['name'], $b['name']);
        });

        return [
            'counts' => $counts,
            'forms' => $forms,
            'categories' => self::categoryCounts($byForm),
        ] + NutritionService::paginate($filtered, $q['page'], $q['limit']);
    }

    /** Every active product with its nutrition status. */
    public static function items(): array
    {
        $products = Shop::activeProducts();
        $profiles = [];
        foreach (Profiles::all() as $p) $profiles[$p['productId']] = $p;
        $foods = Catalog::all();
        $conflicts = SourceLinks::allConflicts();
        $storeCounts = Shop::storeCounts();

        $items = [];
        foreach ($products as $p) {
            $food = $foods[$p['id']] ?? null;
            $profile = $profiles[$p['id']] ?? null;
            $hint = StoreCategory::hint($p['categoryName'], $p['subCategoryName'], $p['name']);
            $micros = $profile['micronutrients'] ?? null;
            $items[] = array_merge([
                'productId' => $p['id'],
                'name' => $p['name'],
                'imagePath' => $p['imagePath'],
                'categoryId' => $p['categoryId'],
                'categoryName' => trim(explode("\n", (string) $p['categoryName'])[0]),
                'storeCount' => $storeCounts[$p['id']] ?? 0,
                // As set by an admin, else a barcode means PACKAGED, else the store category's guess.
                'productForm' => StoreCategory::withProductForm($hint, $profile)['form'],
                'micronutrientCount' => is_array($micros) ? count(array_filter($micros, [Js::class, 'isNumber'])) : 0,
            ], self::classify($food, $conflicts[$p['id']] ?? []));
        }
        return $items;
    }

    private static function classify(?array $food, array $conflicts): array
    {
        if (!$food) {
            return [
                'status' => 'NO_DATA',
                'issues' => [],
                'conflicts' => [],
                'missingFacts' => [],
                'grade' => null,
                'color' => null,
                'source' => null,
                'matchConfidence' => null,
            ];
        }

        $issues = [];
        foreach ($food['quality'] as $issue) {
            if (in_array($issue['code'], self::SUSPECT, true)) {
                $issues[] = ['code' => $issue['code'], 'message' => self::ISSUE_HINTS[$issue['code']] ?? $issue['message']];
            }
        }
        $health = $food['health'];
        // A grade from partial data still needs the missing values from the label.
        $missingFacts = $health['ignoredFacts'] ?: $health['missingFacts'];
        if ($issues) $status = 'SUSPECT';
        elseif ($conflicts) $status = 'CONFLICT';
        elseif ($health['grade'] === 'UNRATED' || $health['ignoredFacts']) $status = 'UNRATED';
        elseif ($food['needsReview']) $status = 'REVIEW';
        else $status = 'RATED';

        return [
            'status' => $status,
            'issues' => $issues,
            'conflicts' => $conflicts,
            'missingFacts' => $missingFacts,
            'grade' => $health['grade'],
            'color' => $health['color'],
            'source' => $food['source'],
            'matchConfidence' => $food['matchConfidence'],
        ];
    }
}
