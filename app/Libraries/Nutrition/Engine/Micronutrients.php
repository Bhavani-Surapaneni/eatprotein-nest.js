<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Vitamins and minerals admins can enter from a label. Amounts are stored
 * per profile basis in the unit listed here, keyed by code.
 *
 * `rda` is the adult reference (ICMR-NIN 2020, sedentary adult man), which
 * FSSAI labelling uses for "% RDA". Nutrition team: verify before launch.
 */
class Micronutrients
{
    public const ALL = [
        'vitaminA' => ['name' => 'Vitamin A', 'unit' => 'µg', 'rda' => 1000, 'group' => 'VITAMIN'],
        'vitaminD' => ['name' => 'Vitamin D', 'unit' => 'µg', 'rda' => 15, 'group' => 'VITAMIN'],
        'vitaminE' => ['name' => 'Vitamin E', 'unit' => 'mg', 'rda' => 10, 'group' => 'VITAMIN'],
        'vitaminC' => ['name' => 'Vitamin C', 'unit' => 'mg', 'rda' => 80, 'group' => 'VITAMIN'],
        'thiamine' => ['name' => 'Thiamine (B1)', 'unit' => 'mg', 'rda' => 1.4, 'group' => 'VITAMIN'],
        'riboflavin' => ['name' => 'Riboflavin (B2)', 'unit' => 'mg', 'rda' => 2.0, 'group' => 'VITAMIN'],
        'niacin' => ['name' => 'Niacin (B3)', 'unit' => 'mg', 'rda' => 14, 'group' => 'VITAMIN'],
        'vitaminB6' => ['name' => 'Vitamin B6', 'unit' => 'mg', 'rda' => 1.9, 'group' => 'VITAMIN'],
        'folate' => ['name' => 'Folate', 'unit' => 'µg', 'rda' => 300, 'group' => 'VITAMIN'],
        'vitaminB12' => ['name' => 'Vitamin B12', 'unit' => 'µg', 'rda' => 2.5, 'group' => 'VITAMIN'],
        'vitaminK' => ['name' => 'Vitamin K', 'unit' => 'µg', 'rda' => 55, 'group' => 'VITAMIN'],
        'pantothenicAcid' => ['name' => 'Pantothenic acid (B5)', 'unit' => 'mg', 'rda' => 5, 'group' => 'VITAMIN'],
        'biotin' => ['name' => 'Biotin (B7)', 'unit' => 'µg', 'rda' => 40, 'group' => 'VITAMIN'],
        // No ICMR-NIN value: US adequate intake (adult man).
        'choline' => ['name' => 'Choline', 'unit' => 'mg', 'rda' => 550, 'group' => 'VITAMIN'],
        'calcium' => ['name' => 'Calcium', 'unit' => 'mg', 'rda' => 1000, 'group' => 'MINERAL'],
        'iron' => ['name' => 'Iron', 'unit' => 'mg', 'rda' => 19, 'group' => 'MINERAL'],
        'zinc' => ['name' => 'Zinc', 'unit' => 'mg', 'rda' => 17, 'group' => 'MINERAL'],
        'magnesium' => ['name' => 'Magnesium', 'unit' => 'mg', 'rda' => 440, 'group' => 'MINERAL'],
        'potassium' => ['name' => 'Potassium', 'unit' => 'mg', 'rda' => 3500, 'group' => 'MINERAL'],
        'phosphorus' => ['name' => 'Phosphorus', 'unit' => 'mg', 'rda' => 1000, 'group' => 'MINERAL'],
        'iodine' => ['name' => 'Iodine', 'unit' => 'µg', 'rda' => 150, 'group' => 'MINERAL'],
        'selenium' => ['name' => 'Selenium', 'unit' => 'µg', 'rda' => 40, 'group' => 'MINERAL'],
        'copper' => ['name' => 'Copper', 'unit' => 'mg', 'rda' => 2, 'group' => 'MINERAL'],
        'manganese' => ['name' => 'Manganese', 'unit' => 'mg', 'rda' => 4, 'group' => 'MINERAL'],
    ];

    public static function codes(): array
    {
        return array_keys(self::ALL);
    }

    /**
     * Shown to customers but never scored: added after EP-NUT-2.0, whose
     * micronutrient points sum every nutrient on record, so grades stay put.
     */
    public const DISPLAY_ONLY = ['pantothenicAcid', 'biotin', 'choline', 'copper', 'manganese'];

    /**
     * The 16 vitamins and minerals in the EP-NUT-2.1 Micronutrient Density
     * Score. Vitamin D, phosphorus and iodine are left out.
     */
    public const MDS_NUTRIENTS = [
        'iron', 'calcium', 'magnesium', 'potassium', 'zinc', 'selenium',
        'vitaminA', 'vitaminC', 'folate', 'vitaminB12', 'thiamine', 'riboflavin',
        'niacin', 'vitaminB6', 'vitaminE', 'vitaminK',
    ];

    /** Energy floor for the per-100 kcal half, so watery vegetables are not scored on almost nothing. */
    public const MDS_KCAL_FLOOR = 50;

    /**
     * EP-NUT-2.1: for each nutrient, % of daily need per 100 g (P) and per
     * 100 kcal (K), each capped at 100, averaged (D). A missing nutrient adds nothing.
     */
    public static function density(?array $per100, $kcal): array
    {
        $perKcal = 100 / max($kcal, self::MDS_KCAL_FLOOR);
        $items = [];
        $sum = 0;
        foreach (self::MDS_NUTRIENTS as $code) {
            if (!Js::isNumber($per100[$code] ?? null)) continue;
            $pct = ($per100[$code] * 100) / self::ALL[$code]['rda'];
            $per100gPct = min(100, $pct);
            $per100kcalPct = min(100, $pct * $perKcal);
            $density = ($per100gPct + $per100kcalPct) / 2;
            $sum += $density;
            $items[] = ['code' => $code, 'per100gPct' => $per100gPct, 'per100kcalPct' => $per100kcalPct, 'density' => $density];
        }
        return ['mds' => Js::round($sum * 10) / 10, 'known' => count($items), 'items' => $items];
    }

    /** FSSAI "source of" claim: 15% RDA per 100 g (7.5% per 100 ml for drinks). */
    public const SOURCE_OF_RDA_PCT = ['solid' => 15, 'beverage' => 7.5];

    /** Per-100 g micronutrients with % of RDA, highest first. */
    public static function describe(?array $per100, bool $isBeverage = false): array
    {
        if (!$per100) return [];
        $threshold = $isBeverage ? self::SOURCE_OF_RDA_PCT['beverage'] : self::SOURCE_OF_RDA_PCT['solid'];
        $views = [];
        foreach (self::ALL as $code => $m) {
            if (!Js::isNumber($per100[$code] ?? null)) continue;
            $amount = $per100[$code];
            $rdaPct = Js::round(($amount * 1000) / $m['rda']) / 10;
            $views[] = [
                'code' => $code,
                'group' => $m['group'],
                'name' => $m['name'],
                'unit' => $m['unit'],
                'amount' => $amount,
                'rdaPct' => $rdaPct,
                'significant' => $rdaPct >= $threshold,
            ];
        }
        // Stable sort, highest %RDA first (Array.prototype.sort is stable).
        $order = array_keys($views);
        usort($order, function ($a, $b) use ($views) {
            return ($views[$b]['rdaPct'] <=> $views[$a]['rdaPct']) ?: ($a <=> $b);
        });
        return array_map(function ($i) use ($views) { return $views[$i]; }, $order);
    }
}
