<?php

namespace App\Libraries\Nutrition;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Bearer tokens for the nutrition routes. The legacy API only checks the
 * shared api-access-key, which ships inside the apps, so anything that
 * changes nutrition data or reads a user's diary also needs a signed token
 * naming the user and their permissions.
 *
 * A user is: sub (user id as text), name, role, permissions, type 'access'.
 */
class Auth
{
    public const PRODUCT_UPDATE = 'PRODUCT_UPDATE';
    public const NUTRITION_REVIEW = 'NUTRITION_REVIEW';

    private static function config(): \Config\Nutrition
    {
        return config('Nutrition');
    }

    private static function secret(): string
    {
        $secret = (string) (env('nutrition.jwtSecret') ?: self::config()->jwtSecret);
        if (strlen($secret) < 32) {
            throw new ApiError(500, 'Set nutrition.jwtSecret (32+ characters) in .env to use the nutrition admin and diary routes');
        }
        return $secret;
    }

    /**
     * A key for signing something other than tokens (e.g. photo links), derived
     * from nutrition.jwtSecret so no new secret is needed and the two never match.
     */
    public static function signingKey(string $purpose): string
    {
        return hash_hmac('sha256', 'eatprotein:' . $purpose, self::secret());
    }

    /** Permissions for a legacy role name. */
    public static function permissionsFor(?string $role): array
    {
        $config = self::config();
        // Admins edit and view; approving nutrition is for nutrition experts only.
        if (in_array($role, $config->adminRoles, true)) return [self::PRODUCT_UPDATE];
        return $config->rolePermissions[$role ?? ''] ?? [];
    }

    /**
     * A nutrition expert: the only people who approve or reject nutrition and
     * mark values as checked. Admin roles never count, even with an older
     * token that still lists NUTRITION_REVIEW.
     */
    public static function isReviewer(array $user): bool
    {
        return !self::isAdmin($user) && in_array(self::NUTRITION_REVIEW, $user['permissions'] ?? [], true);
    }

    public static function requireReviewer(array $user): void
    {
        if (!self::isReviewer($user)) throw ApiError::forbidden('Only a nutrition expert can approve or reject nutrition');
    }

    public static function issue(array $user): array
    {
        $hours = (int) self::config()->tokenHours;
        $now = time();
        $claims = [
            'sub' => (string) $user['id'],
            'name' => $user['name'] ?? null,
            'role' => $user['role'] ?? null,
            'permissions' => self::permissionsFor($user['role'] ?? null),
            'type' => 'access',
            'iat' => $now,
            'exp' => $now + $hours * 3600,
        ];
        return [
            'accessToken' => JWT::encode($claims, self::secret(), 'HS256'),
            'expiresIn' => $hours * 3600,
            'user' => ['id' => $claims['sub'], 'name' => $claims['name'], 'role' => $claims['role'], 'permissions' => $claims['permissions']],
        ];
    }

    /** The signed-in user from `Authorization: Bearer ...`; throws 401 without a valid token. */
    public static function user(string $authorization): array
    {
        $parts = explode(' ', trim($authorization), 2);
        if (count($parts) !== 2 || $parts[0] !== 'Bearer' || $parts[1] === '') {
            throw ApiError::unauthorized('Missing bearer token');
        }
        try {
            $claims = (array) JWT::decode($parts[1], new Key(self::secret(), 'HS256'));
        } catch (ApiError $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw ApiError::unauthorized('Invalid or expired token');
        }
        if (($claims['type'] ?? null) !== 'access') throw ApiError::unauthorized('Invalid token type');
        $claims['permissions'] = array_values((array) ($claims['permissions'] ?? []));
        return $claims;
    }

    /** Admin roles pass every check, as on the platform. */
    public static function isAdmin(array $user): bool
    {
        return in_array($user['role'] ?? null, self::config()->adminRoles, true);
    }

    public static function requireAll(array $user, array $permissions): void
    {
        if (self::isAdmin($user)) return;
        $missing = array_values(array_diff($permissions, $user['permissions']));
        if ($missing) throw ApiError::forbidden('Missing permissions: ' . implode(', ', $missing));
    }

    public static function requireAny(array $user, array $permissions): void
    {
        if (self::isAdmin($user)) return;
        if (!array_intersect($permissions, $user['permissions'])) {
            throw ApiError::forbidden('Needs one of: ' . implode(', ', $permissions));
        }
    }
}
