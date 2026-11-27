<?php

namespace App\Auth\Otp;

use App\Auth\StaffUserProvider;
use App\Integrations\WhatsApp\WhatsAppClient;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

/**
 * Port of Ajax::sent_otp + Adminlogin::verifyUser_2, minus the admin_nos → staff_id 1 shortcut
 * and the master password.
 *
 * Codes live in lv_login_otps, not in the legacy staff.login_otp column: they are stored as an
 * HMAC, expire after EXPIRES_MINUTES, are burned after MAX_ATTEMPTS wrong tries, and are single-use.
 * That closes the CI3 OTP-0 bypass and keeps CI3's unthrottled login from guessing Laravel codes.
 *
 * A code belongs to the browser session that asked for it (its row id is kept in that session): a send from another
 * browser does not cancel it, and wrong codes typed elsewhere never reach it, so no one can keep a staff member from
 * signing in by submitting their number or guessing (security review S3).
 */
final class OtpLogin
{
    public const EXPIRES_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /** Session key holding the id of this browser's pending code. */
    public const SESSION_KEY = 'login.otp_pending';

    public function __construct(private readonly WhatsAppClient $whatsapp)
    {
    }

    public function send(string $phone): OtpSendStatus
    {
        $phone = trim($phone);

        if (! $this->isPhone($phone)) {
            return OtpSendStatus::Failed;
        }

        $staff = $this->staffForPhone($phone);

        if ($staff === null) {
            return OtpSendStatus::Failed;
        }

        if ((int) $staff->status !== 1) {
            return OtpSendStatus::NotApproved;
        }

        $code = (string) random_int(100000, 999999);
        $now = now();

        $otps = DB::connection('laravel')->table('login_otps');

        // Only this browser's newest code is valid; codes other browsers asked for are left alone (S3).
        $previous = session(self::SESSION_KEY);
        if (is_int($previous)) {
            $otps->clone()->where('id', $previous)->whereNull('consumed_at')->update(['consumed_at' => $now->format('Y-m-d H:i:s')]);
        }

        $otpId = $otps->clone()->insertGetId([
            'staff_id' => $staff->staff_id,
            'code_hash' => $this->hash($code),
            'attempts' => 0,
            'expires_at' => $now->copy()->addMinutes(self::EXPIRES_MINUTES)->format('Y-m-d H:i:s'),
            'consumed_at' => null,
            'created_at' => $now->format('Y-m-d H:i:s'),
        ]);
        session()->put(self::SESSION_KEY, (int) $otpId);

        // Body text kept byte-for-byte from CI3, including the literal backslash-n.
        if ($this->whatsapp->sendChat('+91'.$phone, 'Otp : '.$code.'\n')) {
            return OtpSendStatus::Sent;
        }

        $otps->clone()->where('id', $otpId)->update(['consumed_at' => $now->format('Y-m-d H:i:s')]);

        return OtpSendStatus::Failed;
    }

    public function verify(string $phone, string $otp): ?Staff
    {
        $phone = trim($phone);
        $otp = trim($otp);

        if (! $this->isPhone($phone) || preg_match('/^[0-9]{6}$/', $otp) !== 1 || (int) $otp === 0) {
            return null;
        }

        $staff = $this->staffForPhone($phone);

        // CI3 checks status only when sending; refusing a member deactivated since then is deliberate.
        if ($staff === null || (int) $staff->status !== 1) {
            return null;
        }

        // Only the code this browser asked for (S3).
        $pending = session(self::SESSION_KEY);
        if (! is_int($pending)) {
            return null;
        }

        $now = now()->format('Y-m-d H:i:s');
        $otps = DB::connection('laravel')->table('login_otps');

        $row = $otps->clone()
            ->where('id', $pending)
            ->where('staff_id', $staff->staff_id)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', $now)
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->orderByDesc('id')
            ->first();

        if ($row === null) {
            return null;
        }

        // Reserve an attempt atomically BEFORE comparing, so parallel requests can never get more than
        // MAX_ATTEMPTS comparisons against one code (a correct guess uses an attempt too).
        $reserved = $otps->clone()->where('id', $row->id)->whereNull('consumed_at')
            ->where('attempts', '<', self::MAX_ATTEMPTS)->increment('attempts');

        if ($reserved !== 1 || ! hash_equals($row->code_hash, $this->hash($otp))) {
            return null;
        }

        // Conditional update: single use even if the form is submitted twice at once.
        $claimed = $otps->clone()->where('id', $row->id)->whereNull('consumed_at')->update(['consumed_at' => $now]);

        if ($claimed !== 1) {
            return null;
        }
        session()->forget(self::SESSION_KEY);

        DB::table('staff')->where('staff_id', $staff->staff_id)->update(['last_login' => $now]);

        return Staff::query()->select(StaffUserProvider::COLUMNS)->find($staff->staff_id);
    }

    private function isPhone(string $phone): bool
    {
        return $phone !== '' && is_numeric($phone);
    }

    /** CI3 has no ORDER BY and no index on mobile_number: InnoDB scans in PK order, so the lowest staff_id wins. */
    private function staffForPhone(string $phone): ?object
    {
        return DB::table('staff')
            ->select(['staff_id', 'status'])
            ->where('mobile_number', $phone)
            ->orderBy('staff_id')
            ->first();
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
