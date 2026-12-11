<?php

namespace App\Libraries\Nutrition\Sources;

use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\Micronutrients;

/**
 * Several databases can describe the same product. Instead of one source
 * overwriting another, every linked record is kept and the product's values
 * are merged from them by source priority, remembering where each value
 * came from (provenance). Values the sources disagree on are reported as
 * conflicts for an admin to resolve.
 *
 * A source input is: source, recordId (null for values typed by an admin),
 * kind (BARCODE / ADMIN_PICK / NAME_MATCH / null), confidence, values.
 * Provenance maps a field ("protein", "micronutrients.iron") to
 * { source, recordId }. Pure functions; all values per 100 g / 100 ml.
 */
class Merge
{
    /**
     * Most trusted first. An Open Food Facts barcode match is a copy of this
     * product's own pack label; a name match is only a similar product.
     */
    public const SOURCE_PRIORITY = [
        'LAB_TESTED',
        'PRODUCT_LABEL',
        'OPEN_FOOD_FACTS:BARCODE',
        'ICMR_NIN',
        'MANUAL',
        // Calculated from IFCT 2017 ingredients; a restaurant's own recipe can differ.
        'INDIAN_RECIPE',
        'USDA',
        'OPEN_FOOD_FACTS',
        'FATSECRET',
        'LEGACY_IMPORT',
    ];

    private const KIND_ORDER = ['BARCODE', 'ADMIN_PICK', null, 'NAME_MATCH'];

    public static function sourceRank(array $input): int
    {
        $exact = array_search($input['source'] . ':' . self::kindText($input['kind'] ?? null), self::SOURCE_PRIORITY, true);
        $rank = $exact !== false ? $exact : array_search($input['source'], self::SOURCE_PRIORITY, true);
        return $rank !== false ? $rank : count(self::SOURCE_PRIORITY);
    }

    /** `${kind}` in a template string: null prints "null". */
    private static function kindText($kind): string
    {
        return $kind === null ? 'null' : (string) $kind;
    }

    private static function kindIndex($kind): int
    {
        $i = array_search($kind, self::KIND_ORDER, true);
        return $i === false ? -1 : $i;
    }

    /** Stable sort by priority, then link kind. */
    public static function sortByPriority(array $inputs): array
    {
        $inputs = array_values($inputs);
        $order = array_keys($inputs);
        usort($order, function ($a, $b) use ($inputs) {
            return (self::sourceRank($inputs[$a]) - self::sourceRank($inputs[$b]))
                ?: (self::kindIndex($inputs[$a]['kind'] ?? null) - self::kindIndex($inputs[$b]['kind'] ?? null))
                ?: ($a <=> $b);
        });
        return array_map(function ($i) use ($inputs) { return $inputs[$i]; }, $order);
    }

    /** Energy and macros always come from one source so they stay consistent. */
    public const CORE_FIELDS = ['calories', 'protein', 'carbs', 'fat'];

    /**
     * Fields compared between sources: a conflict needs both a relative
     * difference above CONFLICT_RATIO and an absolute one above minDiff.
     * Vitamins and minerals vary too much between samples to compare.
     */
    public const COMPARED_FIELDS = [
        'calories' => ['name' => 'Energy', 'unit' => 'kcal', 'minDiff' => 25],
        'protein' => ['name' => 'Protein', 'unit' => 'g', 'minDiff' => 1.5],
        'carbs' => ['name' => 'Carbohydrates', 'unit' => 'g', 'minDiff' => 3],
        'fat' => ['name' => 'Fat', 'unit' => 'g', 'minDiff' => 1.5],
        'fiber' => ['name' => 'Fibre', 'unit' => 'g', 'minDiff' => 1.5],
        'sugar' => ['name' => 'Sugars', 'unit' => 'g', 'minDiff' => 2],
        'saturatedFat' => ['name' => 'Saturated fat', 'unit' => 'g', 'minDiff' => 1],
        'transFat' => ['name' => 'Trans fat', 'unit' => 'g', 'minDiff' => 0.3],
        'addedSugar' => ['name' => 'Added sugars', 'unit' => 'g', 'minDiff' => 2],
        'sodium' => ['name' => 'Sodium', 'unit' => 'mg', 'minDiff' => 60],
        'cholesterol' => ['name' => 'Cholesterol', 'unit' => 'mg', 'minDiff' => 15],
    ];
    public const CONFLICT_RATIO = 0.2;

