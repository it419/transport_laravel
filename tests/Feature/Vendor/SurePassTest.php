<?php

use App\Integrations\SurePass\SurePassClient;
use Illuminate\Support\Facades\Http;

/** The PAN check (CI3 ApiModel::getPanAdharData, decision VN1): SurePass's PAN and PAN–Aadhaar link, from the server. */
function surePassAnswers(array $pan, array $link, int $panStatus = 200): void
{
    Http::fake([
        'kyc-api.surepass.io/api/v1/pan/pan' => Http::response($pan, $panStatus),
        'kyc-api.surepass.io/api/v1/pan/pan-aadhaar-check' => Http::response($link),
    ]);
}

it('verifies a valid PAN linked to Aadhaar, with its name and category and both answers', function () {
    surePassAnswers(['success' => true, 'data' => ['full_name' => 'GURPREET SINGH', 'category' => 'person']],
        ['success' => true, 'data' => ['linking_status' => true]]);

    $check = (new SurePassClient('secret-token'))->checkPan('ABCDE1234F');

    expect($check->verified)->toBeTrue()
        ->and($check->name)->toBe('GURPREET SINGH')
        ->and($check->category)->toBe('person')
        ->and(json_decode($check->response, true))->toHaveKeys(['pan', 'pan_aadhaar_check']);
    Http::assertSent(fn ($r) => $r->url() === 'https://kyc-api.surepass.io/api/v1/pan/pan'
        && $r->hasHeader('Authorization', 'Bearer secret-token') && $r['id_number'] === 'ABCDE1234F');
});

it('does not verify a PAN not linked to Aadhaar, saying so (CI3 refused it too)', function () {
    surePassAnswers(['success' => true, 'data' => ['full_name' => 'GURPREET SINGH', 'category' => 'person']],
        ['success' => true, 'data' => ['linking_status' => false]]);

    $check = (new SurePassClient('secret-token'))->checkPan('ABCDE1234F');

    expect($check->verified)->toBeFalse()->and($check->message)->toContain('not linked with Aadhaar');
});

it('does not verify an unknown PAN, giving SurePass\'s message', function () {
    surePassAnswers(['success' => false, 'message' => 'Invalid PAN'], ['success' => false, 'message' => 'Invalid PAN'], 422);

    $check = (new SurePassClient('secret-token'))->checkPan('ABCDE1234F');

    expect($check->verified)->toBeFalse()->and($check->message)->toBe('Invalid PAN');
});

it('says the check is not set up when there is no key, and calls nothing', function () {
    Http::fake();

    $check = (new SurePassClient(null))->checkPan('ABCDE1234F');

    expect($check->verified)->toBeFalse()->and($check->message)->toContain('not set up');
    Http::assertNothingSent();
});

it('copies CI3\'s SurePass key into .env without printing it', function () {
    $dir = sys_get_temp_dir().'/surepass-'.uniqid();
    mkdir($dir);
    file_put_contents($dir.'/ApiModel.php', "<?php\nfunction other() { \$a = \"Authorization: Bearer OTHER_key\"; }\nfunction getPanAdharData(\$pan) {\n\$authorization = \"Authorization: Bearer eyJ0eXAi.TEST_token-123\";\n}\n");
    file_put_contents($dir.'/.env', "APP_NAME=Transport\n");

    $this->artisan('legacy:surepass-key', ['--from-legacy' => true, '--legacy-model' => $dir.'/ApiModel.php', '--path' => $dir.'/.env'])
        ->doesntExpectOutputToContain('TEST_token')->expectsOutputToContain('not shown')->assertSuccessful();

    expect(file_get_contents($dir.'/.env'))->toContain("SUREPASS_TOKEN='eyJ0eXAi.TEST_token-123'")->toContain('APP_NAME=Transport');
    @unlink($dir.'/ApiModel.php');
    @unlink($dir.'/.env');
    @rmdir($dir);
});
