<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\HealthScore;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\KitContents;
use App\Libraries\Nutrition\Sources\Ifct;
use App\Libraries\Nutrition\Sources\Matching;

/**
 * Grades a weekly / monthly pack ("Weight Loss 4 Months Diet Pack": a name with
 * kit / pack / combo and a description listing every item with its quantity)
 * from what is IN it, not as one mixed food per 100 g.
 *
 *   1. Each listed item is graded on its own (ICMR-NIN tables first, then the shop's catalogue).
 *   2. Pack score = average of the item scores, weighted by each item's weight.
 *   3. Salt, ghee, butter and oil are cooking staples: eaten in small amounts all month,
 *      so they are listed ("use in small amounts") but do not pull the score either way.
 *   4. Items that cannot be matched are named. Under MIN_COVERAGE of the weight graded: "Not yet rated".
 *
 * The pack's per-100 g mix, whole-pack totals and per-person-per-day amounts are worked
 * out from the same items, so the page no longer shows values nobody checked.
 */
class PackScore
{
    /** Cooking staples: shown, not scored. */
    private const STAPLES = '/\b(salt|ghee|butter|oil|oils|vanaspati|dalda|margarine|sugar)\b/i';
    /** Share of the scored weight that must be matched to give a grade. */
    public const MIN_COVERAGE = 0.8;

    /** @var array<int, ?array> product id => product */
    private static $products = [];
    private static $busy = false;
    /** @var array<int, string>|null active product names */

    /** Everyday pack names that the ICMR-NIN tables list under another name. */
    private const ALIASES = [
        'black chana' => 'Bengal gram, whole', 'kala chana' => 'Bengal gram, whole', 'brown chana' => 'Bengal gram, whole',
        'chana' => 'Bengal gram, whole', 'chickpeas' => 'Bengal gram, whole', 'chickpea' => 'Bengal gram, whole',
        'kabuli chana' => 'Bengal gram, whole', 'white chana' => 'Bengal gram, whole', 'bengal gram' => 'Bengal gram, whole',
        'dry green peas' => 'Peas, dry', 'green peas dry' => 'Peas, dry', 'dried green peas' => 'Peas, dry', 'dry peas' => 'Peas, dry', 'white peas' => 'Peas, dry', 'matar' => 'Peas, dry',
        'rice' => 'Rice, raw, milled', 'raw rice' => 'Rice, raw, milled', 'basmati rice' => 'Rice, raw, milled', 'basmati' => 'Rice, raw, milled',
        'sona masoori rice' => 'Rice, raw, milled', 'sona masuri rice' => 'Rice, raw, milled', 'idli rice' => 'Rice, parboiled, milled', 'boiled rice' => 'Rice, parboiled, milled',
        'toor dal' => 'Red gram, dal', 'tur dal' => 'Red gram, dal', 'arhar dal' => 'Red gram, dal', 'toor' => 'Red gram, dal',
        'urad dal' => 'Black gram, dal', 'urad' => 'Black gram, dal', 'moong dal' => 'Green gram, dal', 'moong' => 'Green gram, whole', 'green moong' => 'Green gram, whole',
        'masoor dal' => 'Lentil, dal', 'rajma' => 'Rajmah, red', 'kidney beans' => 'Rajmah, red', 'soya beans' => 'Soya bean, white',
        'wheat flour' => 'Wheat flour, atta', 'whole wheat flour' => 'Wheat flour, atta', 'atta' => 'Wheat flour, atta', 'maida' => 'Wheat flour, refined', 'rava' => 'Wheat, semolina', 'sooji' => 'Wheat, semolina',
        'besan' => 'Bengal gram, dal', 'gram flour' => 'Bengal gram, dal', 'chickpea flour' => 'Bengal gram, dal', 'rolled oats' => 'Oats', 'poha' => 'Rice, flakes',
    ];

    private static $names = null;