    private const LABEL_FIELDS = [
        'saturatedFat', 'transFat', 'addedSugar', 'sodium', 'cholesterol', 'ingredients',
        'novaGroup', 'nutriScoreDeclared', 'proteinSource', 'foodCategory',
    ];

    /** Every field merged one by one (after the core block). */
    public static function mergedFields(): array
    {
        return array_merge(
            ['fiber', 'sugar', 'servingGrams'],
            self::LABEL_FIELDS,
            array_map(function ($c) { return "micronutrients.$c"; }, Micronutrients::codes())
        );
    }

    /** LabelValues -> { field: value }, nulls included. */
    public static function flatten(array $v): array
    {
        $flat = [
            'calories' => $v['calories'] ?? null,
            'protein' => $v['protein'] ?? null,
            'carbs' => $v['carbs'] ?? null,
            'fat' => $v['fat'] ?? null,
            'fiber' => $v['fiber'] ?? null,
            'sugar' => $v['sugar'] ?? null,
            'servingGrams' => $v['servingGrams'] ?? null,
        ];
        foreach (self::LABEL_FIELDS as $f) $flat[$f] = $v['label'][$f] ?? null;
        foreach (Micronutrients::codes() as $c) $flat["micronutrients.$c"] = $v['label']['micronutrients'][$c] ?? null;
        return $flat;
    }

    private static function at(array $i): array
    {
        return ['source' => $i['source'], 'recordId' => $i['recordId']];
    }

    /**
     * Null when no source has energy, protein, carbs and fat. Otherwise
     * values, provenance and core (the source of energy and macros).
     * opts.packaged: a packaged product's vitamins and minerals come only from
     * its own label (main source, barcode match, admin pick or typed values).
     */
    public static function mergeSources(array $inputs, array $opts = []): ?array
    {
        $sorted = self::sortByPriority($inputs);
        $coreIndex = null;
        foreach ($sorted as $i => $input) {
            if (Js::every(self::CORE_FIELDS, function ($f) use ($input) { return ($input['values'][$f] ?? null) !== null; })) {
                $coreIndex = $i;
                break;
            }
        }
        if ($coreIndex === null) return null;
        $core = $sorted[$coreIndex];

        $provenance = [];
        $flat = self::flatten($core['values']);
        foreach (self::CORE_FIELDS as $f) $provenance[$f] = self::at($core);

        $flats = array_map(function ($i) { return self::flatten($i['values']); }, $sorted);
        $ownLabel = function (int $index) use ($sorted, $coreIndex) {
            $i = $sorted[$index];
            return $index === $coreIndex || ($i['kind'] ?? null) === 'BARCODE' || ($i['kind'] ?? null) === 'ADMIN_PICK' || $i['recordId'] === null;
        };
        foreach (self::mergedFields() as $field) {
            $onlyOwn = !empty($opts['packaged']) && Js::startsWith($field, 'micronutrients.');
            $fromIndex = null;
            foreach ($sorted as $index => $_) {
                if ($onlyOwn && !$ownLabel($index)) continue;
                // Never invent a value: unknown in every source stays null.
                if ($flats[$index][$field] !== null) { $fromIndex = $index; break; }
            }
            $flat[$field] = $fromIndex === null ? null : $flats[$fromIndex][$field];
            if ($fromIndex !== null) $provenance[$field] = self::at($sorted[$fromIndex]);
        }

        $micronutrients = [];
        foreach (Micronutrients::codes() as $c) {
            $v = $flat["micronutrients.$c"];
            if (Js::isNumber($v)) $micronutrients[$c] = $v;
        }
        $label = $core['values']['label'];
        $ingredientsFrom = isset($provenance['ingredients']) ? self::valuesOf($sorted, $provenance['ingredients']) : null;
        $barcodeInput = Js::find($sorted, function ($i) { return ($i['kind'] ?? null) === 'BARCODE'; });

        return [
            'core' => $core,
            'provenance' => $provenance,
            'values' => [
                'basisGrams' => 100,
                'calories' => $flat['calories'],
                'protein' => $flat['protein'],
                'carbs' => $flat['carbs'],
                'fat' => $flat['fat'],
                'fiber' => $flat['fiber'],
                'sugar' => $flat['sugar'],
                'servingGrams' => $flat['servingGrams'],
                'label' => array_merge($label, [
                    'saturatedFat' => $flat['saturatedFat'],
                    'transFat' => $flat['transFat'],
                    'addedSugar' => $flat['addedSugar'],
                    'sodium' => $flat['sodium'],
                    'cholesterol' => $flat['cholesterol'],
                    'micronutrients' => $micronutrients,
                    'ingredients' => $flat['ingredients'],
                    // Additives and allergens belong to the ingredient list they were read from.
                    'additives' => $ingredientsFrom ? $ingredientsFrom['label']['additives'] : $label['additives'],
                    'allergens' => $ingredientsFrom ? $ingredientsFrom['label']['allergens'] : $label['allergens'],
                    'novaGroup' => $flat['novaGroup'],
                    'nutriScoreDeclared' => $flat['nutriScoreDeclared'],
                    'proteinSource' => $flat['proteinSource'],
                    'foodCategory' => $flat['foodCategory'],
                ]),
                // Barcode and brand only from the product's own pack.
                'brandName' => $barcodeInput['values']['brandName'] ?? null,
                'barcode' => $barcodeInput['values']['barcode'] ?? null,
            ],
        ];
    }

