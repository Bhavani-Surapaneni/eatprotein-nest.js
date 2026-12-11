<?php

namespace App\Libraries\Nutrition\Sources;

use App\Libraries\Nutrition\Engine\Additives;
use App\Libraries\Nutrition\Engine\Js;

/**
 * Is a database entry the same food as our product, or only a similar name?
 * Before any values are used, the entry must be the same food (every word of
 * the product, no other fruit or vegetable), in the same form (juice or
 * whole, raw or cooked) and, for food sold loose or made fresh, not a
 * sweetened, canned or otherwise processed product.
 *
 * Pure functions; the reasons are shown to admins.
 */
class Identity
{
    /**
     * Name searches go one database at a time, in this order, and stop at the
     * first that has this exact food. A barcode is checked before all of them.
     */
    public const NAME_SEARCH_ORDER = ['INDIAN_RECIPE', 'ICMR_NIN', 'USDA', 'OPEN_FOOD_FACTS', 'FATSECRET'];

    /** What the identity check requires, for the rules page. */
    public const RULES = [
        'Every food word of the product is in the entry (brand and pack words are not required)',
        'No other fruit or vegetable in the entry ("apple-banana" is not banana); no baby food',
        'Same form: a juice matches only a juice, the whole food only the whole food',
        'Loose and freshly made food: not sweetened, not a juice drink, nectar or concentrate',
        'Loose raw food: not canned, dried, frozen, cooked or fried',
        'A packaged product stands in for fresh food only if its ingredients show no added sugar, no additives, NOVA 1',
    ];

    /** Fruit and vegetables named in database entries (after translation, singular). */
    private const PRODUCE = [
        'apple', 'apricot', 'avocado', 'banana', 'blackberry', 'blueberry', 'cherry', 'coconut', 'cranberry', 'date',
        'fig', 'grape', 'grapefruit', 'guava', 'jackfruit', 'kiwi', 'kiwifruit', 'lemon', 'lime', 'litchi', 'lychee',
        'mango', 'muskmelon', 'cantaloupe', 'watermelon', 'orange', 'papaya', 'passion', 'peach', 'pear',
        'pineapple', 'plum', 'pomegranate', 'prune', 'raspberry', 'sapodilla', 'strawberry', 'tangerine',
        'beet', 'carrot', 'cucumber', 'celery', 'tomato', 'spinach', 'kale', 'cabbage', 'cauliflower', 'broccoli',
        'potato', 'onion', 'garlic', 'ginger', 'pumpkin', 'gourd', 'okra', 'eggplant', 'radish', 'turnip',
        'corn', 'mushroom', 'lettuce', 'aloe', 'wheatgrass', 'amla', 'gooseberry',
    ];

    /** Words that say what the food is (besides PRODUCE). */
    private const FOOD_WORDS = [
        'chicken', 'lamb', 'goat', 'mutton', 'beef', 'pork', 'fish', 'shrimp', 'crab', 'egg', 'liver',
        'rice', 'wheat', 'flour', 'oat', 'millet', 'sorghum', 'barley', 'quinoa', 'semolina',
        'mung', 'pigeon', 'chickpea', 'kidney', 'lentil', 'mungo', 'soybean', 'tofu',
        'milk', 'yogurt', 'paneer', 'cheese', 'butter', 'ghee', 'cream', 'oil',
        'almond', 'cashew', 'peanut', 'walnut', 'pistachio', 'raisin', 'seed', 'flax', 'chia', 'sesame',
    ];

    /** Words that turn a food into another product. */
    private const OTHER_PRODUCT = '/\b(baby ?food|infant|toddler|formula)\b/i';
    private const JUICE_LIKE = '/\b(juice|drink|nectar|smoothie|cocktail|beverage|squash)\b/i';
    /** A sweetened or diluted drink is not a pressed juice. */
    private const NOT_PRESSED = '/\b(drink|nectar|cocktail|squash|ade|beverage|punch|concentrate|powder|frozen)\b/i';
    private const SWEETENED = '/(?<!un)sweetened|added sugar|with sugar|sugar added|\bsyrup\b|\bhoney\b|\bcandied\b/i';
    private const NOT_RAW = '/\b(canned|bottled|pickled|dried|dehydrated|frozen|powder|candied|fried|cooked|boiled|roasted|baked|stewed|grilled|braised|breaded|battered|cured|smoked|salted|sauce|soup|puree|paste|chips|dish)\b/i';
    /** Ingredient words that mean sugar was added to a packaged juice. */
    private const SUGAR_INGREDIENT = '/\b(sugar|sucrose|glucose|fructose|dextrose|syrup|honey|jaggery|maltodextrin|sweetener)\b/i';

