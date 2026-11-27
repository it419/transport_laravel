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
    $id = Legacy::staff(['username' => 'pargat', 'password' => md5('s3cret!')]);
    expect(PasswordLogin::staffKey($id))->toBe('pwd-login:staff:'.$id);
    foreach (range(1, 5) as $i) {
        RateLimiter::hit(PasswordLogin::staffKey($id), 600); // five wrong tries from other addresses
    }

    unlockedScreen()->set('identifier', 'pargat')->set('password', 's3cret!')->call('login')->assertSee('Too many attempts');
    expect(auth()->check())->toBeFalse();
});

it('counts names nobody has by the name itself', function () {
    expect(PasswordLogin::accountKey(' Nobody '))->toBe('pwd-login:'.sha1('nobody'));
    $screen = unlockedScreen()->set('identifier', 'nobody');
    foreach (range(1, 5) as $i) {
        $screen->set('password', 'wrong')->call('login');
    }

    $screen->set('password', 'wrong')->call('login')->assertSee('Too many attempts');
});

it('counts accent and case variants of a name against the same account (MySQL matches them to one row)', function () {
    Legacy::staff(['username' => 'rajesh', 'password' => md5('s3cret!')]);
    $screen = unlockedScreen();
    foreach (['rájesh', 'ràjesh', 'râjesh', 'rajésh', 'RAJESH'] as $variant) {
        $screen->set('identifier', $variant)->set('password', 'wrong')->call('login');
    }

    $screen->set('identifier', 'rajesh')->set('password', 's3cret!')->call('login')->assertSee('Too many attempts');
    expect(auth()->check())->toBeFalse();
});

it('counts the username, email and employee id of one account together', function () {
    Legacy::staff(['username' => 'pargat', 'email_id' => 'pargat@example.org', 'employee_id' => 'EMP77', 'password' => md5('s3cret!')]);
    $screen = unlockedScreen();
    foreach (['pargat', 'pargat', 'pargat@example.org', 'pargat@example.org', 'EMP77'] as $name) {
        $screen->set('identifier', $name)->set('password', 'wrong')->call('login');
    }

    $screen->set('identifier', 'EMP77')->set('password', 's3cret!')->call('login')->assertSee('Too many attempts');
    expect(auth()->check())->toBeFalse();
});

it('clears the account limit after a successful sign-in, whichever name was used', function () {
    $id = Legacy::staff(['username' => 'pargat', 'email_id' => 'pargat@example.org', 'password' => md5('s3cret!')]);
    $screen = unlockedScreen();
    foreach (range(1, 4) as $i) {
        $screen->set('identifier', 'pargat')->set('password', 'wrong')->call('login');
    }

    $screen->set('identifier', 'pargat@example.org')->set('password', 's3cret!')->call('login')->assertRedirect(route('home'));
    expect(RateLimiter::attempts(PasswordLogin::staffKey($id)))->toBe(0);
});
