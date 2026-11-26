<?php

namespace App\Services\Notification;

/**
 * Mobile numbers from an uploaded CSV (first column), by CI3's two rules (Notification::savewhatsappattachment and
 * savebulkmessage). Both drop a leading "+", keep 12-digit numbers starting with 91 and put 91 in front of anything
 * else; ATTACHMENT takes the cell as it is (a line that is not numeric is left out), BULK first removes everything but
 * digits and "+" (so "98765 43210" counts) and counts the lines it leaves out, blank ones too. Duplicates are kept, as
 * in CI3. Unlike CI3, the result must be 91 and 10 digits (CI3 queued "12.5" or "-5" as numbers), and a byte-order mark
 * at the start of the file is ignored.
 */
final class NumberLists
{
    public const ATTACHMENT = 'attachment';

    public const BULK = 'bulk';

    /** Lines read at most, so a huge file cannot tie the server up. */
    public const MAX_LINES = 20000;

    /** @return array{numbers: list<string>, skipped: int, bad: list<string>, truncated: bool} bad: up to 10 left-out lines, to show; truncated: lines after MAX_LINES were not read */
    public function read(string $path, string $rule): array
    {
        $numbers = [];
        $skipped = 0;
        $bad = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return ['numbers' => [], 'skipped' => 0, 'bad' => [], 'truncated' => false];
        }
        try {
            for ($line = 0; $line < self::MAX_LINES && ($row = fgetcsv($handle, 10000, ',', '"', '\\')) !== false; $line++) {
                $cell = trim((string) ($row[0] ?? ''));
                if ($line === 0) {
                    $cell = trim(preg_replace('/^\x{FEFF}/u', '', $cell) ?? $cell); // a byte-order mark (Excel's "CSV UTF-8")
                }
                if ($cell === '' && count($row) === 1) {
                    $skipped += $rule === self::BULK ? 1 : 0; // CI3's bulk page counts a blank line as skipped

                    continue;
                }
                $number = $rule === self::BULK ? preg_replace('/[^0-9+]/', '', $cell) : $cell;
                $normal = is_numeric($number) ? ltrim((string) $number, '+') : '';
                $normal = strlen($normal) === 12 && str_starts_with($normal, '91') ? $normal : '91'.$normal;
                if ($number === '' || ! is_numeric($number) || preg_match('/^91[0-9]{10}$/', $normal) !== 1) {
                    $skipped++;
                    if (count($bad) < 10) {
                        $bad[] = mb_substr($cell, 0, 40);
                    }

                    continue;
                }
                $numbers[] = $normal;
            }
            $truncated = $line >= self::MAX_LINES && fgetcsv($handle, 10000, ',', '"', '\\') !== false;
        } finally {
            fclose($handle);
        }

        return ['numbers' => $numbers, 'skipped' => $skipped, 'bad' => $bad, 'truncated' => $truncated];
    }
}
