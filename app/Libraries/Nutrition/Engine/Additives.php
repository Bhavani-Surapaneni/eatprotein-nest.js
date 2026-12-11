<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Ingredient intelligence: additives (INS numbers), allergens and NOVA
 * processing level, all derived from the ingredient text on the pack.
 */
class Additives
{
    /**
     * Additives with a known concern. HIGH: banned or warning-labelled by a
     * major regulator (EU "may affect activity and attention in children"
     * colours, titanium dioxide, nitrites, BHA, bromate, erythrosine).
     * MODERATE: artificial sweeteners, preservatives and emulsifiers with open
     * safety questions. Any other INS number is treated as LOW.
     */
    public const KNOWN = [
        '102' => ['Tartrazine', 'HIGH'],
        '104' => ['Quinoline yellow', 'HIGH'],
        '110' => ['Sunset yellow', 'HIGH'],
        '122' => ['Carmoisine', 'HIGH'],
        '124' => ['Ponceau 4R', 'HIGH'],
        '127' => ['Erythrosine', 'HIGH'],
        '129' => ['Allura red', 'HIGH'],
        '171' => ['Titanium dioxide', 'HIGH'],
        '249' => ['Potassium nitrite', 'HIGH'],
        '250' => ['Sodium nitrite', 'HIGH'],
        '251' => ['Sodium nitrate', 'HIGH'],
        '252' => ['Potassium nitrate', 'HIGH'],
        '320' => ['BHA', 'HIGH'],
        '924' => ['Potassium bromate', 'HIGH'],

        '133' => ['Brilliant blue', 'MODERATE'],
        '150c' => ['Ammonia caramel', 'MODERATE'],
        '150d' => ['Sulphite ammonia caramel', 'MODERATE'],
        '210' => ['Benzoic acid', 'MODERATE'],
        '211' => ['Sodium benzoate', 'MODERATE'],
        '212' => ['Potassium benzoate', 'MODERATE'],
        '220' => ['Sulphur dioxide', 'MODERATE'],
        '223' => ['Sodium metabisulphite', 'MODERATE'],
        '224' => ['Potassium metabisulphite', 'MODERATE'],
        '319' => ['TBHQ', 'MODERATE'],
        '321' => ['BHT', 'MODERATE'],
        '407' => ['Carrageenan', 'MODERATE'],
        '433' => ['Polysorbate 80', 'MODERATE'],
        '450' => ['Diphosphates', 'MODERATE'],
        '451' => ['Triphosphates', 'MODERATE'],
        '452' => ['Polyphosphates', 'MODERATE'],
        '466' => ['Carboxymethyl cellulose', 'MODERATE'],
        '621' => ['Monosodium glutamate (MSG)', 'MODERATE'],
        '627' => ['Disodium guanylate', 'MODERATE'],
        '631' => ['Disodium inosinate', 'MODERATE'],
        '635' => ['Disodium ribonucleotides', 'MODERATE'],
        '950' => ['Acesulfame K', 'MODERATE'],
        '951' => ['Aspartame', 'MODERATE'],
        '954' => ['Saccharin', 'MODERATE'],
        '955' => ['Sucralose', 'MODERATE'],

        '100' => ['Curcumin', 'LOW'],
        '160a' => ['Beta-carotene', 'LOW'],
        '202' => ['Potassium sorbate', 'LOW'],
        '260' => ['Acetic acid', 'LOW'],
        '270' => ['Lactic acid', 'LOW'],
        '296' => ['Malic acid', 'LOW'],
        '300' => ['Ascorbic acid (vitamin C)', 'LOW'],
        '306' => ['Tocopherols (vitamin E)', 'LOW'],
        '322' => ['Lecithin', 'LOW'],
        '330' => ['Citric acid', 'LOW'],
        '331' => ['Sodium citrate', 'LOW'],
        '412' => ['Guar gum', 'LOW'],
        '415' => ['Xanthan gum', 'LOW'],
        '440' => ['Pectin', 'LOW'],
        '500' => ['Sodium bicarbonate', 'LOW'],
        '503' => ['Ammonium bicarbonate', 'LOW'],
        '960' => ['Steviol glycosides (stevia)', 'LOW'],
    ];

    /** Additives listed by name instead of INS number. */
    private const NAMES = [
        ['/tartrazine/', '102'],
        ['/sunset yellow/', '110'],
        ['/carmoisine/', '122'],
        ['/titanium dioxide/', '171'],
        ['/sodium nitrite/', '250'],
        ['/sodium benzoate/', '211'],
        ['/potassium sorbate/', '202'],
        ['/\bbha\b|butylated hydroxyanisole/', '320'],
        ['/\bbht\b|butylated hydroxytoluene/', '321'],
        ['/\btbhq\b/', '319'],
        ['/carrageenan/', '407'],
        ['/\bmsg\b|monosodium glutamate/', '621'],
        ['/acesulfame/', '950'],
        ['/aspartame/', '951'],
        ['/saccharin/', '954'],
        ['/sucralose/', '955'],
    ];

