<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Accounts;
use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Auth;
use App\Libraries\Nutrition\Db;
use App\Libraries\Nutrition\Family;
use App\Libraries\Nutrition\Input;
use App\Libraries\Nutrition\UserProfiles;

/**
 * Bearer tokens for the nutrition routes:
 *   POST /nutrition/auth/login     { username, password }  staff, experts, users with a password
 *   POST /nutrition/auth/firebase  { idToken, osType? }    app users signed in with Firebase phone auth;
 *                                                          the first login with a new number creates the account
 */
class Account extends NutritionController
{
    private function userRow(string $where, array $binds): ?array
    {
        return Db::row(
            "SELECT u.id, u.name, u.email, u.phone, u.password, u.status, r.name AS role
             FROM user u LEFT JOIN role r ON r.id = u.role_id WHERE $where LIMIT 1",
            $binds
        );
    }

    private function issue(array $row): array
    {
        if (($row['status'] ?? 'ACTIVE') !== 'ACTIVE') throw ApiError::forbidden('This account is not active');
        return Auth::issue(['id' => $row['id'], 'name' => $row['name'] ?: ($row['email'] ?: $row['phone']), 'role' => $row['role']]);
    }

    public function login()
    {
        return $this->handle(function () {
            $in = new Input($this->body());
            $username = $in->string('username', ['required' => true, 'notEmpty' => true, 'max' => 256]);
            $password = $in->string('password', ['required' => true, 'notEmpty' => true, 'max' => 256]);
            $in->done();

            $row = $this->userRow('(u.email = ? OR u.phone = ?)', [trim($username), trim($username)]);
            // Same answer for an unknown user and a wrong password.
            if (!$row || !$row['password'] || !password_verify($password, $row['password'])) {
                throw ApiError::unauthorized('Username or password is incorrect');
            }
            return $this->issue($row);
        }, self::USER_LOGIN_SUCCESS);
    }

    /**
     * The app's one login. The first login with a new number creates the
     * account; the reply says where the app goes next (`onboarding`).
     */
    public function firebase()
    {
        return $this->handle(function () {
            $in = new Input($this->body());
            $idToken = $in->string('idToken', ['required' => true, 'notEmpty' => true]);
            $osType = $in->oneOf('osType', ['ANDROID', 'IOS', 'WEB']);
            $in->done();

            try {
                $auth = (new \Kreait\Firebase\Factory())
                    ->withServiceAccount(config('Nutrition')->firebaseServiceAccount)
                    ->createAuth();
                $phone = (string) $auth->verifyIdToken($idToken)->claims()->get('phone_number');
            } catch (\Throwable $e) {
                throw ApiError::unauthorized('Invalid or expired Firebase token');
            }
            // Legacy rows store the number with or without +91.
            $digits = substr(preg_replace('/\D/', '', $phone), -10);
            if (strlen($digits) !== 10) throw ApiError::unauthorized('The Firebase account has no phone number');
            return $this->signInPhone($digits, $osType);
        }, self::USER_LOGIN_SUCCESS);
    }

    /** Token + onboarding for a verified 10-digit mobile number, creating the account on first login. */
    private function signInPhone(string $digits, ?string $osType): array
    {
        $row = Accounts::findOrCreateForPhone($digits, $osType);
        $token = $this->issue($row);
        $userId = (string) $row['id'];
        // Users who saved a profile before SELF members existed get theirs now.
        if (Family::selfId($userId) === null) Family::syncSelf($userId);
        return $token + [
            'onboarding' => ['accountCreated' => $row['created']] + UserProfiles::onboarding($userId),
        ];
    }

    /** The signed-in user, from the token. */
    public function me()
    {
        return $this->handle(function () {
            $user = $this->user();
            return ['id' => $user['sub'], 'name' => $user['name'], 'role' => $user['role'], 'permissions' => $user['permissions']];
        });
    }
}
