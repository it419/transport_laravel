<?php

namespace App\Support;

/** Indian rupee formatting: lakh/crore grouping and short forms for dashboards. */
final class Inr
{
    /** ₹4.57 Cr, ₹45.7 L, ₹12,345 */
    public static function short(float $amount): string
    {
        $sign = $amount < 0 ? '-' : '';
        $abs = abs($amount);

        if ($abs >= 1_00_00_000) {
            return $sign.'₹'.self::trim($abs / 1_00_00_000, 2).' Cr';
        }
        if ($abs >= 1_00_000) {
            return $sign.'₹'.self::trim($abs / 1_00_000, 1).' L';
        }

        return $sign.'₹'.self::grouped($abs);
    }

    /** ₹4,56,99,351 (Indian digit grouping, no decimals) */
    public static function full(float $amount): string
    {
        return ($amount < 0 ? '-' : '').'₹'.self::grouped(abs($amount));
    }

    private static function grouped(float $amount): string
    {
        $digits = (string) (int) round($amount);
        if (strlen($digits) <= 3) {
            return $digits;
        }
        $last3 = substr($digits, -3);
        $rest = substr($digits, 0, -3);

        return ltrim(implode(',', str_split(str_pad($rest, (int) ceil(strlen($rest) / 2) * 2, ' ', STR_PAD_LEFT), 2)), ' ').','.$last3;
    }

    private static function trim(float $value, int $decimals): string
    {
        return rtrim(rtrim(number_format($value, $decimals, '.', ''), '0'), '.');
    }
}
