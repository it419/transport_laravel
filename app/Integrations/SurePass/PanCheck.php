<?php

namespace App\Integrations\SurePass;

/** The result of a PAN check: verified only when the PAN is valid and linked to Aadhaar (CI3's rule). */
final class PanCheck
{
    public function __construct(
        public readonly bool $verified,
        public readonly ?string $name,
        public readonly ?string $category,
        public readonly string $message,
        /** Both answers as JSON, as CI3 stored them in vendor.pan_response ({"pan": …, "pan_aadhaar_check": …}). */
        public readonly string $response = '',
    ) {}
}