    private static function valuesOf(array $inputs, array $at): array
    {
        $found = Js::find($inputs, function ($i) use ($at) {
            return $i['source'] === $at['source'] && $i['recordId'] === $at['recordId'];
        });
        return ($found ?? $inputs[0])['values'];
    }

    private static function round2($v): float
    {
        return Js::round($v * 100) / 100;
    }

    /**
     * Fields where a linked source disagrees with the product's current value.
     * Each conflict: field, name, unit, current { source, recordId, value }, others.
     */
    public static function findConflicts(array $current, array $provenance, array $sources): array
    {
        $conflicts = [];
        foreach (self::COMPARED_FIELDS as $field => $info) {
            $value = $current[$field] ?? null;
            if (!Js::isNumber($value)) continue;
            $from = $provenance[$field] ?? ['source' => 'MANUAL', 'recordId' => null];

            $others = [];
            foreach ($sources as $s) {
                if ($s['recordId'] !== null && $s['recordId'] === ($from['recordId'] ?? null)) continue;
                $other = self::flatten($s['values'])[$field];
                if (!Js::isNumber($other)) continue;
                $diff = abs($other - $value);
                $difference = $diff / max(abs($value), abs($other), 1e-9);
                if ($difference > self::CONFLICT_RATIO && $diff > $info['minDiff']) {
                    $others[] = ['source' => $s['source'], 'recordId' => $s['recordId'], 'value' => $other, 'difference' => self::round2($difference)];
                }
            }

            if ($others) {
                $conflicts[] = [
                    'field' => $field,
                    'name' => $info['name'],
                    'unit' => $info['unit'],
                    'current' => array_merge($from, ['value' => $value]),
                    'others' => $others,
                ];
            }
        }
        return $conflicts;
    }

    /**
     * Provenance after an admin saves the form: unchanged values keep their
     * origin; `credit($field, $value)` says where a changed or new value came from.
     */
    public static function provenanceAfterEdit(array $before, array $after, array $previous, callable $credit): array
    {
        $next = [];
        foreach ($after as $field => $value) {
            if ($value === null) continue;
            $same = array_key_exists($field, $before) && self::same($before[$field], $value);
            $next[$field] = $same && !empty($previous[$field]) ? $previous[$field] : $credit($field, $value);
        }
        return $next;
    }

    /** `===` between values that may have round-tripped through JSON (2 vs 2.0). */
    public static function same($a, $b): bool
    {
        if (Js::isNumber($a) && Js::isNumber($b)) return $a == $b;
        return $a === $b;
    }

    /** Provenance of a product saved before it was tracked: everything from its one source. */
    public static function wholeProvenance(array $values, array $from): array
    {
        $out = [];
        foreach ($values as $f => $v) if ($v !== null) $out[$f] = $from;
        return $out;
    }
}
