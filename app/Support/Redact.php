<?php

namespace App\Support;

use Throwable;

/**
 * Takes secrets out of text that is about to be logged. A failed HTTP call's message names the URL it called, and the
 * Google key and the UltraMsg token travel in URLs (security review S6).
 */
final class Redact
{
    /** @param  list<string|null>  $secrets */
    public static function message(Throwable $e, array $secrets): string
    {
        return self::text($e->getMessage(), $secrets);
    }

    /** @param  list<string|null>  $secrets */
    public static function text(string $text, array $secrets): string
    {
        foreach ($secrets as $secret) {
            $secret = (string) $secret;
            if ($secret === '') {
                continue;
            }
            $text = str_replace(array_unique([$secret, urlencode($secret), rawurlencode($secret)]), '[redacted]', $text);
        }

        return $text;
    }
}
