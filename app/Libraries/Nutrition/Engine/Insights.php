<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Plain-language feedback on a day of eating. Each insight has a stable
 * code + params so the app can translate it (e.g. Telugu), plus a default
 * English message. Levels: SUCCESS, WARNING, TIP.
 */
class Insights
{
    private static function pct($a, $b): float
    {
        return $b > 0 ? Js::round(($a * 100) / $b) : 0;
    }

    public static function day(array $eaten, array $targets): array
    {
        $insights = [];

        if ($eaten['calories'] == 0) {
            return [[
                'level' => 'TIP',
                'code' => 'NOTHING_LOGGED',
                'params' => ['protein' => $targets['protein']],
                'message' => 'Nothing logged yet. Your protein goal today is ' . Js::num($targets['protein']) . ' g.',
            ]];
        }

        $proteinLeft = Js::round(($targets['protein'] - $eaten['protein']) * 10) / 10;
        if ($proteinLeft <= 0) {
            $insights[] = [
                'level' => 'SUCCESS',
                'code' => 'PROTEIN_GOAL_MET',
                'params' => ['protein' => $eaten['protein'], 'target' => $targets['protein']],
                'message' => 'Protein goal reached: ' . Js::num($eaten['protein']) . ' g of ' . Js::num($targets['protein']) . ' g.',
            ];
        } else {
            $done = self::pct($eaten['protein'], $targets['protein']);
            $insights[] = [
                'level' => 'TIP',
                'code' => 'PROTEIN_REMAINING',
                'params' => ['remaining' => $proteinLeft, 'percent' => $done],
                'message' => Js::num($proteinLeft) . ' g protein to go (' . Js::num($done) . '% done).',
            ];
        }

        $caloriePct = self::pct($eaten['calories'], $targets['calories']);
        if ($caloriePct > 110) {
            $over = Js::round($eaten['calories'] - $targets['calories']);
            $insights[] = [
                'level' => 'WARNING',
                'code' => 'CALORIES_OVER',
                'params' => ['over' => $over, 'percent' => $caloriePct],
                'message' => 'You are ' . Js::num($over) . " kcal over today's target.",
            ];
        } elseif ($caloriePct >= 90) {
            $insights[] = [
                'level' => 'SUCCESS',
                'code' => 'CALORIES_ON_TARGET',
                'params' => ['percent' => $caloriePct],
                'message' => 'Calories on target (' . Js::num($caloriePct) . '%).',
            ];
        }

        // Composition checks only mean something after a meal or two.
        if ($caloriePct >= 30) {
            $split = NutritionEngine::energySplit($eaten);

            if ($split['proteinPct'] < 15 && $proteinLeft > 0) {
                $insights[] = [
                    'level' => 'TIP',
                    'code' => 'LOW_PROTEIN_SHARE',
                    'params' => ['proteinPct' => $split['proteinPct']],
                    'message' => 'Only ' . Js::num($split['proteinPct']) . '% of your calories came from protein. Add a protein-rich food to your next meal.',
                ];
            }

            if ($split['fatPct'] > 40) {
                $insights[] = [
                    'level' => 'WARNING',
                    'code' => 'HIGH_FAT_SHARE',
                    'params' => ['fatPct' => $split['fatPct']],
                    'message' => Js::num($split['fatPct']) . '% of your calories came from fat today — consider leaner options.',
                ];
            }
        }

        $fiber = $eaten['fiber'] ?? 0;
        $fiberTarget = $targets['fiber'] ?? null;
        if ($fiberTarget && $fiber > 0 && self::pct($fiber, $fiberTarget) < 50 && $caloriePct >= 70) {
            $insights[] = [
                'level' => 'TIP',
                'code' => 'LOW_FIBER',
                'params' => ['fiber' => $fiber, 'target' => $fiberTarget],
                'message' => 'Fiber is low (' . Js::num($eaten['fiber'] ?? null) . ' g of ' . Js::num($fiberTarget) . ' g). Add vegetables, fruit or millets.',
            ];
        }

        return $insights;
    }
}
