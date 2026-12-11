<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Customer-facing benefits of a product, derived only from its graded
 * nutrition facts. Every benefit needs a threshold the health report already
 * uses (FSSAI / Codex claim levels, traffic lights, 15% RDA), so nothing is
 * claimed that the label does not support. Codes are stable so the app can
 * translate them; the wording is for the nutrition team to approve.
 */
class Benefits
{
    /** Protein claims follow % of energy, as in the health report. */
    private const HIGH_PROTEIN_ENERGY_PCT = 20;
    private const HIGH_FIBER_G = 6;
    private const SOURCE_OF_FIBER_G = 3;
    private const TRANS_FAT_LIMIT = 0.2;
    /** Above this a food is energy dense and no help with weight. */
    private const WEIGHT_MAX_KCAL = 400;

    private static function listJoin(array $items): string
    {
        return count($items) <= 1 ? implode('', $items) : Js::listJoin($items);
    }

    /** Each benefit: code (MUSCLE / FIBER / HEART / WEIGHT / MICRONUTRIENTS), title, description, basis. */
    public static function forProduct(array $report, array $per100, $transFat): array
    {
        $benefits = [];
        $unit = '100 g';
        $proteinPct = $per100['calories'] > 0 ? ($per100['protein'] * 4 * 100) / $per100['calories'] : 0;
        $highProtein = $proteinPct >= self::HIGH_PROTEIN_ENERGY_PCT;
        $fiber = $per100['fiber'] ?? null;
        $lights = $report['trafficLights'];

        if ($highProtein) {
            $benefits[] = [
                'code' => 'MUSCLE',
                'title' => 'Builds Muscle Mass',
                'description' => 'High in protein (' . Js::num($per100['protein']) . " g per $unit). Protein contributes to the growth and maintenance of muscle mass.",
                'basis' => [Js::num(Js::round($proteinPct)) . '% of energy from protein'],
            ];
        }

        if ($fiber !== null && $fiber >= self::SOURCE_OF_FIBER_G) {
            $high = $fiber >= self::HIGH_FIBER_G;
            $benefits[] = [
                'code' => 'FIBER',
                'title' => $high ? 'Rich in Fiber' : 'Source of Fiber',
                'description' => ($high ? 'High in' : 'Contains') . ' dietary fibre (' . Js::num($fiber) . " g per $unit), which supports regular digestion.",
                'basis' => [Js::num($fiber) . " g fibre per $unit"],
            ];
        }

        // Needs saturated fat, salt and trans fat all known and low, and no high
        // sugar (pure sugar has no fat or salt either).
        if (
            $lights['saturatedFat']['level'] === 'LOW'
            && $lights['salt']['level'] === 'LOW'
            && ($lights['sugar']['level'] === 'LOW' || $lights['sugar']['level'] === 'MEDIUM')
            && $transFat !== null
            && $transFat <= self::TRANS_FAT_LIMIT
            && ($report['nova']['group'] ?? null) !== 4
        ) {
            $benefits[] = [
                'code' => 'HEART',
                'title' => 'Good for Heart Health',
                'description' => 'Low in saturated fat and salt, with no significant trans fat — the things a heart-healthy diet limits.',
                'basis' => ['Low saturated fat', 'Low salt', Js::num($transFat) . " g trans fat per $unit"],
            ];
        }

        if (
            $highProtein
            && $fiber !== null
            && $fiber >= self::SOURCE_OF_FIBER_G
            && $lights['sugar']['level'] === 'LOW'
            && $per100['calories'] < self::WEIGHT_MAX_KCAL
        ) {
            $benefits[] = [
                'code' => 'WEIGHT',
                'title' => 'Supports Weight Management',
                'description' => 'Protein and fibre are filling, and it is low in sugar — useful when you are managing your weight.',
                'basis' => ['High protein', Js::num($fiber) . " g fibre per $unit", 'Low sugar'],
            ];
        }

        $significant = Js::filter($report['micronutrients'], function ($m) { return $m['significant']; });
        if ($significant) {
            $names = array_map(function ($m) { return $m['name']; }, array_slice($significant, 0, 3));
            $benefits[] = [
                'code' => 'MICRONUTRIENTS',
                'title' => count($significant) > 1 ? 'Rich in Vitamins & Minerals' : "Source of {$names[0]}",
                'description' => 'Gives at least 15% of your daily ' . self::listJoin($names) . " per $unit.",
                'basis' => array_map(function ($m) { return "{$m['name']}: " . Js::num($m['rdaPct']) . '% RDA'; }, $significant),
            ];
        }

        return $benefits;
    }
}
