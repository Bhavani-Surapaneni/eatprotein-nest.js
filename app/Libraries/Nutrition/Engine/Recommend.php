<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * "What should I eat next?" Suggests foods and portions that close the
 * gap between what the user has eaten and their daily targets.
 *
 * A candidate is: productId, name, imagePath, subCategoryId, per100g,
 * labels, servingGrams, meals.
 */
class Recommend
{
    public const MEALS = ['BREAKFAST', 'LUNCH', 'SNACKS', 'DINNER'];

    /** Share of the day's calories normally eaten at each meal. */
    public const MEAL_SHARE = ['BREAKFAST' => 0.25, 'LUNCH' => 0.35, 'SNACKS' => 0.1, 'DINNER' => 0.3];

    private const MIN_PORTION_G = 30;
    /** A suggestion is one item of a meal (a meal is typically 2-3 items). */
    private const ITEM_SHARE_OF_MEAL = 0.5;
    private const MAX_PER_SUBCATEGORY = 2;

    /** Realistic single-sitting portions by food type. */
    private static function maxPortion(array $per100g): int
    {
        if ($per100g['protein'] >= 60) return 40; // protein powders: 1-2 scoops
        if ($per100g['calories'] >= 450) return 40; // nuts, seeds, chocolate
        if ($per100g['calories'] >= 300) return 75; // dry pulses, grains, flours
        return 350; // cooked / fresh food
    }

    private const WEIGHTS = [
        'MUSCLE_GAIN' => ['protein' => 0.5, 'density' => 0.3, 'calories' => 0.2],
        'WEIGHT_LOSS' => ['protein' => 0.25, 'density' => 0.45, 'calories' => 0.3],
        'MAINTENANCE' => ['protein' => 0.35, 'density' => 0.35, 'calories' => 0.3],
    ];

    private static function roundTo($value, $step)
    {
        return Js::round($value / $step) * $step;
    }

    /** A sensible portion for one sitting, given the calories to spend. */
    public static function suggestPortion(array $food, $kcalBudget)
    {
        if (!empty($food['servingGrams'])) return $food['servingGrams'];

        $max = self::maxPortion($food['per100g']);
        $kcalPerGram = $food['per100g']['calories'] / 100;
        $grams = $kcalPerGram > 0 ? $kcalBudget / $kcalPerGram : $max;
        $grams = min(max($grams, self::MIN_PORTION_G), $max);

        return self::roundTo($grams, $grams < 100 ? 5 : 10);
    }

    /** Input: candidates, remaining, targets, goal, meal?, limit? (10). */
    public static function recommend(array $input): array
    {
        $candidates = $input['candidates'];
        $remaining = $input['remaining'];
        $targets = $input['targets'];
        $meal = $input['meal'] ?? null;
        $limit = $input['limit'] ?? 10;
        $w = self::WEIGHTS[$input['goal']];

        // Calories for this item: half the meal's usual share, never more than
        // what is left today (with a small floor so a snack is still possible).
        $mealShare = $meal ? self::MEAL_SHARE[$meal] : 0.25;
        $kcalBudget = max(100, min($targets['calories'] * $mealShare * self::ITEM_SHARE_OF_MEAL, max($remaining['calories'], 0)));
        $proteinNeeded = max($remaining['protein'], 0);

        $scored = [];
        foreach (array_values($candidates) as $food) {
            $grams = self::suggestPortion($food, $kcalBudget);
            $nutrition = NutritionEngine::scaleMacros(array_merge($food['per100g'], ['basisGrams' => 100]), $grams);
            $density = NutritionEngine::proteinDensity($food['per100g']);

            $proteinFit = $proteinNeeded > 0 ? min($nutrition['protein'] / $proteinNeeded, 1) : 0;
            $densityFit = min($density / 25, 1);
            $calorieFit = $nutrition['calories'] <= $kcalBudget ? 1 : $kcalBudget / $nutrition['calories'];
            $mealFit = $meal && in_array($meal, $food['meals'], true) ? 0.1 : 0;

            $score = $w['protein'] * $proteinFit + $w['density'] * $densityFit + $w['calories'] * $calorieFit + $mealFit;

            $scored[] = [
                'productId' => $food['productId'],
                'name' => $food['name'],
                'imagePath' => $food['imagePath'],
                'subCategoryId' => $food['subCategoryId'],
                'grams' => $grams,
                'nutrition' => $nutrition,
                'score' => Js::round($score * 100),
                'reasons' => self::explain($food, $nutrition, $density, $proteinNeeded, $kcalBudget, $meal),
            ];
        }

        $order = array_keys($scored);
        usort($order, function ($a, $b) use ($scored) {
            return ($scored[$b]['score'] <=> $scored[$a]['score'])
                ?: Js::localeCompare($scored[$a]['name'], $scored[$b]['name'])
                ?: ($a <=> $b);
        });

        // Variety: at most a couple of picks from the same sub-category,
        // so the list is not ten brands of the same eggs.
        $perGroup = [];
        $picked = [];
        foreach ($order as $i) {
            $suggestion = $scored[$i];
            $group = $suggestion['subCategoryId'];
            $key = $group === null ? 'null' : (string) $group;
            unset($suggestion['subCategoryId']);
            $used = $perGroup[$key] ?? 0;
            if ($group !== null && $used >= self::MAX_PER_SUBCATEGORY) continue;
            $perGroup[$key] = $used + 1;
            $picked[] = $suggestion;
            if (count($picked) === $limit) break;
        }

        return $picked;
    }

    private static function explain(array $food, array $portion, $density, $proteinNeeded, $kcalBudget, ?string $meal): array
    {
        $reasons = [];

        if ($proteinNeeded > 0 && $portion['protein'] > 0) {
            $pct = min(100, Js::round(($portion['protein'] * 100) / $proteinNeeded));
            $reasons[] = [
                'code' => 'COVERS_PROTEIN_GAP',
                'params' => ['protein' => $portion['protein'], 'percent' => $pct],
                'message' => Js::num($portion['protein']) . ' g protein — ' . Js::num($pct) . '% of what you still need today',
            ];
        }

        if ($density >= 10) {
            $reasons[] = [
                'code' => 'PROTEIN_DENSE',
                'params' => ['density' => $density],
                'message' => 'Protein-rich: ' . Js::num($density) . ' g protein per 100 kcal',
            ];
        }

        if ($portion['calories'] <= $kcalBudget) {
            $reasons[] = [
                'code' => 'FITS_CALORIES',
                'params' => ['calories' => $portion['calories'], 'budget' => Js::round($kcalBudget)],
                'message' => Js::num($portion['calories']) . ' kcal — fits this meal',
            ];
        }

        if ($meal && in_array($meal, $food['meals'], true)) {
            $reasons[] = [
                'code' => 'GOOD_FOR_MEAL',
                'params' => ['meal' => $meal],
                'message' => 'A popular ' . strtolower($meal) . ' choice',
            ];
        }

        foreach (['LOW_CARB', 'ZERO_CARB', 'HIGH_FIBER', 'LOW_FAT'] as $label) {
            if (in_array($label, $food['labels'], true)) {
                $reasons[] = [
                    'code' => $label,
                    'params' => new \stdClass(),
                    'message' => ucfirst(strtolower(preg_replace('/_/', ' ', $label, 1))),
                ];
            }
        }

        return $reasons;
    }
}