    private const INS_CODE = '/\b(?:ins|e)\s*[-:]?\s*(\d{3,4}[a-d]?)\b/i';
    /** Bare numbers with a sub-index are always INS codes: "503(ii)". */
    private const INDEXED_CODE = '/\b(\d{3,4}[a-d]?)\s*\((?:i{1,3}|iv|vi{0,3})\)/i';
    /**
     * Indian labels often list bare numbers after the functional class:
     * "raising agents [503(ii), 500(ii)]", "emulsifier (471, 322)".
     */
    private const CLASS_LIST = '/(?:raising agents?|emulsifiers?|stabili[sz]ers?|preservatives?|acidity regulators?|colou?rs?|antioxidants?|thickeners?|thickening agents?|flavou?r enhancers?|sweeteners?|humectants?|anti-?caking agents?|gelling agents?|firming agents?)\s*(?:[([]\s*((?:[^()[\]]|\([ivx]+\))*)|:\s*((?:\d{3,4}[a-d]?(?:\s*\([ivx]+\))?(?=\s*(?:[,&;)\]]|$))[\s,&]*)+))/i';

    /** "INS 211" style code from any spelling: "E211", "ins-211", "211". */
    public static function normalize(string $code): ?string
    {
        return preg_match('/(\d{3,4}[a-d]?)/i', $code, $m) ? 'INS ' . strtolower($m[1]) : null;
    }

