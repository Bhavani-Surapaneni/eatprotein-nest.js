<?php

namespace App\Libraries\Nutrition\Sources;

/**
 * Indian restaurant and home dishes (biryani, dosa, dal, curries, Indo-Chinese,
 * starters, soups) as EatProtein standard recipes: raw ingredients in grams
 * (IFCT 2017 codes, a few standard ingredients such as salt and butter, or
 * another dish), the cooked weight of the batch and one serving
 * (app/Data/indian_dishes.json).
 *
 * Nutrition per 100 g is calculated, never typed: the IFCT 2017 values of the
 * ingredients are added up and divided by the cooked weight (the INDB method),
 * so every number traces back to ICMR-NIN data. A restaurant's own recipe can
 * differ, so matches are flagged for an admin to check.
 */
class IndianDishes
{
    public const SOURCE = 'INDIAN_RECIPE';
    public const DATA_TYPE = 'EatProtein recipe (IFCT 2017)';
    private const MAX_HITS = 10;
    /** Salt, sugar and similar are added up; an ingredient this share of the batch or more must have a value. */
    private const UNKNOWN_SHARE = 0.1;
    private const NUTRIENTS = ['calories', 'protein', 'carbs', 'fat', 'fiber', 'sugar', 'saturatedFat', 'transFat', 'sodium'];

    /** @var array|null */
    private static $data = null;
    /** @var array<string, array> per-100 g values by dish id */
    private static $values = [];

    private static function data(): array
    {
        if (self::$data === null) {
            $raw = json_decode((string) file_get_contents(APPPATH . 'Data/indian_dishes.json'), true);
            $dishes = [];
            foreach ($raw['dishes'] ?? [] as $d) $dishes[$d['id']] = $d;
            self::$data = ['dishes' => $dishes, 'standard' => $raw['standardIngredients'] ?? []];
        }
        return self::$data;
    }

    public static function all(): array
    {
        return array_values(self::data()['dishes']);
    }

    public static function find(string $id): ?array
    {
        return self::data()['dishes'][$id] ?? null;
    }

    /** Per-100 g values of one ingredient code: IFCT food, standard ingredient or another dish. */
    private static function ingredient(string $code): array
    {
        if (strpos($code, 'dish:') === 0) {
            $dish = self::find(substr($code, 5));
            if (!$dish) throw new \RuntimeException("Unknown dish $code");
            return ['name' => $dish['name'], 'values' => self::per100($dish)];
        }
        $standard = self::data()['standard'][$code] ?? null;
        if ($standard) {
            $values = [];
            foreach (self::NUTRIENTS as $n) $values[$n] = $standard[$n] ?? 0;
            return ['name' => $standard['name'], 'values' => $values];
        }
        $food = Ifct::find($code);
        if (!$food) throw new \RuntimeException("Unknown IFCT code $code");
        $values = [];
        foreach (self::NUTRIENTS as $n) $values[$n] = $food[$n] ?? null;
        return ['name' => $food['name'], 'values' => $values];
    }

    /**
     * Per 100 g as served: the ingredients added up, divided by the cooked
     * weight. A nutrient is null when an ingredient making up 10% or more of
     * the raw weight has no value for it.
     */
    public static function per100(array $dish): array
    {
        if (isset(self::$values[$dish['id']])) return self::$values[$dish['id']];
        $raw = array_sum(array_map(function ($i) { return $i[1]; }, $dish['ing']));
        $totals = array_fill_keys(self::NUTRIENTS, 0.0);
        $unknown = [];
        foreach ($dish['ing'] as [$code, $grams]) {
            $values = self::ingredient($code)['values'];
            foreach (self::NUTRIENTS as $n) {
                if ($values[$n] === null) {
                    if ($grams >= self::UNKNOWN_SHARE * $raw) $unknown[$n] = true;
                    continue;
                }
                $totals[$n] += $values[$n] * $grams / 100;
            }
        }
        $out = [];
        foreach (self::NUTRIENTS as $n) {
            $v = isset($unknown[$n]) ? null : $totals[$n] * 100 / $dish['cooked'];
            $out[$n] = $v === null ? null : round($v, $n === 'calories' || $n === 'sodium' ? 0 : 2);
        }
        return self::$values[$dish['id']] = $out;
    }

    /** "Rice, raw, milled" -> "Rice"; the first words name the food. */
    private static function shortName(string $name): string
    {
        $first = trim(explode(',', $name)[0]);
        return preg_replace('/\s*\(.*$/', '', $first) ?: $name;
    }

    /** Ingredient list as on a pack: heaviest first, each name once. */
    public static function ingredientsText(array $dish): string
    {
        $items = $dish['ing'];
        usort($items, function ($a, $b) { return $b[1] <=> $a[1]; });
        $names = [];
        foreach ($items as [$code]) {
            $name = self::shortName(self::ingredient($code)['name']);
            if (!in_array($name, $names, true)) $names[] = $name;
        }
        return implode(', ', $names);
    }

