<?php

use App\Integrations\SendGrid\SendGridClient;
use Illuminate\Support\Facades\Http;

/** SendGrid's mail API (CI3 send_common_sendgrid_mail), called from PHP; recipients cleaned as CI3 cleans them. */
it('sends HTML mail with the copies CI3 adds (no duplicates, nothing invalid) and an attachment', function () {
    Http::fake(['api.sendgrid.com/v3/mail/send' => Http::response('', 202)]);

    $result = (new SendGridClient('SG.test-key'))->send(['admin@katebaa.org'], 'Subject', '<html><body>Hi</body></html>',
        ['ADMIN@katebaa.org', 'creator@example.test', 'not-an-email', 'creator@example.test'], 'approvals@akalsewa.in', 'Approvals',
        ['name' => 'doc.pdf', 'type' => 'application/pdf', 'content' => '%PDF-1.4']);

    expect($result)->toMatchArray(['sent' => true, 'status' => 202, 'to' => ['admin@katebaa.org'], 'cc' => ['creator@example.test']]);
    Http::assertSent(function ($r) {
        $p = $r->data();

        return $r->hasHeader('Authorization', 'Bearer SG.test-key')
            && $p['from'] === ['email' => 'approvals@akalsewa.in', 'name' => 'Approvals']
            && $p['personalizations'][0]['to'] === [['email' => 'admin@katebaa.org']]
            && $p['personalizations'][0]['cc'] === [['email' => 'creator@example.test']]
            && $p['content'][0] === ['type' => 'text/html', 'value' => '<html><body>Hi</body></html>']
            && $p['attachments'][0]['filename'] === 'doc.pdf' && base64_decode($p['attachments'][0]['content']) === '%PDF-1.4';
    });
});

it('reports a refused or unreachable send, and sends nothing without a key', function () {
    Http::fake(['api.sendgrid.com/*' => Http::response(['errors' => [['message' => 'bad key']]], 401)]);
    expect((new SendGridClient('SG.x'))->send(['a@b.test'], 'S', 'B'))->toMatchArray(['sent' => false, 'status' => 401]);

    Http::fake();
    expect((new SendGridClient(null))->send(['a@b.test'], 'S', 'B'))->toMatchArray(['sent' => false, 'status' => 0]);
    Http::assertNothingSent();
});

it('copies CI3\'s SendGrid key into .env without printing it', function () {
    $dir = sys_get_temp_dir().'/sendgrid-'.uniqid();
    mkdir($dir);
    file_put_contents($dir.'/function_helper.php', "<?php\nfunction send_common_sendgrid_mail() {\n\t\$sendgridApiKey = 'SG.TEST_key.part-2';\n}\n");
    file_put_contents($dir.'/.env', "APP_NAME=Transport\n");

    $this->artisan('legacy:sendgrid-key', ['--from-legacy' => true, '--legacy-helper' => $dir.'/function_helper.php', '--path' => $dir.'/.env'])
        ->doesntExpectOutputToContain('TEST_key')->expectsOutputToContain('not shown')->assertSuccessful();

    expect(file_get_contents($dir.'/.env'))->toContain("SENDGRID_KEY='SG.TEST_key.part-2'");
    @unlink($dir.'/function_helper.php');
    @unlink($dir.'/.env');
    @rmdir($dir);
});
