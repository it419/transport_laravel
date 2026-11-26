<?php

namespace App\Auth\Sso;

use Illuminate\Support\Facades\DB;

final class SsoNonceStore
{
    /** True the first time a nonce is seen; false if it was already used (by either app). */
    public function consume(string $nonce, int $staffId, string $audience, int $expiresAt): bool
    {
        $inserted = DB::connection('laravel')->table('sso_nonces')->insertOrIgnore([
            'nonce' => $nonce,
            'staff_id' => $staffId,
            'audience' => $audience,
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);

        // Housekeeping: a nonce only matters until its token expires.
        DB::connection('laravel')->table('sso_nonces')
            ->where('expires_at', '<', now()->getTimestamp() - 3600)
            ->delete();

        return $inserted === 1;
    }
}
