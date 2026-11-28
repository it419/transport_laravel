<?php

use App\Integrations\AadhaarKyc\LicenceClient;
use Illuminate\Support\Facades\Http;

/** The driving-licence lookup (CI3 Driver::getDriversData / updateDriverDetail, now from the server; DR1). */
function licenceReply(array $over = []): array
{
    return ['success' => true, 'status_code' => 200, 'data' => array_merge([
        'client_id' => 'driving_license_abc', 'license_number' => 'PB1120150001234', 'state' => 'Punjab', 'name' => 'GURPREET SINGH',
        'permanent_address' => 'VPO Baru Sahib', 'permanent_zip' => '173101', 'temporary_address' => 'Same', 'temporary_zip' => '173101',
        'citizenship' => 'IND', 'ola_name' => 'RTO Nahan', 'ola_code' => 'HP18', 'gender' => 'M', 'father_or_husband_name' => 'KARNAIL SINGH',
        'dob' => '1990-05-01', 'doe' => '2035-04-30', 'transport_doe' => '2027-06-04', 'doi' => '2015-03-01', 'transport_doi' => '2024-06-05',
        'profile_image' => 'aW1hZ2U=', 'has_image' => true, 'blood_group' => 'B+', 'vehicle_classes' => ['LMV', 'TRANS'], 'initial_doi' => '2010-01-01',
    ], $over)];
}

it('looks a licence up from the server and returns CI3\'s driver columns', function () {
    Http::fake(['kyc-api.aadhaarkyc.io/*' => Http::response(licenceReply())]);
    $found = (new LicenceClient('secret-token'))->lookUp('PB1120150001234', '1990-05-01');

    expect($found->found)->toBeTrue()
        ->and($found->columns)->toMatchArray(['driver_client_id' => 'driving_license_abc', 'license_number' => 'PB1120150001234', 'name' => 'GURPREET SINGH',
            'father_or_husband_name' => 'KARNAIL SINGH', 'transport_doe' => '2027-06-04', 'vehicle_classes' => 'LMV,TRANS', 'has_image' => '1', 'profile_image' => 'aW1hZ2U=']);
    Http::assertSent(fn ($r) => $r->url() === 'https://kyc-api.aadhaarkyc.io/api/v1/driving-license/driving-license'
        && $r['id_number'] === 'PB1120150001234' && $r['dob'] === '1990-05-01' && $r->hasHeader('Authorization', 'Bearer secret-token'));
});

it('says so when the licence is not found, the service fails, or no key is set', function () {
    Http::fake(['kyc-api.aadhaarkyc.io/*' => Http::sequence()->push(['success' => false, 'message' => 'Invalid licence', 'data' => ['name' => '']], 422)->push('', 401)]);

    expect((new LicenceClient('k'))->lookUp('X', '1990-01-01'))->found->toBeFalse()->message->toContain('not found')
        ->and((new LicenceClient('k'))->lookUp('X', '1990-01-01'))->found->toBeFalse()->message->toContain('could not be reached')
        ->and((new LicenceClient(''))->lookUp('X', '1990-01-01'))->found->toBeFalse()->message->toContain('AADHAARKYC_TOKEN');
});

it('copies CI3\'s licence key into .env without printing it', function () {
    $dir = sys_get_temp_dir().'/aadhaarkyc-'.uniqid();
    mkdir($dir);
    file_put_contents($dir.'/Driver.php', "<?php\nclass Driver {\n function getDriversData(){\n \$authorization = \"Authorization: Bearer abc.def-123\";\n }\n}\n");
    file_put_contents($dir.'/.env', "APP_NAME=x\n");

    $this->artisan('legacy:aadhaarkyc-key', ['--from-legacy' => true, '--legacy-controller' => $dir.'/Driver.php', '--path' => $dir.'/.env'])
        ->doesntExpectOutputToContain('abc.def-123')->assertSuccessful();
    expect(file_get_contents($dir.'/.env'))->toContain("AADHAARKYC_TOKEN='abc.def-123'");
});
