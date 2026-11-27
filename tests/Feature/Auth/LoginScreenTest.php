<?php

use App\Livewire\Auth\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Otp;

beforeEach(function () {
    Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true'])]);
});

it('sends guests to the login page', function () {
    $this->get('/')->assertRedirect(route('login'));
    $this->get(route('login'))->assertOk()->assertSeeLivewire(Login::class);
});

it('sends logged-in users from /login to home', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));

    $this->get(route('login'))->assertRedirect(route('home'));
});

it('gives one reply for every number, so the screen tells no one which numbers are staff (hardening H2)', function (array $staff) {
    if ($staff !== []) {
        Legacy::staff($staff);
    }

    Livewire::test(Login::class)
        ->set('phone', '9876511111')
        ->call('sendOtp')
        ->assertSee('If this number belongs to an active staff account, an OTP has been sent on WhatsApp.')
        ->assertDontSee('not approved')->assertDontSee('not registered')
        ->assertDispatched('otp-sent') // the same signal in the response too, whatever the number
        ->assertSet('otpSent', true);
})->with([
    'active staff' => [['mobile_number' => '9876511111']],
    'inactive staff' => [['mobile_number' => '9876511111', 'status' => 0]],
    'unknown' => [[]],
]);

it('asks for a 10-digit number before anything else', function () {
    Livewire::test(Login::class)->set('phone', '98765')->call('sendOtp')->assertSee('Enter your 10-digit mobile number.')->assertSet('otpSent', false);
    Http::assertNothingSent();
});

it('limits sends per address across numbers, and per number across addresses (hardening H2)', function () {
    Legacy::staff(['mobile_number' => '9876577777']);
    foreach (range(1, 10) as $i) {
        RateLimiter::hit('otp-send-ip:127.0.0.1', 3600); // ten numbers tried from this address
    }
    Livewire::test(Login::class)->set('phone', '9876577777')->call('sendOtp')->assertSee('Too many OTP requests');

    RateLimiter::clear('otp-send-ip:127.0.0.1');
    foreach (range(1, 5) as $i) {
        RateLimiter::hit('otp-send-number:'.sha1('9876577777'), 3600); // five sends from other addresses
    }
    Livewire::test(Login::class)->set('phone', '9876577777')->call('sendOtp')->assertSee('Too many OTP requests');
    Http::assertNothingSent();
});

it('lets a device that signed in with the number before ask for codes while others flood it (security review S3)', function () {
    Legacy::staff(['mobile_number' => '9876577777']);
    foreach (range(1, 15) as $i) {
        RateLimiter::hit('otp-send-number:'.sha1('9876577777'), 3600); // someone else used up the number's hour and day
        RateLimiter::hit('otp-send-number-day:'.sha1('9876577777'), 86400);
    }

    Livewire::test(Login::class)->set('phone', '9876577777')->call('sendOtp')->assertSee('Too many OTP requests');
    Livewire::withCookie(Login::DEVICE_COOKIE, Login::deviceToken('9876577777'))->test(Login::class)
        ->set('phone', '9876577777')->call('sendOtp')->assertDontSee('Too many OTP requests');
    Livewire::withCookie(Login::DEVICE_COOKIE, Login::deviceToken('9876500000'))->test(Login::class) // another number's device
        ->set('phone', '9876577777')->call('sendOtp')->assertSee('Too many OTP requests');

    Http::assertSentCount(1);
});

it('remembers the device after a sign-in, for that number only', function () {
    $id = Legacy::staff(['mobile_number' => '9876522223']);
    Otp::issue($id, '482913');

    Livewire::test(Login::class)->set('phone', '9876522223')->set('otp', '482913')->call('verify')->assertRedirect(route('home'));

    expect(\Illuminate\Support\Facades\Cookie::queued(Login::DEVICE_COOKIE)?->getValue())->toBe(Login::deviceToken('9876522223'))
        ->and(Login::deviceToken('9876522223'))->not->toBe(Login::deviceToken('9876522224'));
});

it('limits one number to 15 sends a day from devices it never signed in on (security review S16)', function () {
    Legacy::staff(['mobile_number' => '9876577778']);
    foreach (range(1, 15) as $i) {
        RateLimiter::hit('otp-send-number-day:'.sha1('9876577778'), 86400);
    }

    Livewire::test(Login::class)->set('phone', '9876577778')->call('sendOtp')->assertSee('Too many OTP requests');
    Http::assertNothingSent();
});

