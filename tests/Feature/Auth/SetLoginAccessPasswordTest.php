<?php

use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->envFile = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($this->envFile, "APP_NAME=Transport\n");
});

afterEach(fn () => @unlink($this->envFile));

function storedAccessHash(string $file): ?string
{
    return preg_match("/^PASSWORD_LOGIN_ACCESS_HASH='(.+)'$/m", (string) file_get_contents($file), $m) === 1 ? $m[1] : null;
}

it('stores only a bcrypt hash of a new access password, asked twice', function () {
    $this->artisan('login:access-password', ['--path' => $this->envFile])
        ->expectsQuestion('New access password (at least 8 characters)', 'gate-pass-123')
        ->expectsQuestion('Type it again', 'gate-pass-123')
        ->assertSuccessful();

    $hash = storedAccessHash($this->envFile);
    expect($hash)->not->toBeNull()
        ->and(Hash::check('gate-pass-123', $hash))->toBeTrue()
        ->and(file_get_contents($this->envFile))->not->toContain('gate-pass-123')->toContain('APP_NAME=Transport');
});

it('replaces an existing hash instead of adding a second line', function () {
    file_put_contents($this->envFile, "PASSWORD_LOGIN_ACCESS_HASH='old'\nAPP_NAME=Transport\n");

    $this->artisan('login:access-password', ['--path' => $this->envFile])
        ->expectsQuestion('New access password (at least 8 characters)', 'gate-pass-123')
        ->expectsQuestion('Type it again', 'gate-pass-123')
        ->assertSuccessful();

    expect(substr_count(file_get_contents($this->envFile), 'PASSWORD_LOGIN_ACCESS_HASH='))->toBe(1)
        ->and(Hash::check('gate-pass-123', storedAccessHash($this->envFile)))->toBeTrue();
});

it('refuses short or mismatched entries and writes nothing', function () {
    $this->artisan('login:access-password', ['--path' => $this->envFile])
        ->expectsQuestion('New access password (at least 8 characters)', 'short')
        ->assertFailed();
    $this->artisan('login:access-password', ['--path' => $this->envFile])
        ->expectsQuestion('New access password (at least 8 characters)', 'gate-pass-123')
        ->expectsQuestion('Type it again', 'something-else')
        ->assertFailed();

    expect(storedAccessHash($this->envFile))->toBeNull();
});

it('can take the access password CI3 uses, without printing it', function () {
    preg_match("/function\\s+password\\s*\\(.*?\\\$password\\s*==\\s*'([^']+)'/s", file_get_contents(base_path('legacy/application/controllers/Adminlogin.php')), $m);

    $this->artisan('login:access-password', ['--from-legacy' => true, '--path' => $this->envFile])
        ->doesntExpectOutputToContain($m[1])
        ->assertSuccessful();

    expect(Hash::check($m[1], storedAccessHash($this->envFile)))->toBeTrue();
});