    /** INS codes found in an ingredient list, e.g. ["INS 211", "INS 330"]. */
    public static function extract(?string $ingredients): array
    {
        if (!$ingredients) return [];
        $text = mb_strtolower($ingredients);
        $codes = [];

        preg_match_all(self::INS_CODE, $text, $m);
        foreach ($m[1] as $code) $codes['INS ' . $code] = true;
        preg_match_all(self::INDEXED_CODE, $text, $m);
        foreach ($m[1] as $code) $codes['INS ' . $code] = true;
        preg_match_all(self::CLASS_LIST, $text, $sets, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($sets as $set) {
            $list = $set[1] ?? $set[2] ?? '';
            preg_match_all('/\b\d{3,4}[a-d]?\b/', $list, $nums);
            foreach ($nums[0] as $code) $codes['INS ' . $code] = true;
        }
        foreach (self::NAMES as [$pattern, $code]) {
            if (preg_match($pattern, $text)) $codes['INS ' . $code] = true;
        }

        return Js::sortStrings(array_map('strval', array_keys($codes)));
    }

    private const ADVICE = ['HIGH' => 'Best avoided', 'MODERATE' => 'Best limited', 'LOW' => 'No known concern'];

    /** Functional class by INS number range (Codex Alimentarius numbering). */
    private const PURPOSES = [
        [100, 199, 'Colour'],
        [200, 299, 'Preservative'],
        [300, 399, 'Antioxidant or acidity regulator'],
        [400, 499, 'Thickener, stabiliser or emulsifier'],
        [500, 599, 'Acidity regulator or raising agent'],
        [600, 699, 'Flavour enhancer'],
        [900, 919, 'Glazing agent'],
        [920, 929, 'Flour treatment agent'],
        [950, 969, 'Sweetener'],
        [1400, 1459, 'Modified starch'],
    ];

    /** code, name, concern, purpose, advice */
    public static function describe(string $code): array
    {
        $number = preg_replace('/^INS\s*/i', '', $code);
        $info = self::KNOWN[$number] ?? null;
        $concern = $info[1] ?? 'LOW';
        $n = (int) $number;
        $purpose = null;
        if (preg_match('/^\s*[-+]?\d/', $number)) {
            foreach (self::PURPOSES as [$from, $to, $p]) {
                if ($n >= $from && $n <= $to) { $purpose = $p; break; }
            }
        }
        return [
            'code' => $code,
            'name' => $info[0] ?? null,
            'concern' => $concern,
            'purpose' => $purpose,
            'advice' => self::ADVICE[$concern],
        ];
    }

    /** FSSAI (Labelling and Display) 2020 mandatory allergen declarations. */
    public const ALLERGENS = ['GLUTEN', 'CRUSTACEAN', 'MILK', 'EGG', 'FISH', 'PEANUT', 'TREE_NUT', 'SOY', 'SULPHITE'];

    private const ALLERGEN_PATTERNS = [
        'GLUTEN' => '/wheat|barley|\brye\b|\boats?\b|maida|\batta\b|semolina|sooji|suji|rava|gluten|spelt/',
        'CRUSTACEAN' => '/prawn|shrimp|crab|lobster|crustacean/',
        'MILK' => '/milk|whey|casein|butter|ghee|cheese|paneer|\bcurd\b|yog(h)?urt|cream|lactose|khoa|khoya/',
        'EGG' => '/\beggs?\b|albumin/',
        'FISH' => '/\bfish\b|anchov|tuna|salmon|sardine/',
        'PEANUT' => '/peanut|groundnut/',
        'TREE_NUT' => '/almond|cashew|walnut|pistachio|hazelnut|pecan|macadamia|brazil nut/',
        'SOY' => '/\bsoy|\bsoya/',
        'SULPHITE' => '/sulphite|sulfite|metabisulphite|sulphur dioxide|\bins\s*22[0-8]\b/',
    ];

    /** Allergens suggested by the ingredient text (may over-report, never under). */
    public static function detectAllergens(?string $ingredients): array
    {
        if (!$ingredients) return [];
        $text = preg_replace('/\begg\s?less\b|\bwithout egg\b/', '', mb_strtolower($ingredients));
        return Js::filter(self::ALLERGENS, function ($a) use ($text) {
            return preg_match(self::ALLERGEN_PATTERNS[$a], $text) === 1;
        });
    }

    public const NOVA_LABELS = [
        1 => 'Unprocessed or minimally processed',
        2 => 'Processed culinary ingredient',
        3 => 'Processed food',
        4 => 'Ultra-processed food',
    ];

    /**
     * Ingredients that only industrial formulations use (NOVA 4 markers).
     * Additive classes: colours (1xx), thickeners/emulsifiers (4xx), flavour
     * enhancers (62x-64x), glazing agents (90x) and sweeteners (95x-96x).
     */
    private const ULTRA_PROCESSED = '/artificial(ly)? flavou?r|nature[\s-]identical|flavou?r(ing)?s?\b(?! of)|hydrogenated|interesterified|high[\s-]fructose|invert sugar|glucose syrup|corn syrup|maltodextrin|dextrose|protein isolate|hydroly[sz]ed|modified starch|emulsifier|stabili[sz]er|thickener|colou?r\b|sweetener/';
    private const UPF_ADDITIVE = '/^INS (1\d\d|4\d\d|6[2-4]\d|90\d|9[56]\d)/';

    /** Culinary ingredients: used in cooking, not eaten alone (NOVA 2). */
    private const CULINARY = '/^(refined |cold[\s-]pressed |iodi[sz]ed |rock |sea )*(\w+ )?(oil|ghee|butter|sugar|salt|jaggery|honey|vinegar|starch)$/D';

    /** Raw top-level parts of "a, b (c, d), e". */
    public static function splitTopLevel(string $ingredients): array
    {
        $parts = [];
        $depth = 0;
        $current = '';
        $length = strlen($ingredients);
        for ($i = 0; $i < $length; $i++) {
            $char = $ingredients[$i];
            if ($char === '(' || $char === '[') $depth++;
            if ($char === ')' || $char === ']') $depth = max(0, $depth - 1);
            if (($char === ',' || $char === ';') && $depth === 0) {
                $parts[] = $current;
                $current = '';
            } else {
                $current .= $char;
            }
        }
        $parts[] = $current;
        return $parts;
    }

    private static function cleanIngredient(string $raw): string
    {
        $text = preg_replace('/\(.*?\)|\[.*?\]/', '', $raw);
        $text = preg_replace('/\d+(\.\d+)?\s*%/', '', $text);
        $text = preg_replace('/^\s*ingredients?\s*:/i', '', $text);
        return mb_strtolower(self::trim($text));
    }

    /** String.prototype.trim: also strips non-breaking spaces. */
    public static function trim(string $text): string
    {
        $out = preg_replace('/^[\s\x{00A0}\x{FEFF}\x{2000}-\x{200A}\x{3000}]+|[\s\x{00A0}\x{FEFF}\x{2000}-\x{200A}\x{3000}]+$/u', '', $text);
        return $out === null ? trim($text) : $out;
    }

    /** Splits "a, b (c, d), e" at top-level commas. */
    public static function splitIngredients(string $ingredients): array
    {
        return Js::filter(array_map([self::class, 'cleanIngredient'], self::splitTopLevel($ingredients)), 'strlen');
    }

    /** Ingredients nutrition guidance asks people to limit, first match wins. */
    private const INGREDIENT_NOTES = [
        ['/hydrogenated|interesterified|vanaspati|margarine|shortening/', 'AVOID', 'Hydrogenated fat, a source of trans fat'],
        ['/\bsugar\b|sucrose|fructose|glucose|dextrose|corn syrup|invert syrup/', 'LIMIT', 'Added sugar'],
        ['/maltodextrin|modified starch/', 'LIMIT', 'Highly processed starch'],
        ['/\bpalm(olein)?\b/', 'LIMIT', 'Palm oil, high in saturated fat'],
        ['/maida|refined (wheat )?flour/', 'LIMIT', 'Refined flour, low in fibre'],
        ['/artificial|nature[\s-]identical|synthetic/', 'LIMIT', 'Artificial flavour or colour'],
    ];

    /**
     * Statements printed after the list ("Contains wheat and milk.", "Numbers in
     * brackets as per..."). A full stop before one ends the list, even inside a
     * bracket the label forgot to close.
     */
    private const STATEMENT_START = '/\.\s+(?=\(?\s*(?:numbers? in brackets|contains\b|may contain|allergen))/i';
    /** "Contains added flavour (...)" is an ingredient, not an allergen statement. */
    private const INGREDIENT_STATEMENT = '/^contains (?=added|permitted|artificial|natural)/i';

    /**
     * The ingredient list as customers read it, in pack order: clean names
     * ("Refined wheat flour") flagged where guidance says to limit or avoid.
     * Each item: name, flag (OK / LIMIT / AVOID), note.
     */
    public static function describeIngredients(?string $ingredients): array
    {
        if ($ingredients === null || self::trim($ingredients) === '') return [];
        $pieces = preg_split(self::STATEMENT_START, $ingredients);
        $list = array_shift($pieces);
        $extra = [];
        foreach ($pieces as $s) {
            if (preg_match(self::INGREDIENT_STATEMENT, $s)) $extra[] = preg_replace(self::INGREDIENT_STATEMENT, '', $s, 1);
        }

        $seen = [];
        $items = [];
        foreach (array_merge(self::splitTopLevel($list), $extra) as $raw) {
            $name = self::cleanIngredient($raw);
            // Bare INS numbers and unclosed brackets left over from the additive list.
            $name = preg_replace('/[()[\]]/', ' ', $name);
            $name = preg_replace('/\s+\d{3,4}[a-d]?\b/', '', $name);
            $name = preg_replace('/\s+,/', ',', $name);
            $name = preg_replace('/\s{2,}/', ' ', $name);
            $name = preg_replace('/[.\s]+$/D', '', $name);
            $name = self::trim($name);
            if ($name === '' || preg_match('/^\d/', $name) || isset($seen[$name])) continue;
            $seen[$name] = true;
            $items[] = array_merge(['name' => Js::upperFirst($name)], self::flagIngredient(mb_strtolower($raw)));
        }
        return $items;
    }

    private static function flagIngredient(string $raw): array
    {
        $additives = array_map([self::class, 'describe'], self::extract($raw));
        $worst = Js::find($additives, function ($a) { return $a['concern'] === 'HIGH'; })
            ?? Js::find($additives, function ($a) { return $a['concern'] === 'MODERATE'; });
        $known = Js::find(self::INGREDIENT_NOTES, function ($n) use ($raw) { return preg_match($n[0], $raw) === 1; });

        if ($worst && ($worst['concern'] === 'HIGH' || !$known)) {
            return [
                'flag' => $worst['concern'] === 'HIGH' ? 'AVOID' : 'LIMIT',
                'note' => 'Contains ' . ($worst['name'] ?? $worst['code']) . ', ' . strtolower($worst['advice']),
            ];
        }
        return $known ? ['flag' => $known[1], 'note' => $known[2]] : ['flag' => 'OK', 'note' => null];
    }

    /**
     * NOVA group estimated from the ingredient list; null when there is no list.
     * Admin-entered NOVA always wins over this estimate.
     */
    public static function estimateNova(?string $ingredients, ?array $additives = []): ?int
    {
        if ($ingredients === null || self::trim($ingredients) === '') return null;
        $additives = $additives ?? [];
        $text = mb_strtolower($ingredients);

        if (preg_match(self::ULTRA_PROCESSED, $text) || Js::some($additives, function ($code) {
            return preg_match(self::UPF_ADDITIVE, $code) === 1;
        })) {
            return 4;
        }

        $items = self::splitIngredients($ingredients);
        $culinary = Js::filter($items, function ($item) { return preg_match(self::CULINARY, $item) === 1; });

        if (count($culinary) === count($items)) return 2;
        if (count($culinary) > 0 || count($additives) > 0) return 3;
        return 1;
    }
}
