<?php

namespace App\Support;

/** Display form of names stored in CI3, where most are typed in capitals ("PARGAT SINGH"). */
final class Name
{
    /** Title case for all-capital names; mixed-case names (e.g. "McDonald") are kept as typed. Extra spaces removed. */
    public static function display(?string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));

        if ($name !== '' && $name === mb_strtoupper($name) && preg_match('/\p{L}/u', $name) === 1) {
            // Capital after a start, space, full stop, hyphen or apostrophe: "K.S. Gill", "O'Brien", "Kaur-Sidhu".
            return (string) preg_replace_callback("/(^|[\s.\-'])(\p{L})/u", fn ($m) => $m[1].mb_strtoupper($m[2]), mb_strtolower($name));
        }

        return $name;
    }
}
