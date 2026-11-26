<?php

use App\Livewire\Auth\PasswordLogin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\Legacy;

beforeEach(fn () => config(['login.password_access_hash' => Hash::make('let-me-in')]));

/** The page after the access-password gate has been passed in this session. */
function unlockedScreen()
{
    return Livewire::test(PasswordLogin::class)->set('accessPassword', 'let-me-in')->call('unlock');
}

it('serves the page to guests only', function () {
    $this->get(route('login.password'))->assertOk()->assertSeeLivewire(PasswordLogin::class);

    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));
    $this->get(route('login.password'))->assertRedirect(route('home'));
});

it('is not linked from the public login page (its address is given to admins only)', function () {
    $this->get(route('login'))->assertOk()->assertDontSee(route('login.password'), false);
});

it('asks for the access password first, like CI3 adminlogin/password', function () {
    $this->get(route('login.password'))
        ->assertSee('Access password')
        ->assertDontSee('Username, email or employee ID');
});

it('refuses a wrong access password and keeps the sign-in form hidden', function () {
    Livewire::test(PasswordLogin::class)
        ->set('accessPassword', 'nope')
        ->call('unlock')
        ->assertSee('Invalid access password.')
        ->assertDontSee('Username, email or employee ID')
        ->assertSet('accessPassword', '');
});

it('opens the username and password form with the right access password', function () {
    unlockedScreen()->assertSee('Username, email or employee ID')->assertDontSee('Invalid access password.');

    expect(session('login.password_unlocked_until'))->toBeGreaterThan(now()->timestamp);
});

it('limits wrong access passwords to 5 per 10 minutes', function () {
    $screen = Livewire::test(PasswordLogin::class);
    foreach (range(1, 5) as $i) {
        $screen->set('accessPassword', 'nope')->call('unlock');
    }

    $screen->set('accessPassword', 'let-me-in')->call('unlock')->assertSee('Too many attempts')->assertDontSee('Username, email or employee ID');
});

it('stays locked when no access password is configured', function () {
    config(['login.password_access_hash' => null]);

    Livewire::test(PasswordLogin::class)->set('accessPassword', '')->call('unlock')->assertSee('Invalid access password.');
    Livewire::test(PasswordLogin::class)->set('accessPassword', 'let-me-in')->call('unlock')->assertSee('Invalid access password.');
});

it('cannot sign in without passing the gate, even by calling the action directly', function () {
    Legacy::staff(['username' => 'pargat', 'password' => md5('s3cret!')]);

    Livewire::test(PasswordLogin::class)
        ->set('identifier', 'pargat')
        ->set('password', 's3cret!')
        ->call('login')
        ->assertNoRedirect();

    expect(auth()->check())->toBeFalse();
});

it('closes the gate again once the 15 minutes are over', function () {
    Legacy::staff(['username' => 'pargat', 'password' => md5('s3cret!')]);
    $screen = unlockedScreen();

    $this->travel(16)->minutes();

    $screen->set('identifier', 'pargat')->set('password', 's3cret!')->call('login')->assertNoRedirect()->assertSee('Access password');
    expect(auth()->check())->toBeFalse();
});

it('signs in with a username and password once unlocked, and goes home', function () {
    $id = Legacy::staff(['username' => 'pargat', 'password' => md5('s3cret!')]);

    unlockedScreen()
        ->set('identifier', 'pargat')
        ->set('password', 's3cret!')
        ->call('login')
        ->assertRedirect(route('home'));

    expect(auth()->id())->toBe($id)->and(session()->has('login.password_unlocked_until'))->toBeFalse();
});

it('shows the CI3 message for a wrong username or password', function () {
    Legacy::staff(['username' => 'pargat', 'password' => md5('s3cret!')]);

    unlockedScreen()
        ->set('identifier', 'pargat')
        ->set('password', 'wrong')
        ->call('login')
        ->assertSee('The email address or password entered does not match with any account.')
        ->assertSet('password', '');

    expect(auth()->check())->toBeFalse();
});

it('locks the account name after 5 wrong attempts', function () {
    Legacy::staff(['username' => 'pargat', 'password' => md5('s3cret!')]);
    $screen = unlockedScreen()->set('identifier', 'pargat');

    foreach (range(1, 5) as $i) {
        $screen->set('password', 'wrong')->call('login');
    }

    $screen->set('password', 's3cret!')->call('login')->assertSee('Too many attempts');
    expect(auth()->check())->toBeFalse();
});

it('counts wrong passwords per account from every address (hardening H4)', function () {
    expect(PasswordLogin::accountKey(' Pargat '))->toBe('pwd-login:'.sha1('pargat'));
    Legacy::staff(['username' => 'pargat', 'password' => md5('s3cret!')]);
    foreach (range(1, 5) as $i) {
        RateLimiter::hit(PasswordLogin::accountKey('pargat'), 600); // five wrong tries from other addresses
    }

    unlockedScreen()->set('identifier', 'pargat')->set('password', 's3cret!')->call('login')->assertSee('Too many attempts');
    expect(auth()->check())->toBeFalse();
});
