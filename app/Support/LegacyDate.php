<?php

namespace App\Support;

use DateTimeImmutable;

/**
 * Dates CI3 stored as typed text (e.g. vehicle_discontinued.discontinue_date, sold_date). The formats are the ones found
 * in the real data; day comes before month, as typed in India. Anything else (typos such as "20224-04-01") is refused,
 * never guessed: callers show the text as typed.
 */
final class LegacyDate
{
    /** Tried in order; each must match the whole text exactly. */
    private const FORMATS = ['!Y-m-d', '!d-m-Y', '!Y/m/d', '!d/m/Y', '!d/m/y', '!d-m-y', '!j-n-Y', '!j/n/Y', '!j/n/y', '!j-n-y',
        '!j-m-Y', '!d-n-Y', '!j/m/Y', '!d/n/Y', '!j-m-y', '!d-n-y', '!j/m/y', '!d/n/y', '!d-M-Y', '!j-M-Y'];

    /** @return string|null Y-m-d, or null when the text is not a real date in a known format */
    public static function parse(?string $typed): ?string
    {
        $typed = trim((string) $typed);
        if ($typed === '') {
            return null;
        }
        foreach (self::FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $typed);
            $errors = DateTimeImmutable::getLastErrors();
            // Exact round trip: refuses overflow such as 31-02 (PHP would roll it into March).
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && strcasecmp($date->format(ltrim($format, '!')), $typed) === 0) {
                // From 2000 to a year ahead: "05-02-69" read as 2069 is a typo, not a date.
                return $date->format('Y') >= '2000' && $date <= new DateTimeImmutable('+1 year') ? $date->format('Y-m-d') : null;
            }
        }

        return null;
    }
}
