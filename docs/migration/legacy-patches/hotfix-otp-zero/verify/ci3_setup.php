<?php
// Configures the scratch CI3 harness: legacy/system, its own application copy, transport2_test,
// local sessions, and a WhatsApp stub that writes messages to a file instead of sending them.
//
// Prepare first (in a scratch folder, NOT the live app), with this script next to it:
//   robocopy <repo>\legacy\application ci3\application /E /XF *.zip *.rar /XD tcpdf-old
//   copy <repo>\legacy\index.php ci3\index.php  &&  mkdir ci3\sessions
// Then: php ci3_setup.php; (cd ci3 && php -S 127.0.0.1:8124 index.php); php ci3_otp_scenarios.php
// To test the hotfix, run `git apply otp-zero.patch` inside ci3/ and run the scenarios again.
$h = str_replace('\\', '/', __DIR__).'/ci3';

$f = "$h/index.php";
$s = file_get_contents($f);
$s = str_replace("require_once __DIR__ . '/vendor/autoload.php';", "require_once 'C:/xampp/htdocs/transport2/legacy/vendor/autoload.php';", $s);
$s = preg_replace('/^(\s*)\$system_path\s*=.*$/m', "\$1\$system_path = 'C:/xampp/htdocs/transport2/legacy/system';", $s, 1, $a);
$s = preg_replace('/^(\s*)\$application_folder\s*=.*$/m', "\$1\$application_folder = '$h/application';", $s, 1, $b);
file_put_contents($f, $s);

$f = "$h/application/config/config.php";
$s = file_get_contents($f);
$s = preg_replace("/^\\\$config\['base_url'\] = .*$/m", "\$config['base_url'] = 'http://127.0.0.1:8124/';", $s, 1, $c);
$s = preg_replace("/^\\\$config\['sess_save_path'\] = NULL;/m", "\$config['sess_save_path'] = '$h/sessions';", $s, 1, $d);
file_put_contents($f, $s);

$f = "$h/application/config/database.php";
$s = file_get_contents($f);
$s = preg_replace("/^\s*'database' => 'transport2',/m", "\t'database' => 'transport2_test',", $s, 1, $e);
file_put_contents($f, $s);

file_put_contents("$h/application/libraries/whatsapp/WhatsAppApi.php", <<<'PHP'
<?php
// TEST STUB: never calls Ultramsg. Appends each message to whatsapp-outbox.log next to index.php.
class WhatsAppApi {
    public function sendChatMessage($to, $body, $priority = 10, $referenceId = '') {
        file_put_contents(FCPATH.'whatsapp-outbox.log', $to."\t".$body."\n", FILE_APPEND);
        return array('sent' => 'true');
    }
}
PHP);

echo "index system=$a app=$b config base=$c sess=$d db=$e\n";
