<?php
// Drives the scratch CI3 app (http://127.0.0.1:8124) against transport2_test and reports, per scenario,
// whether the observed behaviour is SAFE/OK or VULNERABLE/BROKEN. Seeds only rows with mobile 90000xxxxx.
$base = 'http://127.0.0.1:8124/';
$outbox = __DIR__.'/ci3/whatsapp-outbox.log';
$pdo = new PDO('mysql:host=127.0.0.1;dbname=transport2_test', 'root', '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("DELETE FROM staff WHERE mobile_number LIKE '90000%'");
@unlink($outbox);
foreach (glob(__DIR__.'/ci3/application/cache/otp_*') ?: [] as $f) { @unlink($f); }

function seed(PDO $pdo, string $mobile, $otp = null): int {
    $pdo->prepare("INSERT INTO staff (role_id, first_name, last_name, username, email_id, mobile_number, login_otp, status) VALUES (2, 'Harness', 'User', 'harness', 'h@example.test', ?, ?, 1)")
        ->execute([$mobile, $otp]);
    return (int) $pdo->lastInsertId();
}
function post(string $url, array $data): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($data), CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    preg_match('/^Location:\s*(\S+)/mi', (string) $raw, $m);
    $body = substr((string) $raw, strpos((string) $raw, "\r\n\r\n") + 4);
    return [$code, $m[1] ?? '', $body];
}
function login(string $base, string $phone, string $otp): bool {
    [, $loc] = post($base.'adminlogin/checkLogin_2', ['phone' => $phone, 'otp' => $otp]);
    return $loc !== '' && !preg_match('#/adminlogin$#', $loc);
}
function send(string $base, string $phone): int {
    [, , $body] = post($base.'ajax/sent_otp', ['phone' => $phone]);
    $j = json_decode(trim($body), true);
    return (int) ($j['status'] ?? -1);
}
function lastOtp(string $outbox, string $phone): ?string {
    $lines = is_file($outbox) ? file($outbox, FILE_IGNORE_NEW_LINES) : [];
    foreach (array_reverse($lines) as $l) {
        if (strpos($l, '+91'.$phone."\t") === 0 && preg_match('/Otp : (\d+)/', $l, $m)) return $m[1];
    }
    return null;
}
function wrong(string $otp): string { return $otp === '999999' ? '999998' : (string) ((int) $otp + 1); }
$report = function (string $name, bool $good, string $goodLabel, string $badLabel) { printf("%-58s %s\n", $name, $good ? $goodLabel : $badLabel); };

// 1. OTP 0 against a used (0) code.
seed($pdo, '9000011111', 0);
$report('1. otp=0 on an account whose used OTP is stored as 0', !login($base, '9000011111', '0'), 'SAFE', 'VULNERABLE (logged in)');

// 2. Brute force: 10 wrong guesses, then the right code.
seed($pdo, '9000022222');
send($base, '9000022222');
$otp = lastOtp($outbox, '9000022222');
for ($i = 0; $i < 10; $i++) { login($base, '9000022222', wrong($otp)); }
$report('2. right code accepted after 10 wrong guesses', !login($base, '9000022222', $otp), 'SAFE (code burned)', 'VULNERABLE (unlimited guesses)');

// 3. Normal login.
seed($pdo, '9000033333');
send($base, '9000033333');
$otp3 = lastOtp($outbox, '9000033333');
$report('3. normal login with the right code', $otp3 !== null && login($base, '9000033333', $otp3), 'OK', 'BROKEN');

// 4. Code reuse after a successful login.
$report('4. same code used again', !login($base, '9000033333', (string) $otp3), 'SAFE', 'VULNERABLE (reusable)');

// 5. One typo, then the right code.
seed($pdo, '9000044444');
send($base, '9000044444');
$otp5 = lastOtp($outbox, '9000044444');
login($base, '9000044444', wrong($otp5));
$report('5. one typo, then the right code', login($base, '9000044444', $otp5), 'OK', 'BROKEN (typo locks out)');

// 6. Generated codes are 6 digits without a leading zero.
$codes = array_filter(array_map(fn ($l) => preg_match('/Otp : (\d+)/', $l, $m) ? $m[1] : null, file($outbox)));
$report('6. every issued code is 6 digits, no leading zero', count(array_filter($codes, fn ($c) => !preg_match('/^[1-9]\d{5}$/', $c))) === 0, 'OK', 'WEAK (leading zero / short)');

// 7. OTP send cap: 8 sends in a row.
seed($pdo, '9000055555');
$sent = 0;
for ($i = 0; $i < 8; $i++) { if (send($base, '9000055555') === 1) $sent++; }
$report("7. 8 OTP requests in a row ($sent sent)", $sent <= 5, 'SAFE (capped)', 'UNLIMITED');

$pdo->exec("DELETE FROM staff WHERE mobile_number LIKE '90000%'");
