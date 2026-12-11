<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\HealthScore;

/**
 * Catalog-wide view of the nutrition data and scores for the admin
 * dashboard, and re-scoring when the algorithm version changes.
 */
class Intelligence
{
    private const SYSTEM_USER = 'rescore';

    public static function summary(): array
    {
        $items = Worklist::items();
        $latest = ScoreHistory::latest();
        $active = [];
        foreach ($items as $i) $active[$i['productId']] = true;
        $profiles = array_values(array_filter(Profiles::all(), function ($p) use ($active) { return isset($active[$p['productId']]); }));

        $status = array_fill_keys(['NO_DATA', 'SUSPECT', 'CONFLICT', 'UNRATED', 'REVIEW', 'RATED'], 0);
        foreach ($items as $i) $status[$i['status']]++;

        $confidence = array_fill_keys(['HIGH', 'MEDIUM', 'LOW'], 0);
        $grades = array_fill_keys(array_merge(array_column(HealthScore::GRADES, 'grade'), ['UNRATED']), 0);
        $completeness = ['complete' => 0, 'partial' => 0, 'sparse' => 0];
        $categories = ['declared' => 0, 'inferred' => 0, 'unknown' => 0, 'byCategory' => []];
        $sources = [];
        $multiSource = 0;
        $completenessSum = 0;

        foreach ($profiles as $p) {
            $r = Catalog::health($p);
            $confidence[$r['confidence']['level']]++;
            $grades[$r['grade']]++;
            $completenessSum += $r['dataCompleteness'];
            if ($r['dataCompleteness'] >= 80) $completeness['complete']++;
            elseif ($r['dataCompleteness'] >= 50) $completeness['partial']++;
            else $completeness['sparse']++;

            if (!$r['foodCategory']) $categories['unknown']++;
            else {
                $categories[$r['foodCategory']['inferred'] ? 'inferred' : 'declared']++;
                $code = $r['foodCategory']['code'];
                $categories['byCategory'][$code] = ($categories['byCategory'][$code] ?? 0) + 1;
            }
            $sources[$p['source']] = ($sources[$p['source']] ?? 0) + 1;
            if (count(SourceLinks::sourcesOf($p)) > 1) $multiSource++;
        }

        $outdated = count(array_filter($profiles, function ($p) use ($latest) {
            return ($latest[$p['productId']]['scoreVersion'] ?? null) !== HealthScore::SCORE_VERSION;
        }));
        $count = count($profiles);
        $verified = function (callable $test) use ($profiles) { return count(array_filter($profiles, $test)); };
        return [
            'scoreVersion' => HealthScore::SCORE_VERSION,
            'products' => [
                'total' => count($items),
                'withNutrition' => $count,
                'rated' => $count - $grades['UNRATED'],
                'unrated' => $grades['UNRATED'],
            ],
            'status' => $status,
            'confidence' => $confidence,
            'grades' => $grades,
            'completeness' => $completeness + ['average' => $count ? (int) \App\Libraries\Nutrition\Engine\Js::round($completenessSum / $count) : 0],
            'categories' => $categories,
            'sources' => $sources,
            'multiSource' => $multiSource,
            'verification' => [
                'verified' => $verified(function ($p) { return $p['isVerified']; }),
                'expertApproved' => $verified(function ($p) { return $p['reviewStatus'] === 'APPROVED'; }),
                'expertRejected' => $verified(function ($p) { return $p['reviewStatus'] === 'REJECTED'; }),
                'autoFilledToCheck' => $verified(function ($p) { return $p['needsReview']; }),
            ],
            'history' => ['current' => $count - $outdated, 'outdated' => $outdated],
        ];
    }

