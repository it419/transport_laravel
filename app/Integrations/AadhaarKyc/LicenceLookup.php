<?php

namespace App\Integrations\AadhaarKyc;

/** What a driving-licence lookup gave: CI3's driver columns when found, and a message for the person either way. */
final class LicenceLookup
{
    /** @param array<string, string> $columns */
    public function __construct(
        public readonly bool $found,
        public readonly array $columns,
        public readonly string $message,
    ) {}
}
