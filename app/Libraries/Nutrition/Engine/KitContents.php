<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Kits and combo packs ("Solo Weekly Chicken Pack", "Weight Loss Diet 1
 * Month Kit") list their contents in the description, e.g.
 * "Chicken Breast 500g , Chicken Curry Cut 1kg". The legacy catalog stored
 * the nutrition of the whole kit in its per-100 g columns; the kit weight
 * worked out here turns those totals back into a real basis.
 *
 * A kit basis is ['kind' => 'WEIGHED', 'grams' => n] (contents add up to
 * `grams`) or ['kind' => 'TOTALS'] (values are the whole kit's totals).
 */
class KitContents
{
    private const GRAMS = [
        'g' => 1, 'gm' => 1, 'gms' => 1, 'gram' => 1, 'grams' => 1, 'kg' => 1000, 'kgs' => 1000,
        // Liquids are approximated at 1 g/ml, as in packGrams.
        'ml' => 1, 'l' => 1000, 'ltr' => 1000, 'litre' => 1000, 'liter' => 1000,
    ];

    /** Edible weight of one egg; the legacy egg packs work out at 65 kcal each. */
    private const EGG_GRAMS = 50;
    private const EGGS_PER = ['tray' => 30, 'dozen' => 12];

    /** Restaurant portions of a dish: a full plate as served by Indian takeaways. */
    private const PORTION_GRAMS = ['full' => 500, 'half' => 250, 'plate' => 500];

    /** Usual weight of one piece of counted dishes ("Chapati 8", "Idli 8 Nos"). */
    private const PIECE_GRAMS = [
        ['/\b(chapat(i|hi)s?|rotis?|phulkas?)\b/i', 40],
        ['/\bpesarattus?\b/i', 100],
        ['/\b(parathas?|parottas?)\b/i', 80],
        ['/\bidl(i|y|is)\b/i', 40],
        ['/\bdosas?\b/i', 100],
        ['/\b(puris?|pooris?)\b/i', 25],
        ['/\b(vadas?|vadais?)\b/i', 50],
    ];

    /** One serving of rice / grain dishes ("Pongal 4 Serving"). */
    private const SERVING_DISH = '/pongal|upma|poha|khichdi|kichdi|uggani|bisi\s*bele|curd\s*rice|lemon\s*rice|pulihora|tamarind\s*rice/i';
    private const SERVING_GRAMS = 200;

    private const WEIGHT = '/(\d+(?:\.\d+)?)\s*(kgs?|gms?|grams?|g|ml|ltr|litre|liter|l)\b/i';
    // "Pumpkin Seeds 100g (5Nos)": five 100 g packets
    private const TIMES = '/\(\s*(\d+)\s*(?:nos?|pcs|packs?)\s*\)/i';
    private const COUNT = '/(\d+(?:\.\d+)?)\s*(nos?|pcs|pieces?|dozens?|trays?|traes)\b/i';
    private const PORTION = '/(\d+(?:\.\d+)?)\s*(full|half|plates?)\b/i';
    private const SERVINGS = '/(\d+(?:\.\d+)?)\s*(servings?|bowls?|cups?)\b/i';
    // "Chapati 8": a bare count after the dish name
    private const BARE_COUNT = '/(\d+(?:\.\d+)?)\s*$/D';

    /** Weight of one listed item ("Chicken Breast 500g", "Eggs 1 Tray", "Chapati 8"), or null. */
    public static function itemGrams(string $text): ?float
    {
        if (preg_match(self::WEIGHT, $text, $weight, PREG_OFFSET_CAPTURE)) {
            $times = preg_match(self::TIMES, substr($text, $weight[0][1]), $t) ? (float) $t[1] : 1;
            return (float) $weight[1][0] * self::GRAMS[strtolower($weight[2][0])] * $times;
        }

        $hasCount = preg_match(self::COUNT, $text, $count);
        if ($hasCount && preg_match('/\beggs?\b/i', $text)) {
            $unit = strtolower($count[2]);
            $eggs = Js::startsWith($unit, 'tra') ? self::EGGS_PER['tray'] : (Js::startsWith($unit, 'dozen') ? self::EGGS_PER['dozen'] : 1);
            return (float) $count[1] * $eggs * self::EGG_GRAMS;
        }

        if (preg_match(self::PORTION, $text, $portion)) {
            $unit = preg_replace('/s$/', '', strtolower($portion[2]));
            return (float) $portion[1] * self::PORTION_GRAMS[$unit];
        }

        if (preg_match(self::SERVINGS, $text, $servings) && preg_match(self::SERVING_DISH, $text)) {
            return (float) $servings[1] * self::SERVING_GRAMS;
        }

        $piece = Js::find(self::PIECE_GRAMS, function ($p) use ($text) { return preg_match($p[0], $text) === 1; });
        $pieces = $hasCount ? $count : (preg_match(self::BARE_COUNT, $text, $bare) ? $bare : null);
        if ($piece && $pieces) {
            return (float) $pieces[1] * $piece[1];
        }

        return null;
    }

    /** The items of a comma-separated contents list, with their weight when known. */
    public static function parse(?string $description): array
    {
        $items = [];
        // A forgotten comma after a quantity ("Seeds 2Kg Almonds 1Kg") still splits into two items.
        $text = preg_replace('/(\d\s*(?i:kgs?|gms?|grams?|g|ml|ltr|l))\s+(?=[A-Z])/', '$1, ', $description ?? '');
        foreach (explode(',', $text) as $part) {
            $part = Additives::trim($part);
            if ($part === '') continue;
            $items[] = ['name' => $part, 'grams' => self::itemGrams($part)];
        }
        return $items;
    }

    /** Total kit weight, or null unless every item can be weighed. */
    public static function kitGrams(?string $description): ?float
    {
        $items = self::parse($description);
        if (!$items || Js::some($items, function ($i) { return $i['grams'] === null; })) return null;
        $sum = 0;
        foreach ($items as $i) $sum += $i['grams'];
        return Js::round($sum);
    }

    /** Values no 100 g of food can have: more than 100 g of macros or 900 kcal. */
    public static function exceedsHundredGrams(array $values): bool
    {
        return $values['calories'] > 900 || Js::some(NutritionEngine::checkQuality($values), function ($i) {
            return $i['code'] === 'MACROS_EXCEED_WEIGHT';
        });
    }

    /**
     * For legacy "per 100 g" values that are really the totals of a kit: the
     * weight they refer to, read from the kit's contents. Null when the values
     * are a plausible per-100 g, or the kit cannot be weighed.
     */
    public static function kitTotalsBasis(array $values, ?string $description): ?float
    {
        if (!self::exceedsHundredGrams($values)) return null;
        $grams = self::kitGrams($description);
        if ($grams === null) return null;

        $factor = 100 / $grams;
        $per100 = [
            'calories' => $values['calories'] * $factor,
            'protein' => $values['protein'] * $factor,
            'carbs' => $values['carbs'] * $factor,
            'fat' => $values['fat'] * $factor,
        ];
        return self::exceedsHundredGrams($per100) ? null : $grams;
    }

    /** People a family kit is made for. */
    private const FAMILY_SIZE = 4;

    /**
     * How long a kit lasts and for how many, from its name: "Solo Weekly
     * Chicken Pack" -> 7 days for 1, "Family Monthly Grocery Pack" -> 30 days
     * for 4. Null for a product that names no duration.
     */
    public static function duration(string $name): ?array
    {
        if (preg_match('/\b(\d+)\s*months?\b/i', $name, $m)) $days = (int) $m[1] * 30;
        elseif (preg_match('/\b(\d+)\s*weeks?\b/i', $name, $m)) $days = (int) $m[1] * 7;
        elseif (preg_match('/\bmonth(ly)?\b/i', $name)) $days = 30;
        elseif (preg_match('/\bweek(ly)?\b/i', $name)) $days = 7;
        else $days = null;

        if (!$days) return null;
        return ['days' => $days, 'people' => preg_match('/\bfamily\b/i', $name) ? self::FAMILY_SIZE : 1];
    }

    private const KIT_NAME = '/\b(kits?|packs?|combo)\b/i';

    /** A kit or combo pack named so, with its contents listed in the description. */
    public static function isKit(string $name, ?string $description): bool
    {
        $items = self::parse($description);
        // One item makes a kit only for a weekly / monthly pack ("White Eggs 30 Nos").
        return preg_match(self::KIT_NAME, $name) === 1
            && (count($items) >= 2 || (count($items) === 1 && self::duration($name) !== null));
    }

    /** Null for products that are not kits (or kits whose values say nothing either way). */
    public static function kitBasis(string $name, ?string $description, array $profile): ?array
    {
        if (!self::isKit($name, $description)) return null;
        $items = self::parse($description);
        if (self::exceedsHundredGrams(NutritionEngine::per100g($profile))) {
            return count($items) >= 2 ? ['kind' => 'TOTALS'] : null;
        }
        // Contents that cannot be weighed: an admin who saved the kit on its own
        // weight ("Values are per" the kit) has weighed it.
        $grams = self::kitGrams($description) ?? ($profile['basisGrams'] != 100 ? $profile['basisGrams'] : null);
        return $grams ? ['kind' => 'WEIGHED', 'grams' => $grams] : null;
    }

    /**
     * How one kit relates to the profile, for any product. A combo built from
     * catalog products (source COMBO_CONTENTS) is on its own total weight.
     */
    public static function productKit(string $name, ?string $description, array $profile): ?array
    {
        if (($profile['source'] ?? null) === 'COMBO_CONTENTS') return ['kind' => 'WEIGHED', 'grams' => $profile['basisGrams']];
        return self::kitBasis($name, $description, $profile);
    }

    /** Amount of the profile that is one whole kit: its weight, or the basis that holds its totals. */
    public static function kitAmount(array $kit, array $profile)
    {
        return $kit['kind'] === 'WEIGHED' ? $kit['grams'] : $profile['basisGrams'];
    }

    /**
     * Weight of one pack. A counted pack of a kit ("1 Nos", or "4 Nos" for a
     * family of four at the same price) is one kit; a weighed pack of an
     * unweighed kit cannot be scaled. Other products as packGrams.
     */
    public static function packGrams(?array $kit, $quantity, string $measure, $servingGrams = null): ?float
    {
        if (!$kit) return NutritionEngine::packGrams($quantity, $measure, $servingGrams);
        $weighed = NutritionEngine::packGrams($quantity, $measure);
        if ($kit['kind'] === 'TOTALS') return null;
        return $weighed ?? (float) $kit['grams'];
    }
}
