<?php

namespace App\Integrations\AadhaarKyc;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Port of CI3 Driver::getDriversData / updateDriverDetail: AadhaarKYC's (SurePass's) driving-licence lookup by licence
 * number and date of birth, now from the server (Driver decision DR1; CI3 called it from a page and saved what the
 * browser sent back). Paid per call: callers rate limit it. The key is AADHAARKYC_TOKEN in .env
 * (php artisan legacy:aadhaarkyc-key --from-legacy); it is read from config when none is given.
 */
final class LicenceClient
{
    public const URL = 'https://kyc-api.aadhaarkyc.io/api/v1/driving-license/driving-license';

    /** The reply's fields CI3 saves, under CI3's column names. */
    private const COLUMNS = ['client_id' => 'driver_client_id', 'license_number' => 'license_number', 'state' => 'state', 'name' => 'name',
        'permanent_address' => 'permanent_address', 'permanent_zip' => 'permanent_zip', 'temporary_address' => 'temporary_address',
        'temporary_zip' => 'temporary_zip', 'citizenship' => 'citizenship', 'ola_name' => 'ola_name', 'ola_code' => 'ola_code', 'gender' => 'gender',
        'father_or_husband_name' => 'father_or_husband_name', 'dob' => 'dob', 'doe' => 'doe', 'transport_doe' => 'transport_doe', 'doi' => 'doi',
        'transport_doi' => 'transport_doi', 'profile_image' => 'profile_image', 'has_image' => 'has_image', 'blood_group' => 'blood_group',
        'vehicle_classes' => 'vehicle_classes', 'initial_doi' => 'initial_doi'];

    private readonly ?string $token;

    public function __construct(?string $token = null)
    {
        $this->token = $token ?? config('services.aadhaarkyc.token');
    }

    public function lookUp(string $licence, string $dob): LicenceLookup
    {
        if ($this->token === null || trim($this->token) === '') {
            return new LicenceLookup(false, [], 'The licence lookup is not set up on this server (AADHAARKYC_TOKEN).');
        }
        $unreachable = new LicenceLookup(false, [], 'The licence lookup service could not be reached. Try again later.');
        try {
            $reply = Http::timeout(20)->acceptJson()->withToken($this->token)->post(self::URL, ['id_number' => trim($licence), 'dob' => $dob]);
        } catch (Throwable $e) {
            Log::warning('Licence lookup failed', ['error' => $e::class]);

            return $unreachable;
        }
        // an expired key (401/403), too many calls (429) or a server error is not an answer about the licence
        if (in_array($reply->status(), [401, 403, 429], true) || $reply->serverError() || ! is_array($reply->json())) {
            Log::warning('Licence lookup failed', ['status' => $reply->status()]);

            return $unreachable;
        }
        $data = $reply->json('data');
        if (! ($reply->json('success') ?? false) || ! is_array($data) || trim((string) ($data['name'] ?? '')) === '') {
            return new LicenceLookup(false, [], 'The licence was not found for this date of birth.');
        }

        $columns = [];
        foreach (self::COLUMNS as $field => $column) {
            $value = $data[$field] ?? '';
            $columns[$column] = match (true) {
                is_array($value) => implode(',', array_map('strval', $value)),
                is_bool($value) => $value ? '1' : '',
                default => trim((string) $value),
            };
        }

        return new LicenceLookup(true, $columns, 'Licence found: '.$columns['name'].'.');
    }
}
