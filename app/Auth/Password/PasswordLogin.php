<?php

namespace App\Auth\Password;

use App\Auth\StaffUserProvider;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Username/email/employee-id + password sign-in, ported from CI3 LoginModel::autheticate / ::login:
 * active staff only, any of the three identifiers, and staff.last_login updated on success.
 *
 * CI3's hard-coded "access password" in front of the page is kept as a gate, but only its hash is stored
 * (.env PASSWORD_LOGIN_ACCESS_HASH, see App\Livewire\Auth\PasswordLogin).
 *
 * Passwords: CI3 keeps setting staff.password (unsalted md5). The first successful sign-in stores a bcrypt
 * hash in lv_staff_passwords; later sign-ins use that hash. If the md5 in staff has changed since (password
 * changed in CI3), the fingerprint no longer matches, so the md5 is checked again and the hash replaced.
 */
final class PasswordLogin
{
    public function attempt(string $identifier, string $password): ?Staff
    {
        $identifier = trim($identifier);

        if ($identifier === '' || $password === '') {
            return null;
        }

        $candidates = self::matching($identifier)->get(['staff_id', 'password']);

        if ($candidates->isEmpty()) {
            self::sameWork($password);

            return null;
        }

        foreach ($candidates as $candidate) {
            if ($this->verify((int) $candidate->staff_id, (string) $candidate->password, $password)) {
                DB::table('staff')->where('staff_id', $candidate->staff_id)->update(['last_login' => now()->format('Y-m-d H:i:s')]);

                return Staff::query()->select(StaffUserProvider::COLUMNS)->find($candidate->staff_id);
            }
        }

        return null;
    }

    /**
     * The active staff a name signs in as, compared the way MySQL compares it (the staff columns ignore case and
     * accents, so "rájesh" is "rajesh"). The rate limiter counts tries per staff id from this, not per typed text.
     *
     * @return list<int>
     */
    public function accountIds(string $identifier): array
    {
        $identifier = trim($identifier);

        return $identifier === '' ? [] : self::matching($identifier)->pluck('staff_id')->map(fn ($id) => (int) $id)->all();
    }

    private static function matching(string $identifier): \Illuminate\Database\Query\Builder
    {
        return DB::table('staff')
            ->where('status', 1)
            ->where(fn ($q) => $q->where('email_id', $identifier)->orWhere('username', $identifier)->orWhere('employee_id', $identifier))
            ->orderBy('staff_id');
    }

    /**
     * One bcrypt check on a path that would otherwise answer at once (no account, no CI3 password, a wrong md5), so the
     * response time does not tell which accounts exist (hardening H4).
     */
    private static function sameWork(string $password): void
    {
        Hash::check($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
    }

    private function verify(int $staffId, string $legacy, string $password): bool
    {
        if ($legacy === '') {
            self::sameWork($password);

            return false; // no password set in CI3: password sign-in is not possible for this member
        }

        $fingerprint = hash('sha256', $legacy);
        $passwords = DB::connection('laravel')->table('staff_passwords');
        $row = $passwords->clone()->where('staff_id', $staffId)->first();

        // The CI3 password is unchanged since we hashed it: the bcrypt hash decides.
        if ($row !== null && hash_equals($row->legacy_fingerprint, $fingerprint)) {
            if (! Hash::check($password, $row->hash)) {
                return false;
            }
            if (Hash::needsRehash($row->hash)) {
                $passwords->clone()->where('staff_id', $staffId)->update(['hash' => Hash::make($password), 'updated_at' => now()]);
            }

            return true;
        }

        // First sign-in, or the password was changed in CI3: check the md5 (constant time), then (re)hash.
        if (! hash_equals(strtolower($legacy), md5($password))) {
            self::sameWork($password);

            return false;
        }

        $passwords->clone()->updateOrInsert(
            ['staff_id' => $staffId],
            ['hash' => Hash::make($password), 'legacy_fingerprint' => $fingerprint, 'created_at' => $row->created_at ?? now(), 'updated_at' => now()],
        );

        return true;
    }
}
