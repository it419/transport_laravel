<?php

use App\Auth\Sso\SsoToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

it('consume logs the staff member in and redirects to the target path', function () {
    $id = Legacy::staff();
    $token = app(SsoToken::class)->mint($id, 'some/page?x=1', SsoToken::AUD_LARAVEL);

    $this->get(route('sso.consume', ['t' => $token]))->assertRedirect(url('some/page?x=1'));

    expect(Auth::id())->toBe($id)
        ->and(DB::connection('laravel')->table('sso_nonces')->where('staff_id', $id)->count())->toBe(1);
});

it('consume refuses a reused token', function () {
    $id = Legacy::staff();
    $token = app(SsoToken::class)->mint($id, '', SsoToken::AUD_LARAVEL);

    $this->get(route('sso.consume', ['t' => $token]))->assertRedirect(url(''));
    Auth::guard('web')->logout();

    $this->get(route('sso.consume', ['t' => $token]))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('consume refuses bad tokens and sends the user to login with a message', function (Closure $makeToken) {
    $this->get(route('sso.consume', ['t' => $makeToken()]))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');
    $this->assertGuest();
})->with([
    'expired' => [function () {
        $t = app(SsoToken::class)->mint(Legacy::staff(), '', SsoToken::AUD_LARAVEL);
        test()->travel(61)->seconds();

        return $t;
    }],
    'wrong audience' => [fn () => app(SsoToken::class)->mint(Legacy::staff(), '', SsoToken::AUD_LEGACY)],
    'unknown staff' => [fn () => app(SsoToken::class)->mint(987654, '', SsoToken::AUD_LARAVEL)],
    'inactive staff' => [fn () => app(SsoToken::class)->mint(Legacy::staff(['status' => 0]), '', SsoToken::AUD_LARAVEL)],
    'garbage' => [fn () => 'not-a-token'],
]);

it('to-legacy needs a login', function () {
    $this->get(route('sso.to-legacy', ['path' => 'admindashboard']))->assertRedirect(route('login'));
});

it('to-legacy redirects to the CI3 consume URL with a token for the current user', function () {
    $id = Legacy::staff();
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    $response = $this->get(route('sso.to-legacy', ['path' => 'staff/view_staff']));

    $location = $response->headers->get('Location');
    expect($location)->toStartWith('https://legacy.test/transport/sso/consume?t=');

    parse_str(parse_url($location, PHP_URL_QUERY), $q);
    $claims = app(SsoToken::class)->verify($q['t'], SsoToken::AUD_LEGACY);
    expect($claims['sid'])->toBe($id)->and($claims['path'])->toBe('staff/view_staff');
});

it('to-legacy rejects unsafe paths', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));

    $this->get(route('sso.to-legacy', ['path' => '//evil.example']))->assertStatus(400);
});

it('sso/logout ends the Laravel session and returns to the CI3 login (logout started in CI3)', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));

    $this->get(route('sso.logout'))->assertRedirect('https://legacy.test/transport/adminlogin');
    $this->assertGuest();
});

it('sso/logout also works for a guest', function () {
    $this->get(route('sso.logout'))->assertRedirect('https://legacy.test/transport/adminlogin');
});

it('refuses the bridge when another site starts the request (hardening H5)', function () {
    $id = Legacy::staff();
    $token = app(SsoToken::class)->mint($id, '', SsoToken::AUD_LARAVEL);
    $this->withHeader('Sec-Fetch-Site', 'cross-site')->get(route('sso.consume', ['t' => $token]))->assertForbidden();
    $this->assertGuest();

    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
    $this->withHeader('Sec-Fetch-Site', 'cross-site')->get(route('sso.to-legacy', ['path' => 'sso/logout_everywhere']))->assertForbidden();
    $this->withHeader('Sec-Fetch-Site', 'cross-site')->get(route('sso.logout'))->assertForbidden();
    $this->assertAuthenticated();

    $this->withHeader('Sec-Fetch-Site', 'same-origin')->get(route('sso.to-legacy', ['path' => 'admindashboard']))->assertRedirect();
});

it('refuses a sign-in link or a sign-out opened from outside the apps: WhatsApp, email, the address bar (security review S15)', function () {
    $id = Legacy::staff();
    $token = app(SsoToken::class)->mint($id, '', SsoToken::AUD_LARAVEL);
    $this->withHeader('Sec-Fetch-Site', 'none')->get(route('sso.consume', ['t' => $token]))->assertForbidden();
    $this->assertGuest();

    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
    $this->withHeader('Sec-Fetch-Site', 'none')->get(route('sso.logout'))->assertForbidden();
    $this->assertAuthenticated();
});

it('asks before opening an old-system page from a bookmark or a link from outside, and opens it from the app itself (S15)', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));

    $this->withHeader('Sec-Fetch-Site', 'none')->get(route('sso.to-legacy', ['path' => 'admindashboard']))
        ->assertOk()->assertSee('admindashboard')->assertSee(route('sso.to-legacy', ['path' => 'admindashboard']), false)
        ->assertDontSee('sso/consume?t=', false);
    $this->withHeader('Sec-Fetch-Site', 'same-origin')->get(route('sso.to-legacy', ['path' => 'admindashboard']))
        ->assertRedirectContains('https://legacy.test/transport/sso/consume?t=');
    $this->get(route('sso.to-legacy', ['path' => 'admindashboard']))->assertRedirectContains('sso/consume?t='); // browsers without the header
});

it('starts a fresh session when the bridge signs someone in, keeping nothing from the one before (hardening H5)', function () {
    $id = Legacy::staff();
    $token = app(SsoToken::class)->mint($id, '', SsoToken::AUD_LARAVEL);

    $this->withSession(['left.behind' => 'from the previous person'])->get(route('sso.consume', ['t' => $token]))->assertRedirect(url(''));
    expect(session('left.behind'))->toBeNull()->and(Auth::id())->toBe($id);
});
