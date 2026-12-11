<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Nutrition of a combo or weekly / monthly pack from its contents. Every
 * fact is summed over what one pack holds and stored as one profile on the
 * pack's weight (basisGrams = total grams), so the pack is graded per
 * 100 g like any food and scaled to packs, days and people like a weighed
 * kit (see KitContents).
 *
 * A part is: name, grams (in one pack), profile (nutrition profile row),
 * health (the product's own health report), dietType.
 */
class Combo
{
    private const FACT_NAMES = [
        'fiber' => 'fibre',
        'sugar' => 'sugars',
        'saturatedFat' => 'saturated fat',
        'transFat' => 'trans fat',
        'addedSugar' => 'added sugars',
        'sodium' => 'sodium',
        'cholesterol' => 'cholesterol',
    ];

    private static function factName(string $key): string
    {
        return self::FACT_NAMES[$key] ?? (Micronutrients::ALL[$key]['name'] ?? $key);
    }

    /**
     * The product as it counts towards the pack. Facts a whole food does not
     * have are 0 rather than unknown, as when the product is graded on its own.
     */
    private static function asCounted(array $part): array
    {
        $profile = $part['profile'];
        $health = $part['health'];
        $category = $health['foodCategory']['code'] ?? null;
        $whole = ($health['nova']['group'] ?? null) === 1;
        $plant = $category !== null && in_array($category, FoodCategory::PLANT, true);
        $assumed = [];
        $zeroIf = function (string $key, bool $when) use ($profile, &$assumed) {
            $value = $profile[$key] ?? null;
            if ($value !== null || !$when) return $value;
            $assumed[] = $key;
            return 0;
        };

        $notMeasured = $health['notMeasured'];
        $counted = $profile;
        $counted['sugar'] = $zeroIf('sugar', in_array('sugar', $notMeasured, true));
        $counted['saturatedFat'] = $zeroIf('saturatedFat', in_array('saturatedFat', $notMeasured, true));
        $counted['sodium'] = $zeroIf('sodium', in_array('sodium', $notMeasured, true));
        $counted['fiber'] = $zeroIf('fiber', $category !== null && in_array($category, FoodCategory::NO_FIBER, true));
        $counted['cholesterol'] = $zeroIf('cholesterol', $plant);
        $counted['addedSugar'] = $zeroIf('addedSugar', $whole);
        $counted['transFat'] = $zeroIf('transFat', $whole && $plant);
        return ['profile' => $counted, 'assumed' => $assumed];
    }

    /** Strictest diet in the pack; unknown if any item is unclassified (and none is meat). */
    private static function diet(array $diets): ?string
    {
        if (in_array('NON_VEG', $diets, true)) return 'NON_VEG';
        if (in_array(null, $diets, true)) return null;
        return in_array('EGG', $diets, true) ? 'EGG' : 'VEG';
    }

    /** Protein-weighted PDCAAS; unknown when an item giving 5 % or more of the protein has none. */
    private static function pdcaas(array $parts, array $items): ?float
    {
        $total = 0;
        foreach ($items as $i) $total += $i['protein'];
        if ($total <= 0) return null;
        $weighted = 0;
        $counted = 0;
        foreach ($parts as $i => $part) {
            $protein = $items[$i]['protein'];
            $pdcaas = $part['health']['protein']['pdcaas'];
            if ($pdcaas === null) {
                if ($protein / $total >= 0.05) return null;
                continue;
            }
            $weighted += $pdcaas * $protein;
            $counted += $protein;
        }
        return $counted > 0 ? Js::roundTo($weighted / $counted, 2) : null;
    }

    /** The single value every item shares, else null. */
    private static function shared(array $values)
    {
        foreach ($values as $v) {
            if ($v === null || $v !== $values[0]) return null;
        }
        return $values[0] ?? null;
    }

    /**
     * Sums the contents of one pack. `parts` must not be empty and every grams > 0.
     * Returns values (profile columns on the pack's total weight), items (each
     * item's grams and what it adds), assumedZero and unknown facts.
     */
    public static function nutrition(array $parts): array
    {
        if (!$parts) throw new \InvalidArgumentException('A combo needs at least one item');
        $parts = array_values($parts);

        $counted = array_map([self::class, 'asCounted'], $parts);
        $items = [];
        foreach ($parts as $i => $part) $items[] = Portion::scaleFacts($counted[$i]['profile'], $part['grams']);
        $total = Portion::sumFacts($items);

        // A fact known for only some items would understate the pack: left
        // unknown rather than too low. A fact no item has is unknown too.
        // Vitamins and minerals are the exception: they are added up from the
        // items that list them, and `partial` says the pack has at least that much.
        $incomplete = [];
        $partial = [];
        foreach ($total['incompleteFacts'] as $f) {
            if (isset(Micronutrients::ALL[$f])) $partial[$f] = true;
            else $incomplete[$f] = true;
        }
        foreach (array_keys(self::FACT_NAMES) as $key) {
            if (Js::some($items, function ($item) use ($key) { return $item[$key] === null; })) $incomplete[$key] = true;
        }
        $incompleteKeys = array_map('strval', array_keys($incomplete));
        $partialKeys = array_map('strval', array_keys($partial));
        $known = function (string $key) use ($incomplete, $total) {
            return isset($incomplete[$key]) ? null : $total[$key];
        };

        $micronutrients = [];
        foreach ($total['micronutrients'] as $m) $micronutrients[$m['code']] = $m['amount'];

        $lacks = function (int $i, string $key) use ($items) {
            if (array_key_exists($key, self::FACT_NAMES)) return $items[$i][$key] === null;
            return !Js::some($items[$i]['micronutrients'], function ($m) use ($key) { return $m['code'] === $key; });
        };
        $missing = function (string $key) use ($parts, $lacks) {
            $names = [];
            foreach ($parts as $i => $p) if ($lacks($i, $key)) $names[] = $p['name'];
            return $names;
        };

        // A part whose processing is unknown (a restaurant dish with no ingredient
        // list) counts as prepared food (NOVA 3): guessing from the dish names
        // ("Egg Fried Rice") would call the pack unprocessed.
        $novaGroups = array_map(function ($p) { return $p['health']['nova']['group'] ?? null; }, $parts);
        $novaGroup = $novaGroups ? max(array_map(function ($g) { return $g ?? 3; }, $novaGroups)) : null;

        // Whole foods have no ingredient list: their only ingredient is themselves.
        $ingredients = null;
        if ($novaGroup !== 1) {
            $ingredients = implode(', ', array_map(function ($p) {
                $text = Additives::trim((string) ($p['profile']['ingredients'] ?? ''));
                return $text !== '' ? "{$p['name']} ($text)" : $p['name'];
            }, $parts));
        }

        $best = 0;
        foreach ($items as $i => $item) if ($item['protein'] > $items[$best]['protein']) $best = $i;
        $mostProtein = $parts[$best];

        $allergens = [];
        $additives = [];
        foreach ($parts as $p) {
            foreach ($p['profile']['allergens'] ?? [] as $a) $allergens[$a] = true;
            foreach ($p['profile']['additives'] ?? [] as $a) $additives[$a] = true;
        }

        $assumedZero = [];
        foreach ($counted as $i => $c) {
            if ($c['assumed']) $assumedZero[] = $parts[$i]['name'] . ': ' . implode(', ', array_map([self::class, 'factName'], $c['assumed']));
        }

        return [
            'values' => [
                'basisGrams' => $total['grams'],
                // One serving of a kit is the whole kit, as for kits entered by hand.
                'servingGrams' => $total['grams'],
                'calories' => $total['calories'],
                'protein' => $total['protein'],
                'carbs' => $total['carbs'],
                'fat' => $total['fat'],
                'fiber' => $known('fiber'),
                'sugar' => $known('sugar'),
                'saturatedFat' => $known('saturatedFat'),
                'transFat' => $known('transFat'),
                'addedSugar' => $known('addedSugar'),
                'sodium' => $known('sodium'),
                'cholesterol' => $known('cholesterol'),
                'micronutrients' => $micronutrients ?: null,
                'ingredients' => $ingredients,
                'allergens' => Js::sortStrings(array_map('strval', array_keys($allergens))),
                'additives' => Js::sortStrings(array_map('strval', array_keys($additives))),
                'novaGroup' => $novaGroup,
                'proteinSource' => ($mostProtein['profile']['proteinSource'] ?? null) ?? ($mostProtein['health']['protein']['source'] ?? null),
                'pdcaas' => self::pdcaas($parts, $items),
                // Same rules as its contents when they are all one kind of food;
                // otherwise the engine works out what the mix is.
                'foodCategory' => self::shared(array_map(function ($p) { return $p['health']['foodCategory']['code'] ?? null; }, $parts)),
                'isBeverage' => Js::every($parts, function ($p) { return !empty($p['profile']['isBeverage']); }),
                'dietType' => self::diet(array_map(function ($p) { return $p['dietType'] ?? null; }, $parts)),
            ],
            // `missing`: the facts this item lacks that leave the pack's unknown or partial.
            'items' => array_map(function ($item, $i) use ($parts, $incompleteKeys, $partialKeys, $lacks) {
                return array_merge($item, [
                    'name' => $parts[$i]['name'],
                    'missing' => Js::filter(array_merge($incompleteKeys, $partialKeys), function ($key) use ($i, $lacks) { return $lacks($i, $key); }),
                ]);
            }, $items, array_keys($items)),
            'assumedZero' => $assumedZero,
            'unknown' => array_map(function ($fact) use ($missing) {
                return ['fact' => $fact, 'name' => self::factName($fact), 'missingIn' => $missing($fact)];
            }, $incompleteKeys),
            // Vitamins / minerals summed from only some items: the pack has at least this much.
            'partial' => array_map(function ($fact) use ($missing) {
                return ['fact' => $fact, 'name' => self::factName($fact), 'missingIn' => $missing($fact)];
            }, $partialKeys),
        ];
    }
}
