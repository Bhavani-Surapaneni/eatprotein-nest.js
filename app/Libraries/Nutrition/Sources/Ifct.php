<?php

namespace App\Libraries\Nutrition\Sources;

/**
 * Indian Food Composition Tables 2017 (ICMR-National Institute of Nutrition,
 * Hyderabad): 542 Indian foods analysed in six regions, per 100 g edible
 * portion. Read from app/Data/ifct2017.json (built from the ifct2017 data
 * package); no network call. Searched before USDA because it measures the
 * Indian food itself.
 */
class Ifct
{
    public const SOURCE = 'ICMR_NIN';
    public const DATA_TYPE = 'IFCT 2017';
    private const MAX_HITS = 10;

    private const CATEGORY = [
        'Cereals and Millets' => 'WHOLE_GRAIN',
        'Grain Legumes' => 'LEGUME',
        'Green Leafy Vegetables' => 'VEGETABLE',
        'Other Vegetables' => 'VEGETABLE',
        'Roots and Tubers' => 'VEGETABLE',
        'Mushrooms' => 'VEGETABLE',
        'Fruits' => 'FRUIT',
        'Nuts and Oil Seeds' => 'NUT_SEED',
        'Milk and Milk Products' => 'DAIRY',
        'Egg and Egg Products' => 'EGG',
        'Poultry' => 'MEAT',
        'Animal Meat' => 'MEAT',
        'Marine Fish' => 'FISH',
        'Marine Shellfish' => 'FISH',
        'Marine Mollusks' => 'FISH',
        'Fresh Water Fish and Shellfish' => 'FISH',
        'Edible Oils and Fats' => 'OIL_FAT',
    ];
    private const PROTEIN_SOURCE = [
        'Cereals and Millets' => 'CEREAL',
        'Grain Legumes' => 'LEGUME',
        'Nuts and Oil Seeds' => 'NUT_SEED',
        'Milk and Milk Products' => 'DAIRY',
        'Egg and Egg Products' => 'EGG',
        'Poultry' => 'MEAT_FISH',
        'Animal Meat' => 'MEAT_FISH',
        'Marine Fish' => 'MEAT_FISH',
        'Marine Shellfish' => 'MEAT_FISH',
        'Marine Mollusks' => 'MEAT_FISH',
        'Fresh Water Fish and Shellfish' => 'MEAT_FISH',
    ];
    private const REFINED = '/\b(refined|polished|maida|flour, refined|semolina|rava|suji|vermicelli|flakes|puffed)\b/i';

    /** @var array|null */
    private static $foods = null;

    public static function foods(): array
    {
        if (self::$foods === null) {
            $data = json_decode((string) file_get_contents(APPPATH . 'Data/ifct2017.json'), true);
            self::$foods = is_array($data['foods'] ?? null) ? $data['foods'] : [];
        }
        return self::$foods;
    }

    /**
     * Foods whose English or Indian-language name is like the query, best
     * first. Each row gets `matchName`: the name that matched best, so
     * "chana dal" is scored against "Chana ki dal", not "Bengal gram, dal".
     */
    public static function search(string $query): array
    {
        $query = trim($query);
        if ($query === '') return [];
        $hits = [];
        foreach (self::foods() as $food) {
            $best = 0;
            $bestName = $food['name'];
            foreach (array_merge([$food['name']], $food['local'] ?? []) as $name) {
                $s = Matching::score($query, $name);
                if ($s > $best) {
                    $best = $s;
                    $bestName = $name;
                }
            }
            // On equal scores a food matched by its English name comes first:
            // "Spinach" beats Agathi leaves, which some regions also call spinach.
            $english = $bestName === $food['name'] ? 1 : 0;
            if ($best >= Matching::MIN_SUGGEST_CONFIDENCE) $hits[] = ['score' => $best, 'english' => $english, 'food' => $food + ['matchName' => $bestName]];
        }
        usort($hits, function ($a, $b) { return [$b['score'], $b['english']] <=> [$a['score'], $a['english']]; });
        return array_map(function ($h) { return $h['food']; }, array_slice($hits, 0, self::MAX_HITS));
    }

    public static function find(string $code): ?array
    {
        foreach (self::foods() as $food) if ($food['code'] === $code) return $food;
        return null;
    }

    /** name, externalId, dataType, url, values, missing (same shape as Usda::map) */
    public static function map(array $food): array
    {
        $group = (string) ($food['group'] ?? '');
        $name = (string) $food['name'];
        $category = self::CATEGORY[$group] ?? null;
        if ($category === 'WHOLE_GRAIN' && preg_match(self::REFINED, $name)) $category = 'REFINED_GRAIN';
        if ($group === 'Sugars') $category = 'SWEET';

        $values = LabelValues::withCalories([
            'basisGrams' => 100,
            'calories' => $food['calories'],
            'protein' => $food['protein'],
            'carbs' => $food['carbs'],
            'fat' => $food['fat'],
            'fiber' => $food['fiber'],
            'sugar' => $food['sugar'],
            'servingGrams' => null,
            'label' => [
                'saturatedFat' => $food['saturatedFat'],
                'transFat' => $food['transFat'],
                // Natural foods: the tables measure no added sugar.
                'addedSugar' => $group === 'Sugars' ? null : 0,
                'sodium' => $food['sodium'],
                'cholesterol' => $food['cholesterol'],
                'micronutrients' => [],
                'ingredients' => null,
                'allergens' => [],
                'additives' => [],
                // Foods analysed as sold raw (no processing) in the tables.
                'novaGroup' => in_array($group, ['Edible Oils and Fats', 'Sugars', 'Miscellaneous Foods', 'Condiments and Spices'], true) ? null : 1,
                'nutriScoreDeclared' => null,
                'isBeverage' => false,
                'proteinSource' => self::PROTEIN_SOURCE[$group] ?? null,
                'foodCategory' => $category,
            ],
            'brandName' => null,
            'barcode' => null,
        ]);

        return [
            'name' => $name,
            'externalId' => (string) $food['code'],
            'dataType' => self::DATA_TYPE,
            'url' => null,
            'values' => $values,
            'missing' => LabelValues::missingFacts($values),
        ];
    }

    /** Admin-facing label of a record, with the Indian names that help confirm it. */
    public static function displayName(array $food): string
    {
        $local = array_slice($food['local'] ?? [], 0, 3);
        return $food['name'] . ($local ? ' (' . implode(', ', $local) . ')' : '');
    }
}
