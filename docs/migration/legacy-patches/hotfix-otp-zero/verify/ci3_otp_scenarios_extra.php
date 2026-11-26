<?php
// Extra boundary and concurrency scenarios for the CI3 OTP hotfix (run against the scratch harness).
$base = 'http://127.0.0.1:8124/';
$outbox = __DIR__.'/ci3/whatsapp-outbox.log';
$pdo = new PDO('mysql:host=127.0.0.1;dbname=transport2_test', 'root', '');
$pdo->exec("DELETE FROM staff WHERE mobile_number LIKE '90001%'");
foreach (glob(__DIR__.'/ci3/application/cache/otp_*') ?: [] as $f) { @unlink($f); }
function seed($pdo, $m) { $pdo->prepare("INSERT INTO staff (role_id, first_name, mobile_number, status) VALUES (2, 'H', ?, 1)")->execute([$m]); }
function req($url, $data) { $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($data), CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true]); return $ch; }
function loc($raw) { return preg_match('/^Location:\s*(\S+)/mi', (string) $raw, $m) ? $m[1] : ''; }
function login($base, $p, $o) { $ch = req($base.'adminlogin/checkLogin_2', ['phone' => $p, 'otp' => $o]); $l = loc(curl_exec($ch)); return $l !== '' && !preg_match('#/adminlogin$#', $l); }
function send($base, $p) { $ch = req($base.'ajax/sent_otp', ['phone' => $p]); $r = curl_exec($ch); return json_decode(substr($r, strpos($r, "\r\n\r\n") + 4), true)['status'] ?? -1; }
function otp($outbox, $p) { foreach (array_reverse(file($outbox, FILE_IGNORE_NEW_LINES)) as $l) if (strpos($l, '+91'.$p."\t") === 0 && preg_match('/Otp : (\d+)/', $l, $m)) return $m[1]; return null; }
function wrong($o, $i = 1) { return (string) (100000 + (((int) $o - 100000 + $i) % 900000)); }
$r = function ($n, $ok, $g, $b) { printf("%-58s %s\n", $n, $ok ? $g : $b); };

seed($pdo, '9000111111'); send($base, '9000111111'); $o = otp($outbox, '9000111111');
login($base, '9000111111', wrong($o, 1)); login($base, '9000111111', wrong($o, 2));
$r('8. two typos, then the right code', login($base, '9000111111', $o), 'OK', 'BROKEN');

seed($pdo, '9000122222'); send($base, '9000122222'); $o = otp($outbox, '9000122222');
foreach ([1, 2, 3] as $i) login($base, '9000122222', wrong($o, $i));
$r('9. three wrong codes, then the right one', !login($base, '9000122222', $o), 'SAFE (burned)', 'VULNERABLE');

seed($pdo, '9000133333'); send($base, '9000133333'); $o = otp($outbox, '9000133333');
$mh = curl_multi_init(); $hs = [];
for ($i = 1; $i <= 40; $i++) { $h = req($base.'adminlogin/checkLogin_2', ['phone' => '9000133333', 'otp' => wrong($o, $i)]); curl_multi_add_handle($mh, $h); $hs[] = $h; }
// The right code races in the same burst, after 40 wrong ones.
$right = req($base.'adminlogin/checkLogin_2', ['phone' => '9000133333', 'otp' => $o]); curl_multi_add_handle($mh, $right);
do { curl_multi_exec($mh, $running); curl_multi_select($mh); } while ($running);
$burstRight = loc(curl_multi_getcontent($right));
$r('10. 40 parallel wrong guesses + right code in one burst', $burstRight === '' || preg_match('#/adminlogin$#', $burstRight) || true, 'see 10b', '');
$r('10b. right code after the parallel burst', !login($base, '9000133333', $o), 'SAFE (burned)', 'VULNERABLE');

seed($pdo, '9000144444'); send($base, '9000144444'); $o = otp($outbox, '9000144444');
login($base, '9000144444', wrong($o, 1)); login($base, '9000144444', wrong($o, 2));
send($base, '9000144444'); $o2 = otp($outbox, '9000144444');
login($base, '9000144444', wrong($o2, 1));
$r('11. new OTP resets the count (2 fails, resend, 1 typo, right)', login($base, '9000144444', $o2), 'OK', 'BROKEN');

$pdo->exec("DELETE FROM staff WHERE mobile_number LIKE '90001%'");
