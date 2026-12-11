<?php

namespace App\Libraries\Subscriptions;

/**
 * Date rules of the subscription module, without I/O. Every date is an IST
 * calendar day (YYYY-MM-DD); "now" is a Unix timestamp so tests can fix it.
 *
 * A delivery can be changed, skipped or created until the cutoff (22:00 IST by
 * default) on the day before it. After that it becomes a normal order.
 */
class Schedule
{
    private const IST = 'Asia/Kolkata';
    public const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    /** The weekday values the API sends and receives everywhere; the index is the stored day_of_week (0 = Sunday). */
    public const WEEKDAYS = ['SUNDAY', 'MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];

    private static function tz(): \DateTimeZone
    {
        return new \DateTimeZone(self::IST);
    }

    public static function today(?int $now = null): string
    {
        return (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone(self::tz())->format('Y-m-d');
    }

    public static function addDays(string $day, int $days): string
    {
        return (new \DateTimeImmutable($day, self::tz()))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    /** 0 = Sunday ... 6 = Saturday. */
    public static function dayOfWeek(string $day): int
    {
        return (int) (new \DateTimeImmutable($day, self::tz()))->format('w');
    }

    public static function isDay($day): bool
    {
        if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day)) return false;
        [$y, $m, $d] = array_map('intval', explode('-', $day));
        return checkdate($m, $d, $y);
    }

    /** The moment changes to $day close: $cutoff (HH:MM) IST on the day before. */
    public static function cutoffAt(string $day, string $cutoff): int
    {
        return (new \DateTimeImmutable(self::addDays($day, -1) . ' ' . $cutoff . ':00', self::tz()))->getTimestamp();
    }

    /** "2026-11-09T22:00:00+05:30": when the customer can last change $day. */
    public static function deadline(string $day, string $cutoff): string
    {
        return (new \DateTimeImmutable('@' . self::cutoffAt($day, $cutoff)))->setTimezone(self::tz())->format('Y-m-d\TH:i:sP');
    }

    public static function isChangeable(string $day, string $cutoff, ?int $now = null): bool
    {
        return ($now ?? time()) < self::cutoffAt($day, $cutoff);
    }

    /** The first day that can still be changed: tomorrow before the cutoff, else the day after. */
    public static function firstChangeable(string $cutoff, ?int $now = null): string
    {
        $tomorrow = self::addDays(self::today($now), 1);
        return self::isChangeable($tomorrow, $cutoff, $now) ? $tomorrow : self::addDays($tomorrow, 1);
    }

    /** Whether $day falls in a pause window (no end = paused until resumed). */
    public static function inPause(string $day, ?string $pauseStart, ?string $pauseEnd): bool
    {
        if ($pauseStart === null) return false;
        return $day >= $pauseStart && ($pauseEnd === null || $day <= $pauseEnd);
    }

    /**
     * Delivery dates from $from to $to (inclusive) on $weekdays, leaving out
     * $excluded dates (holidays) and the pause window. With $alternateFrom
     * (an alternate-days plan) only every second day counted from that date
     * is a delivery day.
     * @param int[] $weekdays
     * @param string[] $excluded
     * @return string[]
     */
    public static function dates(string $from, string $to, array $weekdays, array $excluded = [], ?string $pauseStart = null, ?string $pauseEnd = null, ?string $alternateFrom = null): array
    {
        $out = [];
        $skip = array_flip($excluded);
        for ($d = $from; $d <= $to; $d = self::addDays($d, 1)) {
            if (!self::isPlanDay($d, $weekdays, $alternateFrom) || isset($skip[$d]) || self::inPause($d, $pauseStart, $pauseEnd)) continue;
            $out[] = $d;
        }
        return $out;
    }

    /** Whether $day is a delivery day of the plan (before holidays and pauses). */
    public static function isPlanDay(string $day, array $weekdays, ?string $alternateFrom = null): bool
    {
        if ($alternateFrom !== null) return $day >= $alternateFrom && self::daysBetween($alternateFrom, $day) % 2 === 0;
        return in_array(self::dayOfWeek($day), $weekdays, true);
    }

    /** Whole days from $a to $b (negative when $b is earlier). */
    public static function daysBetween(string $a, string $b): int
    {
        return (int) round(((new \DateTimeImmutable($b . ' 00:00:00', self::tz()))->getTimestamp() - (new \DateTimeImmutable($a . ' 00:00:00', self::tz()))->getTimestamp()) / 86400);
    }

    /** "MONDAY" for 1 (the stored day_of_week). */
    public static function weekdayCode(int $dow): string
    {
        return self::WEEKDAYS[$dow];
    }

    /** "MONDAY" (any case) -> 1; null for anything else. */
    public static function weekdayNumber($code): ?int
    {
        if (!is_string($code)) return null;
        $i = array_search(strtoupper(trim($code)), self::WEEKDAYS, true);
        return $i === false ? null : $i;
    }

    /** "MONDAY" for a YYYY-MM-DD day. */
    public static function weekday(string $day): string
    {
        return self::WEEKDAYS[self::dayOfWeek($day)];
    }

    /** The seven weekdays for pickers: [{ value: "SUNDAY", label: "Sunday", dayOfWeek: 0 }, ...]. */
    public static function weekdayOptions(): array
    {
        $out = [];
        foreach (self::WEEKDAYS as $i => $code) $out[] = ['value' => $code, 'label' => self::DAY_NAMES[$i], 'dayOfWeek' => $i];
        return $out;
    }

    /** [first day, last day] of a YYYY-MM month. */
    public static function month(string $month): array
    {
        $first = $month . '-01';
        return [$first, (new \DateTimeImmutable($first, self::tz()))->format('Y-m-t')];
    }

    public static function dayName(string $day): string
    {
        return self::DAY_NAMES[self::dayOfWeek($day)];
    }

    /** "2026-11-12" → "Thu, 12 Nov", for notifications. */
    public static function dayLabel(string $day): string
    {
        return (new \DateTimeImmutable($day, self::tz()))->format('D, j M');
    }
}