    /** The report, replaced by the pack's own grade when the product is a pack. */
    public static function apply(array $profile, array $report): array
    {
        if (self::$busy) return $report;
        if (isset($profile['packName'])) {
            // The admin's unsaved form (live preview): grade what is typed now.
            $product = ['name' => (string) $profile['packName'], 'description' => $profile['packDescription'] ?? null];
        } else {
            $id = (int) ($profile['productId'] ?? 0);
            if ($id <= 0) return $report;
            if (!array_key_exists($id, self::$products)) self::$products[$id] = Shop::findProduct($id);
            $product = self::$products[$id];
        }
        if (!$product || !KitContents::isKit((string) $product['name'], $product['description'] ?? null)) return $report;

        self::$busy = true; // an item that is itself a pack is graded as a single food
        try {
            $pack = self::evaluate((string) $product['name'], $product['description'] ?? null);
        } finally {
            self::$busy = false;
        }
        return $pack === null ? $report : self::merge($report, $pack);
    }

    /** Forget cached products (after a product edit, and in tests). */
    public static function forget(): void
    {
        self::$products = [];
        self::$names = null;
    }

    /** The pack's items, grades and mix; null when the contents cannot be read. */
    public static function evaluate(string $name, ?string $description): ?array
    {
        $listed = KitContents::parse($description);
        if (!$listed) return null;
        $duration = KitContents::duration($name);

        $items = [];
        foreach ($listed as $row) {
            $food = trim(preg_replace(['/\([^)]*\)/u', '/\d+(?:\.\d+)?\s*(?:kgs?|gms?|grams?|g|ml|ltr|litre|liter|l|nos?|pcs)\b/i', '/\s+/'], [' ', ' ', ' '], $row['name']));
            $staple = preg_match(self::STAPLES, $food) === 1;
            $found = self::lookup($food);
            $items[] = [
                'name' => $row['name'],
                'food' => $food,
                'grams' => $row['grams'],
                'role' => $staple ? 'STAPLE' : 'FOOD',
                'found' => $found,
            ];
        }

        $totalGrams = array_sum(array_map(function ($i) { return $i['grams'] ?? 0; }, $items));
        if ($totalGrams <= 0 && count($items) >= 2) {
            // Contents listed without quantities ("Pumpkin, Sunflower, Sesame seeds"): an equal mix.
            foreach ($items as &$i) $i['grams'] = 100.0;
            unset($i);
            $totalGrams = 100.0 * count($items);
        }
        if ($totalGrams <= 0) return null;

        $weighted = 0.0;
        $scoredWeight = 0.0;
        $gradedWeight = 0.0;
        $mix = ['calories' => 0.0, 'protein' => 0.0, 'carbs' => 0.0, 'fat' => 0.0, 'fiber' => 0.0];
        $mixGrams = 0.0;
        $unmatched = [];
        $staples = [];
        $out = [];
        foreach ($items as $i) {
            $f = $i['found'];
            $grams = (float) ($i['grams'] ?? 0);
            $row = [
                'name' => $i['name'],
                'food' => $i['food'],
                'grams' => $i['grams'],
                'sharePct' => $totalGrams > 0 ? round($grams * 100 / $totalGrams, 1) : null,
                'role' => $i['role'],
                'matchedTo' => $f['matchedTo'] ?? null,
                'source' => $f['source'] ?? null,
                'score' => $f['score'] ?? null,
                'grade' => $f && $f['score'] !== null ? HealthScore::gradeFor($f['score'])['grade'] : null,
                'complete' => $f['complete'] ?? null,
            ];
            if ($i['grams'] === null) {
                $row['problem'] = 'Quantity missing: write it like "Almonds 1kg".';
                $unmatched[] = $i['name'];
            } elseif (!$f) {
                $unmatched[] = $i['name'];
            }
            if ($f && $grams > 0) {
                foreach ($mix as $k => $_) $mix[$k] += ($f['per100'][$k] ?? 0) * $grams / 100;
                $mixGrams += $grams;
            }
            if ($i['role'] === 'STAPLE') {
                $staples[] = $i['name'];
                $row['note'] = 'Use in small amounts';
            } elseif ($grams > 0) {
                $scoredWeight += $grams;
                if ($f) {
                    $gradedWeight += $grams;
                    $weighted += $grams * $f['score'];
                }
            }
            $out[] = $row;
        }

        $coverage = $scoredWeight > 0 ? $gradedWeight / $scoredWeight : 0;
        $rated = $scoredWeight > 0 && $coverage >= self::MIN_COVERAGE;
        $score = $rated ? (int) round($weighted / $gradedWeight) : null;

        $per100 = $mixGrams > 0 ? array_map(function ($v) use ($mixGrams) { return round($v * 100 / $mixGrams, 1); }, $mix) : null;
        $perDay = null;
        if ($duration && $mixGrams > 0) {
            $divider = $duration['days'] * $duration['people'];
            $perDay = array_map(function ($v) use ($divider) { return round($v / $divider, 1); }, $mix) + ['grams' => round($mixGrams / $divider, 1)];
        }

        return [
            'rated' => $rated,
            'score' => $score,
            'totalGrams' => round($totalGrams, 1),
            'days' => $duration['days'] ?? null,
            'people' => $duration['people'] ?? null,
            'items' => $out,
            'staples' => $staples,
            'unmatched' => $unmatched,
            'coveragePct' => (int) round($coverage * 100),
            'per100g' => $per100,
            'totals' => array_map(function ($v) { return round($v, 1); }, $mix),
            'perPersonPerDay' => $perDay,
            'method' => 'Each food is graded on its own; the pack score is their average weighted by weight. Salt, ghee, butter and oil are listed as "use in small amounts" and not scored.',
        ];
    }

