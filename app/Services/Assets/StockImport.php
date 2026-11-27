<?php

namespace App\Services\Assets;

use App\Rules\StorableText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * AS5: a CSV of received stock (CI3's import page printed the rows and saved nothing). parse() matches every row by
 * name (academy, asset type, asset within its type; active ones, case and spaces ignored) and says what is wrong with
 * each; save() records the good rows as receipts exactly as the Receive page does (Stock::receive), in one transaction.
 */
final class StockImport
{
    public const HEADERS = ['Academy', 'Asset Type', 'Asset Name', 'Quantity', 'Cost', 'Room', 'Remarks'];

    public const MAX_ROWS = 1000;

    /** CI3's history opening / balance / cost are int columns: quantities and costs stay below this. */
    public const MAX_QUANTITY = 9999999.99;

    public function __construct(private readonly Stock $stock) {}

    /**
     * @param  list<int>|null  $academies  the user's academies (null: every academy)
     * @return list<array{line: int, academy: string, type: string, asset: string, quantity: string, cost: string, room: string, remarks: string,
     *     academy_id: ?int, asset_type_id: ?int, asset_id: ?int, error: ?string}>
     */
    public function parse(string $csv, ?array $academies): array
    {
        if (! mb_check_encoding($csv, 'UTF-8')) {
            throw new StockRefused('The file is not UTF-8 text: in Excel use Save As, "CSV UTF-8 (Comma delimited)".');
        }
        $lines = preg_split('/\r\n|\n|\r/', ltrim($csv, "\u{FEFF}")) ?: [];
        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), str_getcsv((string) array_shift($lines), ',', '"', ''));
        if ($header !== array_map('mb_strtolower', self::HEADERS)) {
            throw new StockRefused('The file does not have the template\'s columns: '.implode(', ', self::HEADERS).'.');
        }
        $lines = array_values(array_filter($lines, fn ($l) => trim($l, " ,\t") !== ''));
        if (count($lines) > self::MAX_ROWS) {
            throw new StockRefused('The file has more than '.self::MAX_ROWS.' rows; split it into smaller files.');
        }

        $key = fn ($s) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $s)));
        // every academy id per name: two active academies can share a name
        $allAcademies = DB::table('academy')->where('status', 1)->orderBy('id')->get(['academy_id', 'academy'])->unique('academy_id')
            ->groupBy(fn ($a) => $key($a->academy))->map(fn ($g) => $g->pluck('academy_id')->map(fn ($v) => (int) $v)->values()->all());
        $types = DB::table('asset_type')->where('status', 1)->orderBy('asset_type_id')->get(['asset_type_id', 'asset_type'])
            ->mapWithKeys(fn ($t) => [$key($t->asset_type) => (int) $t->asset_type_id]);
        $assets = DB::table('asset')->where('status', 1)->orderBy('asset_id')->get(['asset_id', 'asset_type_id', 'asset_name'])
            ->mapWithKeys(fn ($a) => [$a->asset_type_id.'|'.$key($a->asset_name) => (int) $a->asset_id]);

        $rows = [];
        foreach ($lines as $i => $line) {
            $c = array_pad(array_map(fn ($v) => trim((string) $v), str_getcsv($line, ',', '"', '')), 7, '');
            $row = ['line' => $i + 2, 'academy' => $c[0], 'type' => $c[1], 'asset' => $c[2], 'quantity' => $c[3], 'cost' => $c[4] === '' ? '0' : $c[4],
                'room' => $c[5], 'remarks' => $c[6], 'academy_id' => null, 'asset_type_id' => null, 'asset_id' => null, 'error' => null];
            $named = $allAcademies[$key($c[0])] ?? [];
            $mine = $academies === null ? $named : array_values(array_intersect($named, $academies));
            $row['academy_id'] = count($mine) === 1 ? $mine[0] : (count($named) === 1 ? $named[0] : null);
            $row['asset_type_id'] = $types[$key($c[1])] ?? null;
            $row['asset_id'] = $row['asset_type_id'] ? ($assets[$row['asset_type_id'].'|'.$key($c[2])] ?? null) : null;
            $row['error'] = match (true) {
                $named === [] => 'No academy "'.$c[0].'".',
                $row['academy_id'] === null && count($mine) > 1 || $row['academy_id'] === null && $academies === null => '"'.$c[0].'" is the name of more than one academy; it cannot be told apart.',
                $row['academy_id'] === null => '"'.$c[0].'" is not one of your academies.',
                $academies !== null && ! in_array($row['academy_id'], $academies, true) => '"'.$c[0].'" is not one of your academies.',
                $row['asset_type_id'] === null => 'No active asset type "'.$c[1].'".',
                $row['asset_id'] === null => 'No active asset "'.$c[2].'" in '.$c[1].'.',
                preg_match('/^\d+(\.\d{1,2})?$/', $c[3]) !== 1 || (float) $c[3] <= 0 || (float) $c[3] > self::MAX_QUANTITY => 'Quantity must be a number above zero and below 10,000,000 (up to 2 decimals).',
                preg_match('/^\d+(\.\d{1,2})?$/', $row['cost']) !== 1 || (float) $row['cost'] > self::MAX_QUANTITY => 'Cost must be a number below 10,000,000.',
                Validator::make(['t' => $c[5].' '.$c[6]], ['t' => ['max:300', new StorableText]])->fails() || mb_strlen($c[6]) > 111 || mb_strlen($c[5]) > 225
                    => 'Room or remarks too long or with characters that cannot be stored.',
                default => null,
            };
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The rows without an error, as receipts (one transaction for the whole file).
     *
     * @param  list<array<string, mixed>>  $rows  from parse()
     */
    public function save(array $rows, ?string $date, int $by): int
    {
        $good = array_values(array_filter($rows, fn ($r) => $r['error'] === null));
        $this->stock->receiveMany(collect($good)->groupBy('academy_id')->map(fn ($lines) => $lines->map(fn ($r) => ['asset_type_id' => $r['asset_type_id'],
            'asset_id' => $r['asset_id'], 'quantity' => $r['quantity'], 'cost' => $r['cost'], 'remarks' => $r['remarks'], 'room' => $r['room']])->all())->all(), $date, $by);

        return count($good);
    }
}
