<?php

namespace App\Libraries\Nutrition\Sources;

use App\Libraries\Nutrition\Engine\Js;

/**
 * Name matching between catalog products and external database entries.
 * Catalog names are bilingual and noisy ("Moong Dal (పెసరపప్పు) 500g"),
 * USDA uses English reference names ("Mung beans, mature seeds, raw").
 */
class Matching
{
    /** A name match at or above this is saved automatically (and flagged for review). */
    public const AUTO_APPLY_CONFIDENCE = 0.8;
    /** Below this a candidate is not worth showing. */
    public const MIN_SUGGEST_CONFIDENCE = 0.5;

    /** Indian food words -> the English words reference databases use. Empty = drop. */
    private const SYNONYMS = [
        'moong' => ['mung'],
        'green gram' => ['mung'],
        'toor' => ['pigeon', 'pea'],
        'arhar' => ['pigeon', 'pea'],
        'tuvar' => ['pigeon', 'pea'],
        'chana' => ['chickpea'],
        'chole' => ['chickpea'],
        'kabuli' => ['chickpea'],
        'bengal gram' => ['chickpea'],
        'rajma' => ['kidney', 'bean'],
        'masoor' => ['lentil'],
        'urad' => ['mungo'],
        'dal' => [],
        'daal' => [],
        'dhal' => [],
        'dahi' => ['yogurt'],
        'curd' => ['yogurt'],
        'atta' => ['whole', 'wheat', 'flour'],
        'maida' => ['wheat', 'flour', 'white'],
        'besan' => ['chickpea', 'flour'],
        'sooji' => ['semolina'],
        'suji' => ['semolina'],
        'rava' => ['semolina'],
        'poha' => ['rice', 'flake'],
        'aloo' => ['potato'],
        'palak' => ['spinach'],
        'bhindi' => ['okra'],
        'ladies finger' => ['okra'],
        'gobi' => ['cauliflower'],
        'baingan' => ['eggplant'],
        'brinjal' => ['eggplant'],
        'methi' => ['fenugreek'],
        'capsicum' => ['pepper', 'sweet'],
        'dhaniya' => ['coriander'],
        'pudina' => ['mint'],
        'karela' => ['bitter', 'melon'],
        'anda' => ['egg'],
        'kodi' => ['chicken'],
        'murgh' => ['chicken'],
        'mutton' => ['lamb'],
        'keema' => ['ground'],
        'prawn' => ['shrimp'],
        'badam' => ['almond'],
        'kaju' => ['cashew'],
        'pista' => ['pistachio'],
        'akhrot' => ['walnut'],
        'kismis' => ['raisin'],
        'jowar' => ['sorghum'],
        'bajra' => ['millet'],
        'ragi' => ['millet'],
        'beetroot' => ['beet'],
        'pine apple' => ['pineapple'],
        'muskmelon' => ['cantaloupe'],
        'sapota' => ['sapodilla'],
        'chikoo' => ['sapodilla'],
        'khajur' => ['date'],
        'kharjura' => ['date'],
        'karjura' => ['date'],
        'amla' => ['gooseberry'],
        'lauki' => ['gourd'],
        'bottle gourd' => ['gourd'],
        'kheera' => ['cucumber'],
        'tamatar' => ['tomato'],
        'gajar' => ['carrot'],
    ];

    /** Marketing / packaging words that say nothing about the food. */
    private const STOPWORDS = [
        'and', 'with', 'of', 'the', 'in', 'a', 'an', 'for', 'or', 'only',
        'fresh', 'premium', 'pack', 'combo', 'special', 'best', 'quality', 'organic',
        'boneless', 'skinless', 'medium', 'small', 'large', 'big', 'mini', 'pure',
        'natural', 'homemade', 'home', 'made', 'style', 'desi', 'farm', 'india', 'indian',
    ];

    private const PHRASES_TO_DROP = ['/curry\s+cut/', '/with\s+skin/'];
    private const QUANTITY = '/\b\d+(\.\d+)?\s*(g|gm|gms|gram|grams|kg|ml|l|ltr|litre|pcs?|pieces?|nos?|pack)\b/';

    /** "Moong Dal (పెసరపప్పు) 500g" -> "moong dal" */
    public static function cleanName(string $name): string
    {
        $text = explode("\n", $name)[0];
        $text = preg_replace('/\([^)]*[\x{0080}-\x{10FFFF}][^)]*\)/u', ' ', $text) ?? $text; // (Telugu name)
        $text = preg_replace('/[\x{0080}-\x{10FFFF}]+/u', ' ', $text) ?? $text;
        $text = strtolower($text);
        foreach (self::PHRASES_TO_DROP as $re) $text = preg_replace($re, ' ', $text);
        $text = preg_replace(self::QUANTITY, ' ', $text);
        $text = preg_replace('/[^a-z0-9]+/', ' ', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    private static function singular(string $word): string
    {
        $len = strlen($word);
        if ($len > 4 && substr($word, -3) === 'ies') return substr($word, 0, -3) . 'y';
        if ($len > 3 && substr($word, -1) === 's' && substr($word, -2) !== 'ss') return substr($word, 0, -1);
        return $word;
    }

    /** Meaningful words, singular, with Indian terms translated. */
    public static function tokens(string $text, bool $translate = true): array
    {
        $clean = self::cleanName($text);
        $out = [];
        if ($translate) {
            foreach (self::SYNONYMS as $phrase => $words) {
                if (strpos($phrase, ' ') !== false && ($pos = strpos($clean, $phrase)) !== false) {
                    $clean = substr_replace($clean, ' ', $pos, strlen($phrase));
                    array_push($out, ...$words);
                }
            }
        }
        foreach (explode(' ', $clean) as $word) {
            if ($word === '' || in_array($word, self::STOPWORDS, true)) continue;
            $w = self::singular($word);
            if ($translate && array_key_exists($w, self::SYNONYMS)) array_push($out, ...self::SYNONYMS[$w]);
            elseif ($translate && array_key_exists($word, self::SYNONYMS)) array_push($out, ...self::SYNONYMS[$word]);
            else $out[] = $w;
        }
        return Js::unique($out);
    }

    /** Search text for a reference database (English words). */
    public static function searchQuery(string $name): string
    {
        return implode(' ', self::tokens($name));
    }

    /**
     * 0-1 match between a catalog product and a database entry. Mostly how
     * many of the product's words the entry covers, a little how specific the
     * entry is.
     */
    public static function score(string $productName, string $candidateName, ?string $candidateBrand = null): float
    {
        $q = self::tokens($productName);
        $c = self::tokens($candidateName . ' ' . ($candidateBrand ?? ''));
        if (!$q || !$c) return 0;

        $hits = count(array_filter($q, function ($t) use ($c) { return in_array($t, $c, true); }));
        $coverage = $hits / count($q);
        $precision = $hits / count($c);
        return Js::round($coverage * (0.8 + 0.2 * $precision) * 100) / 100;
    }

    /** Small preferences between otherwise equal candidates: groceries raw, dishes cooked. */
    public static function preparationBonus(string $candidateName, bool $isDish): float
    {
        $raw = preg_match('/\braw\b/i', $candidateName) === 1;
        $cooked = preg_match('/\b(cooked|boiled|fried|roasted|baked|stewed|grilled)\b/i', $candidateName) === 1;
        if ($isDish) return $cooked ? 0.02 : ($raw ? -0.05 : 0);
        return $raw ? 0.03 : ($cooked ? -0.05 : 0);
    }
}
