<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * JavaScript number and string behaviour the nutrition engine relies on.
 * The engine was first written in TypeScript (NestJS); these keep the PHP
 * port's scores and wording identical to it.
 */
class Js
{
    /** Math.round: halves round up (towards +infinity), unlike PHP's round(). */
    public static function round($value): float
    {
        $floor = floor($value);
        return ($value - $floor >= 0.5) ? $floor + 1 : $floor;
    }

    /** Math.round(value * 10^dp) / 10^dp */
    public static function roundTo($value, int $dp): float
    {
        $f = 10 ** $dp;
        return self::round($value * $f) / $f;
    }

    /** `${n}` in a template string: 7 not 7.0, 0.1 not 0.10000000000000001. */
    public static function num($value): string
    {
        if ($value === null) return 'null';
        if (is_bool($value)) return $value ? 'true' : 'false';
        if (is_int($value)) return (string) $value;
        if (is_string($value)) return $value;
        if (is_nan($value)) return 'NaN';
        if (is_infinite($value)) return $value > 0 ? 'Infinity' : '-Infinity';
        if ($value == floor($value) && abs($value) < 1e21) {
            return sprintf('%.0f', $value) === '-0' ? '0' : sprintf('%.0f', $value);
        }
        $old = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        $text = json_encode($value);
        ini_set('serialize_precision', $old);
        // JSON gives 1.0e-7; JavaScript writes 1e-7.
        return preg_replace('/\.0e/', 'e', $text);
    }

    /** "a, b and c" */
    public static function listJoin(array $items): string
    {
        $count = count($items);
        if ($count <= 1) return $items[0] ?? '';
        return implode(', ', array_slice($items, 0, -1)) . ' and ' . $items[$count - 1];
    }

    public static function lowerFirst(string $s): string
    {
        return $s === '' ? '' : mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    public static function upperFirst(string $s): string
    {
        return $s === '' ? '' : mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    public static function startsWith(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }

    /** Array.prototype.sort() with no comparator: by UTF-16 code units, close enough to byte order for our codes. */
    public static function sortStrings(array $items): array
    {
        $items = array_values($items);
        sort($items, SORT_STRING);
        return $items;
    }

    /** String.prototype.localeCompare, for sorting product names. */
    public static function localeCompare(string $a, string $b): int
    {
        static $collator = null;
        if ($collator === null) {
            $collator = class_exists('\Collator') ? new \Collator('en') : false;
        }
        if ($collator) return $collator->compare($a, $b);
        return strcasecmp($a, $b) ?: strcmp($a, $b);
    }

    /** Unique values in first-seen order (new Set([...])). */
    public static function unique(array $items): array
    {
        $seen = [];
        $out = [];
        foreach ($items as $item) {
            $key = is_scalar($item) || $item === null ? var_export($item, true) : serialize($item);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $out[] = $item;
        }
        return $out;
    }

    /** Array.prototype.find, returning null when nothing matches. */
    public static function find(array $items, callable $test)
    {
        foreach ($items as $item) {
            if ($test($item)) return $item;
        }
        return null;
    }

    public static function some(array $items, callable $test): bool
    {
        foreach ($items as $item) {
            if ($test($item)) return true;
        }
        return false;
    }

    public static function every(array $items, callable $test): bool
    {
        foreach ($items as $item) {
            if (!$test($item)) return false;
        }
        return true;
    }

    /** array_filter that re-indexes, like Array.prototype.filter. */
    public static function filter(array $items, callable $test): array
    {
        return array_values(array_filter($items, $test));
    }

    public static function map(array $items, callable $fn): array
    {
        return array_values(array_map($fn, $items));
    }

    /** A number for a JSON field, or null: typeof value === 'number'. */
    public static function isNumber($value): bool
    {
        return (is_int($value) || is_float($value)) && !is_nan((float) $value);
    }

    public static function encodeURIComponent(string $text): string
    {
        return strtr(rawurlencode($text), ['%21' => '!', '%27' => "'", '%28' => '(', '%29' => ')', '%2A' => '*']);
    }

    /** ISO 8601 timestamp with milliseconds, as Date.toISOString(). */
    public static function iso($value): ?string
    {
        if ($value === null || $value === '') return null;
        $time = is_numeric($value) ? (int) $value : strtotime($value . ' UTC');
        return $time === false ? null : gmdate('Y-m-d\TH:i:s.000\Z', $time);
    }
}
