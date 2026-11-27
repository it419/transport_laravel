<?php

use App\Auth\Otp\OtpLogin;
use App\Auth\Otp\OtpSendStatus;
use App\Models\Staff;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Legacy;

beforeEach(function () {
    // A later Http::fake() would only append a stub behind this one, so tests switch the reply here.
    $this->whatsappReply = fn () => Http::response(['sent' => 'true', 'message' => 'ok', 'id' => 1]);
    Http::fake(['api.ultramsg.com/*' => fn () => ($this->whatsappReply)()]);
});

/** Sends an OTP and returns the 6-digit code from the faked WhatsApp message. */
function sendAndCapture(string $phone): string
{
    expect(app(OtpLogin::class)->send($phone))->toBe(OtpSendStatus::Sent);

    $body = Http::recorded()->last()[0]['body'];
    expect($body)->toMatch('/^Otp : \d{6}\\\\n$/');

    return substr($body, 6, 6);
}

function loginOtpOf(int $staffId): ?int
{
    $v = DB::table('staff')->where('staff_id', $staffId)->value('login_otp');

    return $v === null ? null : (int) $v;
}

it('sends a 6-digit OTP over WhatsApp to +91<phone>, with the CI3 message text', function () {
    Legacy::staff(['mobile_number' => '9876500001']);

    $otp = sendAndCapture(' 9876500001 ');

    expect((int) $otp)->toBeGreaterThanOrEqual(100000);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.ultramsg.com/instance-test/messages/chat'
        && $r['to'] === '+919876500001'
        && $r['body'] === 'Otp : '.$otp.'\n'   // single-quoted \n: literal backslash-n, same as CI3
        && $r['token'] === 'token-test'
        && (string) $r['priority'] === '10');
});

it('keeps the code out of the legacy login_otp column and stores only a hash', function () {
    $id = Legacy::staff(['mobile_number' => '9876500012', 'login_otp' => 555555]);

    $otp = sendAndCapture('9876500012');

    $row = DB::connection('laravel')->table('login_otps')->where('staff_id', $id)->first();

    expect(loginOtpOf($id))->toBe(555555)
        ->and($row->code_hash)->not->toContain($otp)
        ->and(strlen($row->code_hash))->toBe(64);
});

it('answers NotApproved for an inactive staff member and sends nothing', function () {
    Legacy::staff(['mobile_number' => '9876500002', 'status' => 0]);

    expect(app(OtpLogin::class)->send('9876500002'))->toBe(OtpSendStatus::NotApproved);
    Http::assertNothingSent();
});

it('answers Failed for unknown or non-numeric numbers', function (string $phone) {
    expect(app(OtpLogin::class)->send($phone))->toBe(OtpSendStatus::Failed);
    Http::assertNothingSent();
})->with(['unknown' => ['9123400000'], 'letters' => ['98765abc01'], 'empty' => [''], 'sql' => ['1 OR 1=1']]);

it('answers Failed when WhatsApp does not confirm the send, and the code cannot be used', function () {
    $this->whatsappReply = fn () => Http::response(['error' => 'x'], 500);
    Legacy::staff(['mobile_number' => '9876500003']);

    expect(app(OtpLogin::class)->send('9876500003'))->toBe(OtpSendStatus::Failed)
        ->and(DB::connection('laravel')->table('login_otps')->whereNull('consumed_at')->count())->toBe(0);
});

it('picks the lowest staff_id for a shared number, for both send and verify', function () {
    $first = Legacy::staff(['mobile_number' => '9876500004']);
    Legacy::staff(['mobile_number' => '9876500004']);

    $otp = sendAndCapture('9876500004');

    expect(app(OtpLogin::class)->verify('9876500004', $otp)?->staff_id)->toBe($first);
});

it('answers NotApproved when the lowest staff_id for a shared number is inactive', function () {
    Legacy::staff(['mobile_number' => '9876500005', 'status' => 0]);
    Legacy::staff(['mobile_number' => '9876500005', 'status' => 1]);

    expect(app(OtpLogin::class)->send('9876500005'))->toBe(OtpSendStatus::NotApproved);
});

it('verifies the OTP and records last_login, leaving login_otp alone', function () {
    $id = Legacy::staff(['mobile_number' => '9876500006', 'login_otp' => 777777, 'last_login' => '2026-01-01 00:00:00']);
    $this->travelTo(now()->setDateTime(2026, 11, 6, 10, 15, 0));

    $otp = sendAndCapture('9876500006');
    $staff = app(OtpLogin::class)->verify(' 9876500006 ', " {$otp} ");

    expect($staff)->toBeInstanceOf(Staff::class)->and($staff->staff_id)->toBe($id)
        ->and(loginOtpOf($id))->toBe(777777)
        ->and(DB::table('staff')->where('staff_id', $id)->value('last_login'))->toBe('2026-11-06 10:15:00');
});

it('rejects a wrong OTP and keeps the right one usable', function () {
    $id = Legacy::staff(['mobile_number' => '9876500008']);
    $otp = sendAndCapture('9876500008');
    $wrong = $otp === '999999' ? '999998' : (string) ((int) $otp + 1);

    expect(app(OtpLogin::class)->verify('9876500008', $wrong))->toBeNull()
        ->and(app(OtpLogin::class)->verify('9876500008', $otp)?->staff_id)->toBe($id);
});