    /**
     * Dishes whose name or alias is like the query, best first. Each row gets
     * `matchName`, the name that matched, so "Kodi Biryani" is scored against
     * its alias rather than "Chicken biryani".
     */
    public static function search(string $query): array
    {
        $query = trim($query);
        if ($query === '') return [];
        $hits = [];
        foreach (self::all() as $dish) {
            $best = 0;
            $bestName = $dish['name'];
            foreach (array_merge([$dish['name']], $dish['aliases'] ?? []) as $name) {
                $s = Matching::score($query, $name);
                if ($s > $best) {
                    $best = $s;
                    $bestName = $name;
                }
            }
            if ($best >= Matching::MIN_SUGGEST_CONFIDENCE) $hits[] = ['score' => $best, 'dish' => $dish + ['matchName' => $bestName]];
        }
        usort($hits, function ($a, $b) { return $b['score'] <=> $a['score']; });
        return array_map(function ($h) { return $h['dish']; }, array_slice($hits, 0, self::MAX_HITS));
    }

    /** Words on a menu that do not change the dish: rice variety, size, "special", boneless (BL). */
    private const IGNORED_WORDS = ['basmati', 'special', 'sp', 'spl', 'double', 'single', 'classic', 'regular', 'full', 'half',
        'mini', 'jumbo', 'family', 'boneless', 'bonless', 'bl', 'b', 'home', 'made', 'homemade', 'style', 'fresh', 'hot', 'plate'];

    /** "SP Chicken Biryani (Bonless)" -> "chicken biryani": the words that name the dish. */
    public static function dishWords(string $productName): string
    {
        $words = array_filter(explode(' ', Matching::cleanName($productName)), function ($w) {
            return $w !== '' && !in_array($w, self::IGNORED_WORDS, true) && !ctype_digit($w);
        });
        return implode(' ', $words);
    }

    /**
     * Dish names are made of their parts: "paneer butter masala dosa" is a
     * dosa, not the curry. A recipe is this dish only when every word of the
     * menu name is in the recipe's name or alias that matched.
     * @return array{ok: bool, reasons: list<string>}
     */
    public static function sameDish(string $productName, string $matchName): array
    {
        $recipe = Matching::tokens($matchName);
        $missing = array_values(array_filter(Matching::tokens($productName), function ($w) use ($recipe) {
            return !in_array($w, $recipe, true) && !in_array($w, self::IGNORED_WORDS, true) && !ctype_digit($w);
        }));
        return $missing
            ? ['ok' => false, 'reasons' => ['Not the same dish: "' . implode(' ', $missing) . '" is not in the recipe ' . $matchName]]
            : ['ok' => true, 'reasons' => []];
    }

    /** name, externalId, dataType, url, values, missing (same shape as Usda::map) */
    public static function map(array $dish): array
    {
        $v = self::per100($dish);
        $values = LabelValues::withCalories([
            'basisGrams' => 100,
            'calories' => $v['calories'],
            'protein' => $v['protein'],
            'carbs' => $v['carbs'],
            'fat' => $v['fat'],
            'fiber' => $v['fiber'],
            'sugar' => $v['sugar'],
            'servingGrams' => $dish['serving'] ?? null,
            'label' => [
                'saturatedFat' => $v['saturatedFat'],
                'transFat' => $v['transFat'],
                'addedSugar' => null,
                'sodium' => $v['sodium'],
                // IFCT 2017 reports no cholesterol for most foods.
                'cholesterol' => null,
                'micronutrients' => [],
                'ingredients' => self::ingredientsText($dish),
                'allergens' => [],
                'additives' => [],
                // Cooked from whole foods with oil, salt and sugar: processed (NOVA 3).
                'novaGroup' => $dish['nova'] ?? 3,
                'nutriScoreDeclared' => null,
                'isBeverage' => false,
                'proteinSource' => $dish['proteinSource'] ?? null,
                'foodCategory' => $dish['category'] ?? null,
            ],
            'brandName' => null,
            'barcode' => null,
        ]);
        return [
            'name' => $dish['name'],
            'externalId' => $dish['id'],
            'dataType' => self::DATA_TYPE,
            'url' => null,
            'values' => $values,
            'missing' => LabelValues::missingFacts($values),
        ];
    }

    /** The recipe as stored with a matched record, so the values can be audited. */
    public static function payload(array $dish): array
    {
        $recipe = array_map(function ($i) {
            return ['code' => $i[0], 'name' => self::ingredient($i[0])['name'], 'grams' => $i[1]];
        }, $dish['ing']);
        return [
            'id' => $dish['id'],
            'name' => $dish['name'],
            'cookedGrams' => $dish['cooked'],
            'servingGrams' => $dish['serving'] ?? null,
            'recipe' => $recipe,
            'note' => $dish['cookedNote'] ?? null,
            'per100g' => self::per100($dish),
        ];
    }
}
