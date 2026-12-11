<?php

namespace App\Libraries\Nutrition;

/**
 * App accounts in the legacy `user` table, found by mobile number. The app
 * has one login (mobile number + OTP), so the first login with a new number
 * creates the account.
 */
class Accounts
{
    /** The legacy role for app customers. */
    private const CUSTOMER_ROLE = 'USER';

    /** The user with this 10-digit mobile number (legacy rows may hold +91, spaces or dashes), or null. */
    public static function byPhone(string $digits): ?array
    {
        return Db::row(
            "SELECT u.id, u.name, u.email, u.phone, u.password, u.status, r.name AS role
             FROM user u LEFT JOIN role r ON r.id = u.role_id
             WHERE RIGHT(REPLACE(REPLACE(REPLACE(u.phone, ' ', ''), '-', ''), '+', ''), 10) = ?
             ORDER BY u.id LIMIT 1",
            [$digits]
        );
    }

    /**
     * The account for this number, created when there is none: the row plus
     * `created` (true when this call made it).
     *
     * Two first logins at the same moment (double tap, retry on a slow network)
     * must not make two accounts, so creation runs under a MySQL named lock on
     * the number and looks again before inserting.
     */
    public static function findOrCreateForPhone(string $digits, ?string $osType = null): array
    {
        $row = self::byPhone($digits);
        if ($row) return $row + ['created' => false];

        $lock = 'eatprotein-signup:' . $digits;
        $got = Db::row('SELECT GET_LOCK(?, 5) AS ok', [$lock]);
        if ((int) ($got['ok'] ?? 0) !== 1) throw new \RuntimeException('Could not lock the sign-up for this number');
        try {
            // Another request may have created it while we waited.
            $row = self::byPhone($digits);
            if ($row) return $row + ['created' => false];

            $role = Db::row('SELECT id FROM role WHERE name = ?', [self::CUSTOMER_ROLE]);
            if (!$role) throw new \RuntimeException('Role ' . self::CUSTOMER_ROLE . ' is missing');
            $now = date('Y-m-d H:i:s');
            // Every NOT NULL column is filled the way legacy rows have it (including
            // the zero deleted_at that means "not deleted"). The name stays empty
            // until the user enters it.
            Db::insert('user', [
                'referralcode' => 'EPU' . substr($digits, -6),
                'refer_by' => '',
                'referrer_code' => '',
                'super_user_id' => 0,
                'fo_share' => 0,
                'radius' => 0,
                'organization_id' => 0,
                'image_path' => '',
                'name' => '',
                'phone' => $digits,
                'email' => '',
                'password' => '',
                'role_id' => (int) $role['id'],
                'platform' => '',
                'notification_token' => '',
                'os_type' => $osType ?? 'ANDROID',
                'device_meta' => '',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '0000-00-00 00:00:00',
                'status' => 'ACTIVE',
                'db_latitude' => 0,
                'db_longitude' => 0,
                'db_status' => 'OFF',
                'db_rating' => 0,
            ]);
            return self::byPhone($digits) + ['created' => true];
        } finally {
            Db::row('SELECT RELEASE_LOCK(?) AS ok', [$lock]);
        }
    }
}
