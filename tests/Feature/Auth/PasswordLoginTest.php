<?php

use App\Auth\Password\PasswordLogin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Legacy;

beforeEach(fn () => $this->login = app(PasswordLogin::class));

function passwordRow(int $staffId): ?object
{
    return DB::connection('laravel')->table('staff_passwords')->where('staff_id', $staffId)->first();
}

it('signs in with the CI3 password by username, email or employee id, like LoginModel::autheticate', function (string $field, string $value) {
    $id = Legacy::staff(['username' => 'pargat', 'email_id' => 'pargat@example.test', 'employee_id' => 'EMP-77', 'password' => md5('s3cret!')]);

    $staff = $this->login->attempt($value, 's3cret!');

    expect($staff?->getAuthIdentifier())->toBe($id)
        ->and(DB::table('staff')->where('staff_id', $id)->value('last_login'))->not->toBeNull();
})->with([
    'username' => ['username', 'pargat'],
    'email' => ['email_id', 'pargat@example.test'],
    'employee id' => ['employee_id', 'EMP-77'],
]);

it('re-hashes the password with bcrypt on the first sign-in and uses that hash afterwards', function () {
    $id = Legacy::staff(['username' => 'pargat', 'password' => md5('s3cret!')]);

    $this->login->attempt('pargat', 's3cret!');
    $row = passwordRow($id);

    expect($row)->not->toBeNull()
        ->and(password_get_info($row->hash)['algoName'])->toBe('bcrypt')
        ->and(Hash::check('s3cret!', $row->hash))->toBeTrue()
        ->and($row->legacy_fingerprint)->toBe(hash('sha256', md5('s3cret!')));

    // Second sign-in goes through the bcrypt hash (the row is kept, not rewritten)
    expect($this->login->attempt('pargat', 's3cret!')?->getAuthIdentifier())->toBe($id)
        ->and(passwordRow($id)->hash)->toBe($row->hash);
});

it('follows a password changed in CI3: the new one works, the old one stops working', function () {
    $id = Legacy::staff(['username' => 'pargat', 'password' => md5('old-pass')]);
    $this->login->attempt('pargat', 'old-pass'); // creates the bcrypt row for the old password

    DB::table('staff')->where('staff_id', $id)->update(['password' => md5('new-pass')]); // changed in CI3

    expect($this->login->attempt('pargat', 'old-pass'))->toBeNull()
        ->and($this->login->attempt('pargat', 'new-pass')?->getAuthIdentifier())->toBe($id)
        ->and(Hash::check('new-pass', passwordRow($id)->hash))->toBeTrue();
});

it('refuses a wrong password and stores nothing', function () {
    $id = Legacy::staff(['username' => 'pargat', 'password' => md5('s3cret!')]);

    expect($this->login->attempt('pargat', 'wrong'))->toBeNull()
        ->and(passwordRow($id))->toBeNull()
        ->and(DB::table('staff')->where('staff_id', $id)->value('last_login'))->toBeNull();
});

it('refuses inactive staff even with the right password', function () {
    Legacy::staff(['username' => 'gone', 'password' => md5('s3cret!'), 'status' => 0]);

    expect($this->login->attempt('gone', 's3cret!'))->toBeNull();
});

it('never signs in a member without a stored password, or with blank input', function () {
    Legacy::staff(['username' => 'nopass', 'password' => '']);
    Legacy::staff(['username' => 'nullpass', 'password' => null]);

    expect($this->login->attempt('nopass', ''))->toBeNull()
        ->and($this->login->attempt('nopass', 'anything'))->toBeNull()
        ->and($this->login->attempt('nullpass', ''))->toBeNull()
        ->and($this->login->attempt('', 'x'))->toBeNull();
});

it('picks the member whose password matches when an identifier is shared', function () {
    Legacy::staff(['username' => 'shared', 'password' => md5('first')]);
    $second = Legacy::staff(['username' => 'shared', 'password' => md5('second')]);

    expect($this->login->attempt('shared', 'second')?->getAuthIdentifier())->toBe($second);
});

it('does a full bcrypt check on every failed path, so timing does not tell which accounts exist (hardening H4)', function (array $staff) {
    if ($staff !== []) {
        Legacy::staff($staff);
    }
    Hash::spy();

    expect($this->login->attempt('pargat', 'wrong-password'))->toBeNull();
    Hash::shouldHaveReceived('check')->once();
})->with([
    'unknown account' => [[]],
    'no CI3 password' => [['username' => 'pargat', 'password' => '']],
    'first sign-in, wrong md5' => [['username' => 'pargat', 'password' => md5('s3cret!')]],
]);
