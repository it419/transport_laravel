<?php

namespace App\Auth;

use App\Models\Staff;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;

/**
 * Restores the logged-in staff member from the session. Login itself happens in
 * App\Auth\Otp\OtpLogin; there is no password or remember-me login.
 */
final class StaffUserProvider implements UserProvider
{
    public const COLUMNS = [
        'staff_id', 'role_id', 'first_name', 'last_name', 'username', 'email_id',
        'mobile_number', 'filename', 'last_login', 'status',
    ];

    /**
     * Only an active staff member (status 1): the session guard calls this on every request, so someone dismissed or
     * suspended in CI3 is signed out on their next request, not only refused at the next sign-in (hardening H1).
     */
    public function retrieveById($identifier): ?Staff
    {
        return Staff::query()->select(self::COLUMNS)->where('status', 1)->find($identifier);
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void {}

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        return null;
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        return false;
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void {}
}
