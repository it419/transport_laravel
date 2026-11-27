<?php

namespace Tests\Support;

use App\Auth\Otp\OtpLogin;
use Illuminate\Support\Facades\DB;

/** Seeds a pending Laravel login code (lv_login_otps) the way OtpLogin::send stores it, for this test's browser session. */
final class Otp
{
    public static function issue(int $staffId, string $code = '482913'): void
    {
        $id = DB::connection('laravel')->table('login_otps')->insertGetId([
            'staff_id' => $staffId,
            'code_hash' => hash_hmac('sha256', $code, (string) config('app.key')),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(OtpLogin::EXPIRES_MINUTES)->format('Y-m-d H:i:s'),
            'consumed_at' => null,
            'created_at' => now()->format('Y-m-d H:i:s'),
        ]);
        session()->put(OtpLogin::SESSION_KEY, (int) $id);
    }
}
