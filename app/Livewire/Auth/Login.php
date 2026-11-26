<?php

namespace App\Livewire\Auth;

use App\Auth\Otp\OtpLogin;
use App\Auth\Otp\OtpSendStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Sign in')]
class Login extends Component
{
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

        // Hit first, then check the count: no window between the check and the hit for parallel requests. Three limits:
        // this number from this address (3 per 10 minutes), this address across numbers (10 per hour: walking a number
        // range), and this number from anywhere (5 per hour: flooding one person's WhatsApp) (hardening H2).
        $ip = (string) request()->ip();
        $limits = [['otp-send:'.sha1($phone).'|'.$ip, 3, 600], ['otp-send-ip:'.$ip, 10, 3600], ['otp-send-number:'.sha1($phone), 5, 3600]];
        foreach ($limits as [$key, $max, $decay]) {
            if (RateLimiter::hit($key, $decay) > $max) {
                $this->error = 'Too many OTP requests. Try again in '.RateLimiter::availableIn($key).' seconds.';

                return;
            }
        }

        $otpLogin->send($phone); // the outcome is not shown: same text and same response for every number (H2)

        // One reply whatever the number is (staff, inactive staff, unknown, or the send failed), so the screen does not tell
        // anyone which numbers belong to staff (hardening H2). CI3 had three different messages.
        $this->notice = 'If this number belongs to an active staff account, an OTP has been sent on WhatsApp.';
        $this->otpSent = true;
        $this->dispatch('otp-sent'); // restarts the resend countdown on the page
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
        Auth::guard('web')->login($staff);
        session()->regenerate();

        return $this->redirectIntended(route('home'), navigate: false);
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
