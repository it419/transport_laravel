<?php

namespace App\Livewire\Auth;

use App\Auth\Password\PasswordLogin as PasswordSignIn;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Sign-in with username / email / employee id and password (/login/password). Not linked from the public
 * login page. Like CI3's adminlogin/password, it first asks for a shared access password; unlike CI3 that
 * password is not in the code: only its hash, in .env (config login.password_access_hash). Passing the gate
 * opens the form for 15 minutes in this session; both actions check it on the server.
 */
#[Layout('layouts.guest')]
#[Title('Sign in with password')]
class PasswordLogin extends Component
{
    private const UNLOCKED = 'login.password_unlocked_until';

    public string $accessPassword = '';

    public string $identifier = '';

    public string $password = '';

    public ?string $error = null;

    public function unlock(): void
    {
        $this->reset('error');

        $key = 'pwd-gate:'.request()->ip();
        if (RateLimiter::hit($key, 600) > 5) {
            $this->error = 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.';
            $this->reset('accessPassword');

            return;
        }

        $hash = (string) config('login.password_access_hash');
        if ($hash === '' || $this->accessPassword === '' || ! Hash::check($this->accessPassword, $hash)) {
            $this->error = 'Invalid access password.';
            $this->reset('accessPassword');

            return;
        }

        RateLimiter::clear($key);
        session()->put(self::UNLOCKED, now()->addMinutes((int) config('login.password_access_minutes', 15))->timestamp);
        $this->reset('accessPassword');
    }

    public function login(PasswordSignIn $signIn)
    {
        $this->reset('error');

        if (! $this->unlocked()) {
            $this->error = 'Enter the access password first.';
            $this->reset('password');

            return null;
        }

        $identifier = trim($this->identifier);

        if ($identifier === '' || $this->password === '') {
            $this->error = 'Enter your username and password.';

            return null;
        }

        // Per account name (5 per 10 minutes) and per address (30 per 10 minutes); hit first, then check.
        $accountKey = self::accountKey($identifier); // per account from every address (hardening H4)
        $ipKey = 'pwd-login-ip:'.request()->ip();
        if (RateLimiter::hit($accountKey, 600) > 5 || RateLimiter::hit($ipKey, 600) > 30) {
            $wait = max(RateLimiter::availableIn($accountKey), RateLimiter::availableIn($ipKey));
            $this->error = 'Too many attempts. Try again in '.$wait.' seconds.';
            $this->reset('password');

            return null;
        }

        $staff = $signIn->attempt($identifier, $this->password);

        if ($staff === null) {
            // CI3's wording (Adminlogin::verifyUser); the same message whether the account exists or not.
            $this->error = 'The email address or password entered does not match with any account.';
            $this->reset('password');

            return null;
        }

        RateLimiter::clear($accountKey);
        session()->forget(self::UNLOCKED);
        Auth::guard('web')->login($staff);
        session()->regenerate();

        return $this->redirectIntended(route('home'), navigate: false);
    }

    private function unlocked(): bool
    {
        return (int) session(self::UNLOCKED, 0) > now()->timestamp;
    }

    /** The per-account limiter's key: the account name alone, so guesses spread over several addresses still count. */
    public static function accountKey(string $identifier): string
    {
        return 'pwd-login:'.sha1(mb_strtolower(trim($identifier)));
    }

    public function render()
    {
        return view('livewire.auth.password-login', ['unlocked' => $this->unlocked()]);
    }
}
