<?php

namespace App\Livewire\Auth;

use App\Auth\Otp\OtpLogin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Sign in')]
class Login extends Component
{
    /** Cookie set after a sign-in: this device has signed in with that number before (security review S3). */
    public const DEVICE_COOKIE = 'otp_device';

    private const DEVICE_DAYS = 180;

    public string $phone = '';

    public string $otp = '';

    public bool $otpSent = false;

    public ?string $notice = null;

    public ?string $error = null;

    public function sendOtp(OtpLogin $otpLogin): void
    {
        $this->reset('notice', 'error');

        $phone = trim($this->phone);
        if (preg_match('/^\d{10}$/', $phone) !== 1) {
            $this->error = 'Enter your 10-digit mobile number.';

            return;
        }

        // Hit first, then check the count: no window between the check and the hit for parallel requests. Limits: this
        // number from this address (3 per 10 minutes), this address across numbers (10 per hour: walking a number range),
        // and this number from anywhere (5 per hour, 15 per day: flooding one person's WhatsApp, guessing codes) (hardening
        // H2, security review S16). A device the number signed in on before skips the number-wide limits, so flooding a
        // number cannot keep its owner out (security review S3).
        $ip = (string) request()->ip();
        $limits = [['otp-send:'.sha1($phone).'|'.$ip, 3, 600], ['otp-send-ip:'.$ip, 10, 3600]];
        if (! self::knownDevice($phone)) {
            array_push($limits, ['otp-send-number:'.sha1($phone), 5, 3600], ['otp-send-number-day:'.sha1($phone), 15, 86400]);
        }
        foreach ($limits as [$key, $max, $decay]) {
            if (RateLimiter::hit($key, $decay) > $max) {
                $this->error = 'Too many OTP requests. Try again in '.RateLimiter::availableIn($key).' seconds.';

                return;
            }
        }

        // The outcome is not shown: same text for every number (H2), and the same time: a staff number waits for WhatsApp,
        // so every send is held to a minimum duration, or the reply time would tell which numbers are staff (S7).
        $started = hrtime(true);
        $otpLogin->send($phone);
        $wait = (int) config('login.otp_send_min_ms', 0) - intdiv(hrtime(true) - $started, 1_000_000);
        if ($wait > 0) {
            Sleep::for($wait)->milliseconds();
        }

        // One reply whatever the number is (staff, inactive staff, unknown, or the send failed), so the screen does not tell
        // anyone which numbers belong to staff (hardening H2). CI3 had three different messages.
        $this->notice = 'If this number belongs to an active staff account, an OTP has been sent on WhatsApp.';
        $this->otpSent = true;
        $this->dispatch('otp-sent'); // restarts the resend countdown on the page
    }

    /** The device cookie's value for a number: an HMAC with the app key, so it cannot be made without the server. */
    public static function deviceToken(string $phone): string
    {
        return hash_hmac('sha256', 'otp-device|'.$phone, (string) config('app.key'));
    }

    private static function knownDevice(string $phone): bool
    {
        return hash_equals(self::deviceToken($phone), (string) request()->cookie(self::DEVICE_COOKIE));
    }

    /** The verify limiter's key: per number and address. */
    public static function verifyKey(string $phone, string $ip): string
    {
        return 'otp-verify:'.sha1($phone).'|'.$ip;
    }

    /** Back from the code step to the number step (the number is kept for editing). */
    public function changeNumber(): void
    {
        $this->reset('otp', 'otpSent', 'notice', 'error');
    }

    public function verify(OtpLogin $otpLogin)
    {
        $this->reset('notice', 'error');

        $phone = trim($this->phone);
        if ($phone === '' || ! is_numeric($phone) || preg_match('/^\d+$/', trim($this->otp)) !== 1) {
            $this->error = 'Enter valid phone or OTP.';

            return null;
        }

        // Every attempt counts before the code is checked; a successful login clears the counter.
        // Per number and address: wrong codes sent from elsewhere cannot lock the staff member out (hardening H3); the code
        // itself allows 5 attempts and one use, which caps guessing whatever the address.
        $key = self::verifyKey($phone, (string) request()->ip());
        if (RateLimiter::hit($key, 600) > 5) {
            $this->error = 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return null;
        }

        $staff = $otpLogin->verify($phone, $this->otp);

        if ($staff === null) {
            $this->error = 'Invalid OTP.';

            return null;
        }

        RateLimiter::clear($key);
        Cookie::queue(self::DEVICE_COOKIE, self::deviceToken($phone), self::DEVICE_DAYS * 24 * 60);
        Auth::guard('web')->login($staff);
        session()->regenerate();

        return $this->redirectIntended(route('home'), navigate: false);
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