it('never accepts the value CI3 left in login_otp (the CI3 OTP-0 bypass)', function (?int $stored, string $entered) {
    Legacy::staff(['mobile_number' => '9876500009', 'login_otp' => $stored]);

    expect(app(OtpLogin::class)->verify('9876500009', $entered))->toBeNull();
})->with([
    'stored 0, entered 0' => [0, '0'],
    'stored 0, entered 000000' => [0, '000000'],
    'stored NULL, entered 000000' => [null, '000000'],
    'stored 0, entered empty' => [0, ''],
    'stored CI3 OTP, entered it' => [482913, '482913'],
]);

it('rejects OTPs that are not exactly 6 digits', function (string $entered) {
    Legacy::staff(['mobile_number' => '9876500010']);
    sendAndCapture('9876500010');

    expect(app(OtpLogin::class)->verify('9876500010', $entered))->toBeNull();
})->with(['5 digits' => ['48291'], '7 digits' => ['4829130'], 'letters' => ['48291a'], 'decimal' => ['4829.1'], 'zero' => ['000000']]);

it('does not let a number outside staff reach staff_id 1 (admin_nos shortcut not ported)', function () {
    Legacy::staff(['staff_id' => 1, 'mobile_number' => '9000000099']);
    sendAndCapture('9000000099');

    expect(app(OtpLogin::class)->send('9111111111'))->toBe(OtpSendStatus::Failed)
        ->and(app(OtpLogin::class)->verify('9111111111', '482913'))->toBeNull();
});

it('uses an OTP only once', function () {
    Legacy::staff(['mobile_number' => '9876500011']);
    $otp = sendAndCapture('9876500011');

    expect(app(OtpLogin::class)->verify('9876500011', $otp))->not->toBeNull()
        ->and(app(OtpLogin::class)->verify('9876500011', $otp))->toBeNull();
});

it('expires an OTP after 10 minutes', function () {
    Legacy::staff(['mobile_number' => '9876500013']);
    $otp = sendAndCapture('9876500013');

    $this->travel(10)->minutes();
    $this->travel(1)->seconds();

    expect(app(OtpLogin::class)->verify('9876500013', $otp))->toBeNull();
});

it('burns the OTP after 5 wrong attempts', function () {
    Legacy::staff(['mobile_number' => '9876500014']);
    $otp = sendAndCapture('9876500014');
    $wrong = $otp === '999999' ? '999998' : (string) ((int) $otp + 1);

    foreach (range(1, 5) as $i) {
        expect(app(OtpLogin::class)->verify('9876500014', $wrong))->toBeNull();
    }

    expect(app(OtpLogin::class)->verify('9876500014', $otp))->toBeNull();
});

it('accepts only the newest OTP once a new one is sent', function () {
    $id = Legacy::staff(['mobile_number' => '9876500015']);
    $old = sendAndCapture('9876500015');
    $new = sendAndCapture('9876500015');

    expect($old === $new || app(OtpLogin::class)->verify('9876500015', $old) === null)->toBeTrue()
        ->and(app(OtpLogin::class)->verify('9876500015', $new)?->staff_id)->toBe($id);
});

it('keeps the code sent to one browser working when another browser asks for one (security review S3)', function () {
    $id = Legacy::staff(['mobile_number' => '9876500018']);
    $otp = sendAndCapture('9876500018');
    $victim = session(OtpLogin::SESSION_KEY);

    session()->forget(OtpLogin::SESSION_KEY); // someone else, in another browser, submits the same number
    sendAndCapture('9876500018');

    session()->put(OtpLogin::SESSION_KEY, $victim);
    expect(app(OtpLogin::class)->verify('9876500018', $otp)?->staff_id)->toBe($id);
});

it('never lets wrong codes typed in another browser burn the code (security review S3)', function () {
    $id = Legacy::staff(['mobile_number' => '9876500019']);
    $otp = sendAndCapture('9876500019');
    $victim = session(OtpLogin::SESSION_KEY);
    $wrong = $otp === '999999' ? '999998' : (string) ((int) $otp + 1);

    session()->forget(OtpLogin::SESSION_KEY);
    foreach (range(1, 5) as $i) {
        expect(app(OtpLogin::class)->verify('9876500019', $wrong))->toBeNull();
    }
    expect(app(OtpLogin::class)->verify('9876500019', $otp))->toBeNull(); // not even the right code: it belongs to the other browser

    session()->put(OtpLogin::SESSION_KEY, $victim);
    expect(app(OtpLogin::class)->verify('9876500019', $otp)?->staff_id)->toBe($id)
        ->and(DB::connection('laravel')->table('login_otps')->where('staff_id', $id)->value('attempts'))->toBe(1);
});

it('does not log in an inactive staff member even with a valid code', function () {
    $id = Legacy::staff(['mobile_number' => '9876500016']);
    $otp = sendAndCapture('9876500016');
    DB::table('staff')->where('staff_id', $id)->update(['status' => 0]);

    expect(app(OtpLogin::class)->verify('9876500016', $otp))->toBeNull();
});

it('reserves an attempt before comparing, so parallel guesses cannot exceed the limit (a correct code counts too)', function () {
    $id = Legacy::staff(['mobile_number' => '9876500017']);
    $otp = sendAndCapture('9876500017');

    expect(app(OtpLogin::class)->verify('9876500017', $otp)?->staff_id)->toBe($id)
        ->and(DB::connection('laravel')->table('login_otps')->where('staff_id', $id)->value('attempts'))->toBe(1);
});
