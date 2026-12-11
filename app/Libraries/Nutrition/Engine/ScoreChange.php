<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Why did a product's score change between two history entries? Compares
 * the stored breakdowns component by component, so "71 -> 78 after
 * EP-NUT-1.1" comes with the reasons (e.g. "+15 food group").
 *
 * A snapshot is: scoreVersion, score, grade, breakdown (null for entries
 * saved before breakdowns were stored).
 */
class ScoreChange
{
    private static function round1($v): float
    {
        return Js::round($v * 10) / 10;
    }

    private static function signed($v): string
    {
        return $v > 0 ? '+' . Js::num($v) : Js::num($v);
    }

    private static function codes(array $before, array $after): array
    {
        return Js::unique(array_map(function ($i) { return $i['code']; }, array_merge($before, $after)));
    }

    private static function byCode(array $items, string $code): ?array
    {
        return Js::find($items, function ($i) use ($code) { return $i['code'] === $code; });
    }

    private static function compareItems(string $kind, array $before, array $after): array
    {
        $out = [];
        foreach (self::codes($before, $after) as $code) {
            $b = self::byCode($before, $code);
            $a = self::byCode($after, $code);
            $diff = ($a['points'] ?? 0) - ($b['points'] ?? 0);
            $effect = self::round1($kind === 'POSITIVE' ? $diff : -$diff);
            if (abs($effect) < 0.1) continue;
            $out[] = [
                'code' => $code,
                'kind' => $kind,
                'before' => $b['points'] ?? null,
                'after' => $a['points'] ?? null,
                'effect' => $effect,
                'reason' => ($a ?? $b)['reason'] ?? $code,
            ];
        }
        return $out;
    }

    private static function compareLimits(string $kind, array $before, array $after): array
    {
        $out = [];
        foreach (self::codes($before, $after) as $code) {
            $b = self::byCode($before, $code);
            $a = self::byCode($after, $code);
            if (($b['value'] ?? null) === ($a['value'] ?? null)
                || ($b !== null && $a !== null && $b['value'] == $a['value'])) continue;
            $out[] = [
                'code' => $code,
                'kind' => $kind,
                'before' => $b['value'] ?? null,
                'after' => $a['value'] ?? null,
                'effect' => 0,
                'reason' => ($a ?? $b)['reason'] ?? $code,
            ];
        }
        return $out;
    }

    private static function limits(array $caps): array
    {
        return array_map(function ($c) {
            return ['code' => $c['code'], 'value' => $c['maxScore'], 'reason' => $c['reason']];
        }, $caps);
    }

    private static function floor(?array $floor): array
    {
        return $floor ? [['code' => $floor['code'], 'value' => $floor['minScore'], 'reason' => $floor['reason']]] : [];
    }

    public static function explain(array $before, array $after): array
    {
        $delta = $after['score'] - $before['score'];
        $versionChanged = $before['scoreVersion'] !== $after['scoreVersion'];
        $gradeChanged = $before['grade'] !== $after['grade'];
        $head = 'Score ' . Js::num($before['score']) . ' → ' . Js::num($after['score']) . ' (' . self::signed($delta) . ')'
            . ($versionChanged ? " with algorithm {$after['scoreVersion']}" : '');

        $b = $before['breakdown'] ?? null;
        $a = $after['breakdown'] ?? null;
        if (!$b || !$a) {
            return ['delta' => $delta, 'versionChanged' => $versionChanged, 'gradeChanged' => $gradeChanged, 'explained' => false, 'items' => [], 'summary' => "$head."];
        }

        $items = [];
        if ($a['base'] != $b['base']) {
            $items[] = ['code' => 'BASE', 'kind' => 'BASE', 'before' => $b['base'], 'after' => $a['base'], 'effect' => self::round1($a['base'] - $b['base']), 'reason' => 'Starting points'];
        }
        $items = array_merge(
            $items,
            self::compareItems('POSITIVE', $b['positives'], $a['positives']),
            self::compareItems('PENALTY', $b['penalties'], $a['penalties']),
            self::compareLimits('CAP', self::limits($b['caps']), self::limits($a['caps'])),
            self::compareLimits('FLOOR', self::floor($b['floor'] ?? null), self::floor($a['floor'] ?? null))
        );
        // Stable sort by the size of the effect, biggest first.
        $order = array_keys($items);
        usort($order, function ($x, $y) use ($items) {
            return (abs($items[$y]['effect']) <=> abs($items[$x]['effect'])) ?: ($x <=> $y);
        });
        $items = array_map(function ($i) use ($items) { return $items[$i]; }, $order);

        $describe = function (array $i) {
            $name = str_replace('_', ' ', strtolower($i['code']));
            if ($i['kind'] === 'CAP' || $i['kind'] === 'FLOOR') {
                $what = $i['kind'] === 'CAP' ? 'cap' : 'floor';
                if ($i['before'] === null) return "new $name $what (" . Js::num($i['after']) . ')';
                if ($i['after'] === null) return "$name $what removed";
                return "$name $what " . Js::num($i['before']) . ' → ' . Js::num($i['after']);
            }
            return "$name " . self::signed($i['effect']);
        };
        $reasons = array_map($describe, array_slice($items, 0, 4));
        return [
            'delta' => $delta,
            'versionChanged' => $versionChanged,
            'gradeChanged' => $gradeChanged,
            'explained' => true,
            'items' => $items,
            'summary' => $reasons ? "$head: " . implode(', ', $reasons) . '.' : "$head.",
        ];
    }
}