    private static function isFoodWord(string $w): bool
    {
        return in_array($w, self::PRODUCE, true) || in_array($w, self::FOOD_WORDS, true);
    }

    /**
     * Checks a candidate against the product. Lenient about wording ("Beets,
     * raw" for "Beetroot"), strict about what the food is.
     * product: name, form (LOOSE / FRESH_PREPARED / PACKAGED / null), isDish.
     * candidate: name, brand, branded, ingredients, additives, novaGroup.
     */
    public static function check(array $product, array $candidate): array
    {
        $reasons = [];
        $productName = mb_strtolower($product['name']);
        $candidateName = mb_strtolower($candidate['name'] . ' ' . ($candidate['brand'] ?? ''));
        $productWords = Matching::tokens($product['name']);
        $candidateWords = Matching::tokens($candidateName);

        // 1. Same food: every food word of the product is in the entry.
        $missing = Js::filter($productWords, function ($w) use ($candidateWords) {
            return self::isFoodWord($w) && !in_array($w, $candidateWords, true);
        });
        if ($missing) $reasons[] = 'does not mention ' . implode(', ', $missing);

        // 2. No other fruit or vegetable ("apple-banana" is not banana).
        $otherProduce = Js::filter($candidateWords, function ($w) use ($productWords) {
            return in_array($w, self::PRODUCE, true) && !in_array($w, $productWords, true);
        });
        if ($otherProduce) $reasons[] = 'also contains ' . implode(', ', $otherProduce);

        if (preg_match(self::OTHER_PRODUCT, $candidateName) && !preg_match(self::OTHER_PRODUCT, $productName)) $reasons[] = 'is baby food';

        // 3. Same form: a juice is not the whole food, and the other way round.
        $productIsJuice = preg_match(self::JUICE_LIKE, $productName) === 1;
        $candidateIsJuice = preg_match(self::JUICE_LIKE, $candidateName) === 1;
        if ($productIsJuice !== $candidateIsJuice) {
            $reasons[] = $productIsJuice ? 'is the whole food, not a juice' : 'is a drink, not the whole food';
        }

        // 4. Loose and freshly made food: no processed product of the same name.
        $form = $product['form'] ?? null;
        if ($form === 'LOOSE' || $form === 'FRESH_PREPARED') {
            if (preg_match(self::SWEETENED, $candidateName) && !preg_match(self::SWEETENED, $productName)) $reasons[] = 'is sweetened';
            if ($productIsJuice && preg_match(self::NOT_PRESSED, $candidateName) && !preg_match(self::NOT_PRESSED, $productName)) {
                $reasons[] = 'is a juice drink or concentrate, not a pressed juice';
            }
            if ($form === 'LOOSE' && empty($product['isDish'])) {
                if (preg_match(self::NOT_RAW, $candidateName, $m) && strpos($productName, $m[1]) === false) {
                    $reasons[] = "is {$m[1]}, not the raw food";
                }
            }
            if (!empty($candidate['branded'])) array_push($reasons, ...self::packedProductReasons($candidate));
        }

        return ['ok' => count($reasons) === 0, 'reasons' => Js::unique($reasons)];
    }

    /**
     * A packaged product can stand in for a food made fresh only when its pack
     * says it is that food and nothing else.
     */
    private static function packedProductReasons(array $candidate): array
    {
        $reasons = [];
        $ingredients = Additives::trim((string) ($candidate['ingredients'] ?? ''));
        if ($ingredients === '') return ['is a packaged product with no ingredient list'];
        if (preg_match(self::SUGAR_INGREDIENT, $ingredients)) $reasons[] = 'is a packaged product with added sugar';
        if (!empty($candidate['additives'])) $reasons[] = 'is a packaged product with additives';
        $nova = $candidate['novaGroup'] ?? null;
        if (($nova ?? 1) > 1) $reasons[] = 'is a processed packaged product (NOVA ' . Js::num($nova) . ')';
        return $reasons;
    }
}