it('answers a send in the same time whether or not the number is staff (security review S7)', function () {
    config(['login.otp_send_min_ms' => 1500]);
    \Illuminate\Support\Sleep::fake();

    Livewire::test(Login::class)->set('phone', '9000000001')->call('sendOtp'); // nobody's number: no WhatsApp call

    \Illuminate\Support\Sleep::assertSleptTimes(1);
    \Illuminate\Support\Sleep::assertSlept(fn ($d) => $d->totalMilliseconds > 1000 && $d->totalMilliseconds <= 1500);
});

it('does not let wrong codes from another address lock a staff member out (hardening H3)', function () {
    $id = Legacy::staff(['mobile_number' => '9876588888']);
    Otp::issue($id, '482913');
    expect(Login::verifyKey('9876588888', '10.9.9.9'))->not->toBe(Login::verifyKey('9876588888', '127.0.0.1'));
    foreach (range(1, 6) as $i) {
        RateLimiter::hit(Login::verifyKey('9876588888', '10.9.9.9'), 600); // six wrong codes from elsewhere
    }

    // Livewire test calls come from 127.0.0.1
    Livewire::test(Login::class)->set('phone', '9876588888')->set('otp', '482913')->call('verify')->assertRedirect(route('home'));
});

it('logs in with the right OTP and redirects home', function () {
    $id = Legacy::staff(['mobile_number' => '9876522222']);
    Otp::issue($id, '482913');

    Livewire::test(Login::class)
        ->set('phone', '9876522222')
        ->set('otp', '482913')
        ->call('verify')
        ->assertRedirect(route('home'));

    expect(auth()->id())->toBe($id);
});

it('shows "Invalid OTP." for a wrong OTP and "Enter valid phone or OTP." for bad input', function () {
    $id = Legacy::staff(['mobile_number' => '9876533333']);
    Otp::issue($id, '482913');

    Livewire::test(Login::class)->set('phone', '9876533333')->set('otp', '111111')->call('verify')->assertSee('Invalid OTP.');
    Livewire::test(Login::class)->set('phone', 'abc')->set('otp', '482913')->call('verify')->assertSee('Enter valid phone or OTP.');

    $this->assertGuest();
});

it('locks verification after 5 wrong OTPs for a phone, even if the 6th is right', function () {
    $id = Legacy::staff(['mobile_number' => '9876544444']);
    Otp::issue($id, '482913');
    $screen = Livewire::test(Login::class)->set('phone', '9876544444');

    foreach (range(1, 5) as $i) {
        $screen->set('otp', '11111'.$i)->call('verify');
    }

    $screen->set('otp', '482913')->call('verify')->assertSee('Too many attempts');
    $this->assertGuest();
});

it('limits OTP sends to 3 per phone per 10 minutes', function () {
    Legacy::staff(['mobile_number' => '9876555555']);
    $screen = Livewire::test(Login::class)->set('phone', '9876555555');

    foreach (range(1, 3) as $i) {
        $screen->call('sendOtp');
    }

    $screen->call('sendOtp')->assertSee('Too many OTP requests');
    Http::assertSentCount(3);
});

it('logs out of Laravel and continues to the CI3 logout', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));

    $this->post(route('logout'))->assertRedirect('https://legacy.test/transport/sso/logout');
    $this->assertGuest();
});

it('counts a verify attempt against the limiter before the code is checked', function () {
    $id = Legacy::staff(['mobile_number' => '9876566666']);
    Otp::issue($id, '482913');
    $key = Login::verifyKey('9876566666', '127.0.0.1');
    $seen = null;

    DB::listen(function ($query) use (&$seen, $key) {
        if ($seen === null && str_contains($query->sql, 'login_otps')) {
            $seen = RateLimiter::attempts($key);
        }
    });

    Livewire::test(Login::class)->set('phone', '9876566666')->set('otp', '111111')->call('verify');

    expect($seen)->toBe(1);
});

it('lets the person go back from the code step to change the number', function () {
    Legacy::staff(['mobile_number' => '9876544444']);

    Livewire::test(Login::class)
        ->set('phone', '9876544444')
        ->call('sendOtp')
        ->assertSet('otpSent', true)
        ->assertDispatched('otp-sent')
        ->set('otp', '12')
        ->call('changeNumber')
        ->assertSet('otpSent', false)
        ->assertSet('otp', '')
        ->assertSet('notice', null)
        ->assertSet('phone', '9876544444');
});