    /** The report with the pack's grade in place of the single-food grade. */
    private static function merge(array $report, array $pack): array
    {
        if ($pack['rated']) {
            $g = HealthScore::gradeFor($pack['score']);
            $head = ['eatProteinScore' => $pack['score'], 'grade' => $g['grade'], 'tone' => $g['tone'], 'label' => $g['label'], 'advice' => $g['advice']];
            $verdictCode = $g['verdict'];
        } else {
            $g = HealthScore::UNRATED;
            $head = ['eatProteinScore' => null, 'grade' => $g['grade'], 'tone' => $g['tone'], 'label' => $g['label'], 'advice' => $g['advice']];
            $verdictCode = 'UNKNOWN';
        }
        $head['color'] = HealthScore::TONE_COLORS[$head['tone']];

        $foods = array_values(array_filter($pack['items'], function ($i) { return $i['role'] === 'FOOD' && $i['score'] !== null; }));
        usort($foods, function ($a, $b) { return ($b['grams'] ?? 0) <=> ($a['grams'] ?? 0); });
        $best = array_values(array_slice(array_map(function ($i) { return $i['food']; }, array_filter($foods, function ($i) { return $i['score'] >= 65; })), 0, 3));
        $weak = array_values(array_slice(array_map(function ($i) { return $i['food'] . ' (' . $i['score'] . ')'; }, array_filter($foods, function ($i) { return $i['score'] < 50; })), 0, 3));

        $labels = ['HEALTHY' => 'Healthy pack', 'MODERATE' => 'Moderate pack', 'UNHEALTHY' => 'Not a healthy pack', 'UNKNOWN' => 'Not enough information'];
        if ($verdictCode === 'UNKNOWN') {
            $why = $pack['unmatched']
                ? 'these items need nutrition data first: ' . implode(', ', $pack['unmatched'])
                : 'the contents could not be read';
        } elseif ($verdictCode === 'HEALTHY') {
            $why = $best ? 'made of ' . implode(', ', $best) : 'its foods score well';
        } else {
            $why = $weak ? 'held back by ' . implode(', ', $weak) : 'its foods score only moderately';
        }
        $stapleNames = array_values(array_map(function ($i) { return $i['food']; }, array_filter($pack['items'], function ($i) { return $i['role'] === 'STAPLE'; })));
        $note = $stapleNames ? ' ' . Js::listJoin($stapleNames) . ' count as cooking staples: use in small amounts.' : '';
        $summary = $labels[$verdictCode] . ': ' . $why . '.' . $note;

        $warnings = [];
        if ($pack['unmatched'] && $verdictCode !== 'UNKNOWN') $warnings[] = 'Not graded (no nutrition data): ' . implode(', ', $pack['unmatched']);

        return array_replace($report, $head, [
            'verdict' => ['code' => $verdictCode, 'label' => $labels[$verdictCode], 'summary' => $summary],
            'breakdown' => ['score' => $pack['score'], 'base' => 0, 'positives' => [], 'penalties' => [], 'caps' => [], 'floor' => null, 'pack' => true],
            'highlights' => $best ? ['Made of ' . implode(', ', $best)] : [],
            'warnings' => $warnings,
            'missingFacts' => [],
            'notMeasured' => [],
            'nutriScore' => null,
            'pack' => $pack,
        ]);
    }