    /**
     * Records every product's score under the current algorithm version when
     * its latest history entry is older (values unchanged), so a version
     * change is visible and explainable per product.
     */
    public static function rescore(?string $userId): array
    {
        $userId = $userId ?? self::SYSTEM_USER;
        $latest = ScoreHistory::latest();
        $todo = array_filter(Profiles::all(), function ($p) use ($latest) {
            return ($latest[$p['productId']]['scoreVersion'] ?? null) !== HealthScore::SCORE_VERSION;
        });

        $changes = [];
        $rows = [];
        foreach ($todo as $p) {
            $row = ScoreHistory::entry($p, 'RESCORE', $userId)['row'];
            $prev = $latest[$p['productId']] ?? null;
            $changes[] = [
                'productId' => $p['productId'],
                'before' => $prev ? ['score' => $prev['score'], 'grade' => $prev['grade']] : null,
                'after' => ['score' => $row['score'], 'grade' => $row['grade']],
            ];
            $rows[] = $row;
        }
        foreach (array_chunk($rows, 500) as $chunk) Db::conn()->table('nutrition_score_history')->insertBatch($chunk);

        $moved = array_filter($changes, function ($c) { return $c['before'] && $c['before']['score'] !== $c['after']['score']; });
        $regraded = array_values(array_filter($changes, function ($c) { return $c['before'] && $c['before']['grade'] !== $c['after']['grade']; }));
        $names = Shop::products(array_map(function ($c) { return $c['productId']; }, $regraded));
        // Biggest grade moves first, for a quick sanity check by the team.
        usort($regraded, function ($a, $b) {
            return abs($b['after']['score'] - ($b['before']['score'] ?? 0)) - abs($a['after']['score'] - ($a['before']['score'] ?? 0));
        });

        return [
            'scoreVersion' => HealthScore::SCORE_VERSION,
            'rescored' => count($rows),
            'scoreChanged' => count($moved),
            'gradeChanged' => count($regraded),
            'firstScored' => count(array_filter($changes, function ($c) { return !$c['before']; })),
            'regraded' => array_map(function ($c) use ($names) {
                return $c + ['name' => $names[$c['productId']]['name'] ?? null];
            }, array_slice($regraded, 0, 50)),
        ];
    }

    /**
     * Scores every product under the live and the next version without
     * saving anything, for the nutrition team to review each grade that
     * would move before the next version goes live.
     */
    public static function compareVersions(): array
    {
        $names = [];
        foreach (Worklist::items() as $i) $names[$i['productId']] = $i['name'];
        $rank = function ($grade) {
            foreach (HealthScore::GRADES as $i => $g) if ($g['grade'] === $grade) return $i;
            return -1;
        };
        $micro = function ($r) {
            foreach ($r['breakdown']['positives'] as $i) if ($i['code'] === 'MICRONUTRIENTS') return $i['points'];
            return 0;
        };

        $rows = [];
        foreach (Profiles::all() as $p) {
            if (!isset($names[$p['productId']])) continue;
            $live = Catalog::health($p, HealthScore::SCORE_VERSION);
            $next = Catalog::health($p, HealthScore::NEXT_SCORE_VERSION);
            $rows[] = [
                'productId' => $p['productId'],
                'name' => $names[$p['productId']],
                'live' => ['score' => $live['breakdown']['score'], 'grade' => $live['grade'], 'micronutrientPoints' => $micro($live)],
                'next' => ['score' => $next['breakdown']['score'], 'grade' => $next['grade'], 'micronutrientPoints' => $micro($next)],
                'micronutrientDensity' => $next['micronutrientDensity'],
            ];
        }

        $regraded = array_values(array_filter($rows, function ($r) { return $r['live']['grade'] !== $r['next']['grade']; }));
        // Biggest moves first, for the nutrition team to check one by one.
        usort($regraded, function ($a, $b) {
            return abs($b['next']['score'] - $b['live']['score']) - abs($a['next']['score'] - $a['live']['score']);
        });
        return [
            'live' => HealthScore::SCORE_VERSION,
            'next' => HealthScore::NEXT_SCORE_VERSION,
            'products' => count($rows),
            'scoreChanged' => count(array_filter($rows, function ($r) { return $r['live']['score'] !== $r['next']['score']; })),
            // A lower index in GRADES is a better grade.
            'gradeUp' => count(array_filter($regraded, function ($r) use ($rank) { return $rank($r['next']['grade']) < $rank($r['live']['grade']); })),
            'gradeDown' => count(array_filter($regraded, function ($r) use ($rank) { return $rank($r['next']['grade']) > $rank($r['live']['grade']); })),
            'micronutrientsIncomplete' => count(array_filter($rows, function ($r) { return !$r['micronutrientDensity']['complete']; })),
            'regraded' => $regraded,
        ];
    }
}
