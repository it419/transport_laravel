<?php

namespace App\Services\Driver;

use App\Integrations\AadhaarKyc\LicenceClient;
use App\Integrations\AadhaarKyc\LicenceLookup;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The licence lookup as the pages use it (DR1): each lookup is paid, so one staff member may make LIMIT of them an hour,
 * counted before the call.
 */
final class LicenceLookups
{
    public const LIMIT = 30;

    public const WINDOW_SECONDS = 3600;

    public function __construct(private readonly LicenceClient $client) {}

    public function lookUp(string $licence, string $dob, int $by): LicenceLookup
    {
        if (RateLimiter::hit('driver-licence-lookup:'.$by, self::WINDOW_SECONDS) > self::LIMIT) {
            return new LicenceLookup(false, [], 'Too many licence lookups in the last hour; try again later.');
        }

        return $this->client->lookUp($licence, $dob);
    }
}
