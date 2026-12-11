<?php

namespace App\Libraries\Nutrition;

/**
 * Family photos (often children's) are not public files: the API hands out a
 * link that expires, served by GET nutrition/photo/:memberId. The signature
 * covers the member, the stored file and the expiry, so a link stops working
 * when it expires, when the photo is replaced or removed, or when the member
 * is deleted.
 */
class PhotoUrls
{
    private const PURPOSE = 'family-photo';
    /** Expiry rounded up to this many seconds, so a link stays the same for a while and the app can cache it. */
    private const ROUND_SECONDS = 600;

    private static function signature(int $memberId, string $path, int $expires): string
    {
        return hash_hmac('sha256', "$memberId|$path|$expires", Auth::signingKey(self::PURPOSE));
    }

    /** The link for a member's stored photo, relative to the site root; null without a photo. */
    public static function forMember(int $memberId, ?string $path, ?int $now = null): ?string
    {
        if ($path === null || $path === '') return null;
        $now = $now ?? time();
        $ttl = max(60, (int) config('Nutrition')->photoUrlSeconds);
        $expires = (intdiv($now + $ttl, self::ROUND_SECONDS) + 1) * self::ROUND_SECONDS;
        return "nutrition/photo/$memberId?" . http_build_query(['exp' => $expires, 'sig' => self::signature($memberId, $path, $expires)]);
    }

    /** True when the link was made by forMember() for this member and file and has not expired. */
    public static function isValid(int $memberId, string $path, $expires, $signature, ?int $now = null): bool
    {
        if (!is_string($signature) || !is_scalar($expires) || !ctype_digit((string) $expires)) return false;
        $expires = (int) $expires;
        if ($expires < ($now ?? time())) return false;
        return hash_equals(self::signature($memberId, $path, $expires), $signature);
    }
}
