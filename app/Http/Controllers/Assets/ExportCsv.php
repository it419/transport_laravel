<?php

namespace App\Http\Controllers\Assets;

use App\Livewire\Assets\AssetAccess;
use App\Queries\Assets\AssetQuery;
use App\Services\Assets\StockImport;
use App\Support\CsvCell;
use Illuminate\Http\Request;

/**
 * CI3 Inventory's three CSVs (csv_asset_download, csv_download, csv_download2) with CI3's columns, for admin and the
 * "inventory" role (CI3's rule) holding the list's slug; stock and history only of the user's academies; formula-safe.
 * Also the import template (AS5).
 */
class ExportCsv
{
    public const ASSET_HEADERS = ['SRNO', 'Asset Type', 'Asset Unit', 'Asset Name', 'Created Date'];

    public const STOCK_HEADERS = ['SRNO', 'Academy', 'Asset Type', 'Asset Name', 'Asset Unit', 'Quantity', 'Cost', 'Created Date'];

    public const HISTORY_HEADERS = ['SRNO', 'Academy', 'Asset Type', 'Asset Name', 'Asset Unit', 'Quantity', 'Cost', 'Action', 'Opening', 'Value', 'Balance', 'Remarks', 'Added Date'];

    public function assets(Request $request, AssetQuery $query)
    {
        abort_unless(AssetAccess::mayExport('asset'), 403);

        return self::download('assets', self::ASSET_HEADERS, $query->assetCsvRows(self::int($request, 'type'), self::int($request, 'unit')));
    }

    public function stock(Request $request, AssetQuery $query)
    {
        abort_unless(AssetAccess::mayExport('asset_inventory'), 403);

        return self::download('asset-stock', self::STOCK_HEADERS,
            $query->stockCsvRows(AssetAccess::academies(), self::int($request, 'academy'), self::int($request, 'type'), self::int($request, 'unit')));
    }

    public function history(Request $request, AssetQuery $query)
    {
        abort_unless(AssetAccess::mayExport('asset_inventory'), 403);

        return self::download('asset-history', self::HISTORY_HEADERS,
            $query->historyCsvRows(AssetAccess::academies(), self::int($request, 'academy'), self::int($request, 'type'), self::int($request, 'asset')));
    }

    public function template()
    {
        AssetAccess::authorize('receive_asset');

        return self::download('asset-import-template', StockImport::HEADERS, [], numbered: false);
    }

    private static function int(Request $request, string $key): ?int
    {
        $v = $request->query($key);

        return is_string($v) && ctype_digit($v) ? (int) $v : null;
    }

    /** @param list<string> $headers @param list<list<string>> $rows */
    private static function download(string $name, array $headers, array $rows, bool $numbered = true)
    {
        return response()->streamDownload(function () use ($headers, $rows, $numbered) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, $headers);
            foreach ($rows as $i => $row) {
                $cells = array_map(fn ($cell) => CsvCell::safe($cell), $row);
                fputcsv($out, $numbered ? [$i + 1, ...$cells] : $cells);
            }
            fclose($out);
        }, $name.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
