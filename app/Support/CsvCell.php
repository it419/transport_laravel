<?php

namespace App\Support;

/**
 * A CSV cell from a value: text a spreadsheet would run as a formula gets a leading apostrophe; empty for null.
 * A formula start is = + - @ (also their full-width forms, which some spreadsheets accept), a tab or a carriage
 * return, also after leading spaces.
 */
final class CsvCell
{
    private const STARTS = ['=', '+', '-', '@', "\t", "\r", '＝', '＋', '－', '＠'];

    public static function safe(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $value = (string) $value;
        $start = mb_substr(ltrim($value, ' '), 0, 1);

        return $start !== '' && in_array($start, self::STARTS, true) || in_array(mb_substr($value, 0, 1), self::STARTS, true) ? "'".$value : $value;
    }
}