    // ------------------------------------------------------------------ one item

    /**
     * Score and per-100 g macros of one listed food: ICMR-NIN tables when the name
     * matches well, else the shop's catalogue (every word of the name must be in the product).
     * @return array{score:int, complete:bool, per100:array, source:string, matchedTo:string}|null
     */
    private static function lookup(string $food): ?array
    {
        if ($food === '') return null;
        // Salt has no calories or macros; it is a staple, so it only needs to be listed.
        if (preg_match('/\bsalt\b/i', $food)) {
            return ['score' => null, 'complete' => true, 'per100' => ['calories' => 0, 'protein' => 0, 'carbs' => 0, 'fat' => 0, 'fiber' => 0], 'source' => 'Mineral (no calories)', 'matchedTo' => 'Salt'];
        }
        // Table sugar: pure carbohydrate (not in the tables, and never to be matched to a fruit).
        if (preg_match('/^(white |brown |cane |raw )?sugar$/i', trim($food))) {
            return ['score' => null, 'complete' => true, 'per100' => ['calories' => 398, 'protein' => 0, 'carbs' => 99.5, 'fat' => 0, 'fiber' => 0], 'source' => 'Added sugar (pure carbohydrate)', 'matchedTo' => 'Sugar'];
        }
        // The tables call it gingelly.
        $tables = preg_replace('/\bsesame\b/i', 'gingelly', $food);

        $key = trim(mb_strtolower(preg_replace('/\s+/u', ' ', $food)));
        if (isset(self::ALIASES[$key])) {
            $named = Js::find(Ifct::foods(), function ($f) use ($key) { return $f['name'] === self::ALIASES[$key]; });
            if ($named) {
                [$report, $v] = self::ifctReport($named);
                return self::result($report, $v, 'ICMR-NIN (IFCT 2017)', $named['name']);
            }
        }
        $hit = Js::find(Ifct::search($tables), function ($f) use ($tables) { return Matching::score($tables, $f['matchName'] ?? $f['name']) >= Matching::AUTO_APPLY_CONFIDENCE; });
        if ($hit) {
            [$report, $v] = self::ifctReport($hit);
            return self::result($report, $v, 'ICMR-NIN (IFCT 2017)', $hit['name']);
        }

        $words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower($food)), function ($w) { return mb_strlen($w) >= 2; }));
        if (!$words) return null;
        // Product names straight from the database: Catalog::all() grades packs, which would loop back here.
        if (self::$names === null) {
            self::$names = [];
            foreach (Shop::activeProducts() as $p) self::$names[$p['id']] = mb_strtolower((string) $p['name']);
        }
        foreach (self::$names as $productId => $name) {
            $all = true;
            foreach ($words as $w) if (!preg_match('/\b' . preg_quote($w, '/') . '/u', $name)) { $all = false; break; }
            if (!$all) continue;
            // Only the plain product, never a cooked dish ("basmati veg fried rice", "besan halwa").
            $plain = trim(preg_replace('/\(.*$/u', '', $name));
            if (preg_match('/\b(fried|fry|halwa|curry|biryani|pulao|masala|sweet|laddu|ladoo|crispy|snack|chips|namkeen|drink|juice|shake)\b/u', $plain)) continue;
            if (str_word_count($plain) > count($words) + 1) continue;
            $profile = Profiles::find((int) $productId);
            if ($profile) return self::result(Catalog::health($profile), $profile, 'EatProtein catalogue', $name);
            // No nutrition profile yet: the legacy per-100 g label values, graded as far as they go.
            $row = Db::row('SELECT cal_grm, protein_grm, carbs_grm, fat_grm FROM product_nutrition WHERE id = ?', [$productId]);
            if (!$row || (float) $row['cal_grm'] <= 0) continue;
            $per100 = ['calories' => (float) $row['cal_grm'], 'protein' => (float) $row['protein_grm'], 'carbs' => (float) $row['carbs_grm'], 'fat' => (float) $row['fat_grm'], 'fiber' => 0.0, 'sugar' => null];
            $report = HealthScore::report(['per100' => $per100, 'foodCategory' => null, 'novaGroup' => null, 'ingredients' => null, 'additives' => [], 'allergens' => [], 'micronutrients' => null, 'isBeverage' => false]);
            $result = self::result($report, ['basisGrams' => 100] + $per100, 'EatProtein catalogue (basic label values)', $name);
            // A plain nut or seed with only basic label values: its sat. fat and sodium are unknown, so the
            // grade is the average of the ICMR-NIN nuts and seeds (shown as an estimate, never as measured).
            if (preg_match('/\b(seeds?|nuts?|almonds?|walnuts?|cashews?|pistachios?|peanuts?)\b/i', $name)) {
                $result['score'] = self::nutSeedAverage();
                $result['source'] = 'EatProtein catalogue values; grade estimated from similar ICMR-NIN nuts and seeds';
            }
            return $result;
        }
        return null;
    }

    /** @return array{0: array, 1: array} the health report and values of an ICMR-NIN table food */
    private static function ifctReport(array $food): array
    {
        $v = Ifct::map($food)['values'];
        $l = $v['label'];
        $report = HealthScore::report([
            'per100' => ['calories' => $v['calories'], 'protein' => $v['protein'], 'carbs' => $v['carbs'], 'fat' => $v['fat'], 'fiber' => $v['fiber'], 'sugar' => $v['sugar']],
            'saturatedFat' => $l['saturatedFat'], 'transFat' => $l['transFat'], 'addedSugar' => $l['addedSugar'], 'sodium' => $l['sodium'],
            'cholesterol' => $l['cholesterol'], 'micronutrients' => null, 'ingredients' => null, 'additives' => [], 'allergens' => [],
            'novaGroup' => $l['novaGroup'], 'isBeverage' => false, 'proteinSource' => $l['proteinSource'], 'foodCategory' => $l['foodCategory'],
            'productForm' => 'LOOSE', 'provenance' => ['source' => 'ICMR_NIN', 'verified' => true, 'needsReview' => false],
        ]);
        return [$report, $v];
    }

    /** @var int|null */
    private static $nutSeedAverage = null;

    /** Average EatProtein score of the plain nuts and seeds in the ICMR-NIN tables. */
    private static function nutSeedAverage(): int
    {
        if (self::$nutSeedAverage === null) {
            $scores = [];
            foreach (Ifct::foods() as $f) {
                if (($f['group'] ?? '') !== 'Nuts and Oil Seeds' || preg_match('/oil|coconut|cake|flour|roasted|fried/i', $f['name'])) continue;
                $scores[] = (int) (self::ifctReport($f)[0]['breakdown']['score'] ?? 0);
            }
            self::$nutSeedAverage = $scores ? (int) round(array_sum($scores) / count($scores)) : 65;
        }
        return self::$nutSeedAverage;
    }

    private static function result(array $report, array $values, string $source, string $matchedTo): array
    {
        $per100 = isset($values['basisGrams'])
            ? Engine\NutritionEngine::per100g($values)
            : [];
        return [
            'score' => (int) ($report['breakdown']['score'] ?? 0),
            'complete' => $report['eatProteinScore'] !== null,
            'per100' => $per100,
            'source' => $source,
            'matchedTo' => $matchedTo,
        ];
    }
}
