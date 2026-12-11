<?php

namespace App\Libraries\Nutrition;

use CodeIgniter\Database\BaseConnection;

/**
 * Database access for the nutrition tables (app/Database/nutrition_schema.sql)
 * and read-only access to the legacy shop tables (product_nutrition = the
 * products, category, sub_category, product_price, store_product...).
 *
 * Rows come back in the shape the NestJS service used (camelCase keys,
 * numbers as numbers, JSON decoded, timestamps as ISO 8601 UTC).
 */
class Db
{
    /** @var BaseConnection|null */
    private static $db;

    public static function conn(): BaseConnection
    {
        if (!self::$db) self::$db = \Config\Database::connect();
        return self::$db;
    }

    /** For tests: run against another connection. */
    public static function use(BaseConnection $db): void
    {
        self::$db = $db;
    }

    /** Current UTC time with milliseconds, as stored in DATETIME(3). */
    public static function now(): string
    {
        return (new \DateTime('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
    }

    /** Stored UTC datetime -> "2026-10-18T09:15:00.000Z" (null stays null). */
    public static function iso(?string $value): ?string
    {
        if ($value === null || $value === '' || strncmp($value, '0000', 4) === 0) return null;
        $date = \DateTime::createFromFormat('Y-m-d H:i:s.u', strlen($value) > 19 ? $value : "$value.000", new \DateTimeZone('UTC'));
        if (!$date) $date = new \DateTime($value, new \DateTimeZone('UTC'));
        return $date->format('Y-m-d\TH:i:s.v\Z');
    }

    /** ISO / any date text -> stored UTC datetime. */
    public static function toDb(?string $iso): ?string
    {
        if ($iso === null) return null;
        return (new \DateTime($iso))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    public static function json($value): ?string
    {
        if ($value === null) return null;
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function decode(?string $text)
    {
        if ($text === null || $text === '') return null;
        return json_decode($text, true);
    }

    public static function num($v): ?float
    {
        return $v === null ? null : (float) $v;
    }

    public static function int($v): ?int
    {
        return $v === null ? null : (int) $v;
    }

    /** Runs a query with bindings and returns the rows as arrays. */
    public static function rows(string $sql, array $binds = []): array
    {
        return self::conn()->query($sql, $binds)->getResultArray();
    }

    public static function row(string $sql, array $binds = []): ?array
    {
        $row = self::conn()->query($sql, $binds)->getRowArray();
        return $row ?: null;
    }

    public static function exec(string $sql, array $binds = []): int
    {
        self::conn()->query($sql, $binds);
        return self::conn()->affectedRows();
    }

    /** `IN (?, ?, ?)` placeholders for a list (never empty: an empty list matches nothing). */
    public static function in(array $values): string
    {
        return $values ? '(' . implode(',', array_fill(0, count($values), '?')) . ')' : '(NULL)';
    }

    public static function insert(string $table, array $row): int
    {
        self::conn()->table($table)->insert($row);
        return (int) self::conn()->insertID();
    }

    public static function transaction(callable $work)
    {
        $db = self::conn();
        $db->transBegin();
        try {
            $result = $work();
            $db->transCommit();
            return $result;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}
