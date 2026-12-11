<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Most of what Indian customers buy is not packaged: vegetables, fruit,
 * chicken and fish from the counter, loose dal, rice and millets. The
 * store's own category says what a product is; this maps it to a food
 * category and says whether it is a whole, unprocessed food (one
 * ingredient: itself, NOVA 1) that needs no pack label to be graded.
 *
 * A hint is: foodCategory, wholeFood, form (LOOSE / FRESH_PREPARED /
 * PACKAGED / null), isBeverage.
 */
class StoreCategory
{
    public const PRODUCT_FORMS = ['LOOSE', 'FRESH_PREPARED', 'PACKAGED'];

    public const NO_HINT = ['foodCategory' => null, 'wholeFood' => false, 'form' => null, 'isBeverage' => false];

    /**
     * Names that mean the product was cooked, cured, flavoured or mixed.
     * "Curry cut" is raw meat or fish cut for curry, so it is not one of them.
     */
    private const PREPARED = "/pickle|achar|fry|fried|curry(?! ?cut)|\\b65\\b|tikka|kebab|kabab|marinat|nugget|sausage|salami|\\bham\\b|bacon|smoked|roast|masala|biryani|cutlet|popcorn|ready|instant|chips|powder|juice|pulp|jam|sweet|candy|salted|coated|choco|honey|flavou?r|frozen|cooked|boiled|spicy|peri|tandoori|lollipop|crispy|mix\\b|pack\\b|\\bwith\\b| 'n' |cereal|muesli|granola|flakes|noodle|pasta|vermicelli|biscuit|cookie|\\bbars?\\b/i";

    private const WHOLE_GRAIN = '/whole|atta|brown|ragi|jowar|bajra|millet|korra|samai|arika|sama|oats?\b|barley|quinoa|dalia|broken wheat|wheat\b|red rice|black rice|kodo|foxtail|barnyard|teff|amaranth|rajgira|buckwheat|kuttu|sorghum|multigrain/i';
    private const PULSE_FLOUR = '/besan|gram flour|chana flour|sattu/i';
    private const DRIED_FRUIT = '/raisin|kishmish|dates?\b|khajur|fig|anjeer|apricot|prune|cranberr|berr(y|ies)/i';
    /** Hydrogenated and blended fats: industrial trans fat, ultra-processed (never "natural" ghee). */
    private const HYDROGENATED_FAT = '/vanaspati|dalda|vegetable ghee|veg ghee|margarine|hydrogenated|shortening|bakery fat|vanaspathi/i';
    /** Soy, almond, oat... "milk": a processed plant drink, not dairy. */
    private const PLANT_MILK = '/\b(soy|soya|almond|oat|rice|coconut|cashew|peanut|plant)\s*(based\s*)?milk\b/i';
    private const PLAIN_DAIRY_EXCEPTIONS = '/flavou?r|fruit|strawberry|mango|sweet|mishti|chocolate|shake|lassi/i';

    private static function clean(?string $s): string
    {
        return mb_strtolower(Additives::trim(explode("\n", $s ?? '')[0]));
    }

    /**
     * A juice made of vegetables only counts as vegetable juice; anything with
     * fruit in it (apple-beetroot-carrot) as fruit juice, the stricter of the two.
     */
    private const VEGETABLE_JUICE = '/beet|carrot|cucumber|lauki|bottle ?gourd|ash ?gourd|petha|aloe|wheat ?grass|spinach|palak|karela|bitter ?gourd|tomato|celery|kale|amla|gooseberry|ginger|mint|pudina|coriander|curry leaf|moringa|drumstick/';
    private const FRUIT_IN_JUICE = '/apple|orange|mosambi|sweet ?lime|grape|mango|banana|pomegranate|guava|kiwi|melon|papaya|sapota|sapodilla|chikoo|dragon|berr|lemon|lime|pear|plum|litchi|lychee|jamun|fig|anjeer|dates?\b|karjura|kharjura|khajur|avocado|coconut|cherry|peach|apricot|jackfruit|custard apple|sitaphal|fruit/';
    /** Drinks sold among the juices that are not a pressed fruit or vegetable. */
    private const NOT_A_JUICE = '/dry ?fruit|badam|milk|shake|lassi|soda|mojito|lemonade|jal ?jeera|cocktail|drink|nectar|squash|syrup|sharbat|sherbet|falooda/';
    /** Words on a juice that mean sugar, salt or flavour were added. */
    private const ADDED_TO_JUICE = '/sweet(ened)?\b(?! ?lime)|sugar|honey|jaggery|masala|salt|flavou?r|ice cream/';

    public static function juiceCategory(string $name): string
    {
        $text = self::clean($name);
        return preg_match(self::VEGETABLE_JUICE, $text) && !preg_match(self::FRUIT_IN_JUICE, $text) ? 'VEGETABLE' : 'FRUIT';
    }

    private static function juiceHint(string $name, bool $freshCounter): array
    {
        if (preg_match(self::NOT_A_JUICE, $name)) return ['foodCategory' => 'BEVERAGE', 'wholeFood' => false, 'form' => null, 'isBeverage' => true];
        return [
            'foodCategory' => self::juiceCategory($name),
            // NOVA 1 includes fruit and vegetable juice with nothing added; a
            // juice bought in a pack may be sweetened or from concentrate.
            'wholeFood' => $freshCounter && !preg_match(self::ADDED_TO_JUICE, $name),
            'form' => $freshCounter ? 'FRESH_PREPARED' : null,
            'isBeverage' => true,
        ];
    }

