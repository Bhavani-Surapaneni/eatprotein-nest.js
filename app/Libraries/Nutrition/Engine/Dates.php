<?php

namespace App\Libraries\Nutrition\Engine;

/** EatProtein users are in India; "today" is the IST calendar day. */
class Dates
{
    private const IST_OFFSET_SECONDS = 19800;

    /** Today's date in IST as YYYY-MM-DD. */
    public static function todayIst(?int $now = null): string
    {
        return gmdate('Y-m-d', ($now ?? time()) + self::IST_OFFSET_SECONDS);
    }

    /** The meal people in India are most likely eating at this IST time. */
    public static function mealAt(?int $now = null): string
    {
        $hour = (int) gmdate('G', ($now ?? time()) + self::IST_OFFSET_SECONDS);
        if ($hour >= 4 && $hour < 11) return 'BREAKFAST';
        if ($hour >= 11 && $hour < 16) return 'LUNCH';
        if ($hour >= 16 && $hour < 19) return 'SNACKS';
        return 'DINNER';
    }

    public static function addDays(string $day, int $days): string
    {
        return gmdate('Y-m-d', strtotime("$day 00:00:00 UTC") + $days * 86400);
    }

    public static function isDay(?string $day): bool
    {
        if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day)) return false;
        [$y, $m, $d] = array_map('intval', explode('-', $day));
        return checkdate($m, $d, $y);
    }

    /**
     * A stand-in birth date for someone who gave only their age: half a year
     * past their last birthday, so ageOn() returns that age for the next ~6 months.
     */
    public static function birthDateForAge(int $age, ?int $now = null): string
    {
        $today = new \DateTimeImmutable(self::todayIst($now), new \DateTimeZone('UTC'));
        return $today->modify("-$age years")->modify('-182 days')->format('Y-m-d');
    }

    /** Whole years between a birth date (YYYY-MM-DD) and `on` (defaults to today, UTC). */
    public static function ageOn(string $dateOfBirth, ?int $on = null): int
    {
        $on = $on ?? time();
        [$by, $bm, $bd] = array_map('intval', explode('-', substr($dateOfBirth, 0, 10)));
        $oy = (int) gmdate('Y', $on);
        $om = (int) gmdate('n', $on);
        $od = (int) gmdate('j', $on);
        $age = $oy - $by;
        $beforeBirthday = $om < $bm || ($om === $bm && $od < $bd);
        return $beforeBirthday ? $age - 1 : $age;
    }
}
