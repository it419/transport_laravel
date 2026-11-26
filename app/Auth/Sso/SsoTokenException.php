<?php

namespace App\Auth\Sso;

use RuntimeException;

/** Message is a short reason code: malformed, bad_signature, invalid_claims, wrong_audience, expired, unsafe_path. */
final class SsoTokenException extends RuntimeException
{
}