    /** Food category and whole-food flag from the store category, sub-category and product name. */
    public static function hint(?string $category, ?string $subCategory, string $productName): array
    {
        $cat = self::clean($category);
        $sub = self::clean($subCategory);
        $name = self::clean($productName);
        $prepared = preg_match(self::PREPARED, $name) === 1;
        $whole = function (string $foodCategory) use ($prepared) {
            return ['foodCategory' => $foodCategory, 'wholeFood' => !$prepared, 'form' => $prepared ? null : 'LOOSE', 'isBeverage' => false];
        };
        $only = function (?string $foodCategory) {
            return ['foodCategory' => $foodCategory, 'wholeFood' => false, 'form' => null, 'isBeverage' => false];
        };

        // Mixed packs and restaurant food first: never whole foods.
        if (preg_match('/pack$/D', $sub)) return $only(null);
        if ($cat === 'restaurants') {
            return array_merge($only(preg_match('/mock ?tail/', $sub) ? 'BEVERAGE' : 'READY_MEAL'), ['form' => 'FRESH_PREPARED']);
        }

        switch ($sub) {
            case 'vegetables':
                return $whole('VEGETABLE');
            case 'fruits':
                return $whole('FRUIT');
            case 'juices':
                // Juices on the fruit & vegetable counter are pressed in the shop;
                // elsewhere they are often branded packs.
                return self::juiceHint($name, $cat === 'fruits & vegetables');
            case 'chicken':
            case 'mutton':
            case 'birds':
                return $prepared ? $only(null) : $whole('MEAT');
            case 'fish':
            case 'prawns':
            case 'sea foods':
                return $prepared ? $only(null) : $whole('FISH');
            case 'country eggs':
            case 'white eggs':
                return $whole('EGG');
            case 'lentils/pulses':
            case 'legumes':
                return $whole('LEGUME');
            case 'millets':
                return $whole('WHOLE_GRAIN');
            case 'grains':
            case 'cerals':
            case 'cereals':
            case 'flours & sooji':
                if (preg_match(self::PULSE_FLOUR, $name)) return $whole('LEGUME');
                if (preg_match('/flax|linseed|chia|seed/', $name)) return $whole('NUT_SEED');
                // Meal mixes and ready mixes are not one grain.
                if (preg_match('/\bmix\b|mixture/', $name)) return $only(null);
                return $whole(preg_match(self::WHOLE_GRAIN, $name) && !preg_match('/maida|sooji|rava|semolina|refined/', $name) ? 'WHOLE_GRAIN' : 'REFINED_GRAIN');
            case 'nuts':
            case 'seeds':
            case 'dry fruits':
                return $whole(preg_match(self::DRIED_FRUIT, $name) ? 'FRUIT' : 'NUT_SEED');
            case 'oils':
            case 'ghee':
            case 'butter':
                // Ghee, butter and pressed oils are processed culinary ingredients
                // (NOVA 2): their trans fat is natural milk fat, not vanaspati.
                if (preg_match(self::HYDROGENATED_FAT, $name)) return $only('OIL_FAT');
                return $only('OIL_FAT') + ['nova' => 2];
            case 'milk':
            case 'curd':
            case 'yogurt':
            case 'butter milk':
                if (preg_match(self::PLANT_MILK, $name)) return $only('BEVERAGE');
                return preg_match(self::PLAIN_DAIRY_EXCEPTIONS, $name) ? $only('DAIRY') : $whole('DAIRY');
            case 'paneer':
            case 'cheese':
            case 'lassi':
                return $only('DAIRY');
            case 'milk shakes':
            case 'mock tails':
                return $only('BEVERAGE');
            case 'sweets':
            case 'ice creams':
            case 'chocolates':
                return $only('SWEET');
            case 'snacks':
                return $only('SNACK');
            case 'cakes':
            case 'home baking':
                return $only('BAKERY');
            case 'ready to eat':
                return $only('READY_MEAL');
            default:
                return $only(null);
        }
    }

    /**
     * The form an admin set wins over the store category's guess; a barcode
     * means a sealed pack. A packed juice may be sweetened or made from
     * concentrate, so only its label can say it is unprocessed.
     */
    public static function withProductForm(array $hint, ?array $profile): array
    {
        $form = ($profile['productForm'] ?? null) ?: (!empty($profile['barcode']) ? 'PACKAGED' : $hint['form']);
        if ($form === $hint['form']) return $hint;
        return array_merge($hint, [
            'form' => $form,
            'wholeFood' => $form === 'PACKAGED' && $hint['isBeverage'] ? false : $hint['wholeFood'],
        ]);
    }

    /**
     * Defaults for fields still empty: the food category, and NOVA 1 for a
     * whole food sold without an ingredient list (loose vegetables, meat, dal,
     * juice pressed in the shop). Never overrides a value an admin or source set.
     */
    public static function hintDefaults(array $hint, array $profile): array
    {
        $defaults = [];
        if (empty($profile['foodCategory']) && $hint['foodCategory']) $defaults['foodCategory'] = $hint['foodCategory'];
        // Loose or freshly prepared, as the store category says (a barcode means packaged).
        if (empty($profile['productForm']) && !empty($hint['form'])) $defaults['productForm'] = $hint['form'];
        $ingredients = $profile['ingredients'] ?? null;
        $noIngredients = $ingredients === null || Additives::trim($ingredients) === '';
        if (($profile['novaGroup'] ?? null) === null && $hint['wholeFood'] && $noIngredients) {
            $defaults['novaGroup'] = 1;
        } elseif (($profile['novaGroup'] ?? null) === null && !empty($hint['nova']) && $noIngredients) {
            $defaults['novaGroup'] = $hint['nova'];
        }
        return $defaults;
    }
}
