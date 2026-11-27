<?php

namespace App\Http\Controllers\Battery;

use App\Livewire\Battery\BatteryAccess;
use App\Livewire\Battery\BatteryList;
use App\Livewire\Battery\OldBatteries;
use App\Queries\Battery\BatteryQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;

/**
 * CI3 battery_csv_download (its columns, every active trust vehicle with its batteries), battery_pdf_download (a
 * print-ready "Battery list"; CI3's PDF checked nothing and listed every academy) and performa_pdf (one change's
 * voucher, BT2), plus the old batteries' CSV (BT4); all limited to the user's academies and formula-safe.
 */
class BatteryExports
{
    public const CSV_HEADERS = ['SRNO', 'Academy', 'RC Number', 'Vehicle Sub Type', 'Battery Modal', 'Battery Make', 'ODO Meter', 'Battery Serial Number',
        'Purchase Date', 'Added Date', 'Status'];

    public const PRINT_HEADERS = ['SRNO', 'Academy', 'Vehicle No', 'Battery Model', 'Battery Make', 'ODO Meter Reading', 'Battery Serial No', 'Date of Purchase', 'Added Date', 'Status'];

    public const OLD_HEADERS = ['SRNO', 'Academy', 'Vehicle No', 'Battery Model', 'Battery Make', 'Battery Serial No', 'Date of Purchase', 'Age (days)', 'Status'];

    public function csv(Request $request, BatteryQuery $query)
    {
        BatteryAccess::authorize('battery_csv_download');
        $academies = BatteryAccess::academies();
        $rows = $query->csvRows($academies, BatteryList::filters($request->query(), $query->academyChoices($academies)));

        return $this->download('battery-report-'.now()->format('Y-m-d').'.csv', self::CSV_HEADERS, $rows);
    }

    public function printList(Request $request, BatteryQuery $query)
    {
        BatteryAccess::authorize('battery');
        $academies = BatteryAccess::academies();
        $choices = $query->academyChoices($academies);
        $f = BatteryList::filters($request->query(), $choices);
        $rows = $query->list($academies, $f)->get()->map(fn ($b) => [
            $b->academy ?? 'NA', $b->rc_number, $b->battery_model ?? 'NA', $b->battery_make ?? 'NA', $b->odo_meter, $b->battery_serial_number,
            $b->purchase_date, $b->added_date, BatteryQuery::approvalLabel($b->battery_approval_status),
        ])->all();

        return view('battery.print-list', [
            'headers' => self::PRINT_HEADERS,
            'rows' => $rows,
            'scope' => $f['academy'] !== null ? $choices[$f['academy']] : ($academies === null ? 'Every academy' : 'All your academies'),
        ]);
    }

    public function voucher(int $log, BatteryQuery $query)
    {
        BatteryAccess::authorize('battery');
        $voucher = $query->voucher($log, BatteryAccess::academies()) ?? abort(404);
        $staff = $query->staffNames([$voucher['old']->created_by, $voucher['old']->old_created_by]);

        return view('battery.voucher', $voucher + ['staff' => $staff, 'approval' => BatteryQuery::approvalLabel($voucher['new']->battery_approval_status ?? null)]);
    }

    public function oldCsv(Request $request, BatteryQuery $query)
    {
        BatteryAccess::authorize('battery');
        $academies = BatteryAccess::academies();
        $band = is_string($request->query('band')) && isset(OldBatteries::BANDS[$request->query('band')]) ? $request->query('band') : '18m';
        $choices = $query->academyChoices($academies);
        $sent = $request->query('academy');
        $academy = is_string($sent) && ctype_digit($sent) && isset($choices[(int) $sent]) ? (int) $sent : null;
        $rows = $query->oldBatteries($academies, $band, $academy)->get()->map(fn ($b) => [
            $b->academy ?? 'NA', $b->rc_number, $b->battery_model ?? 'NA', $b->battery_make ?? 'NA', $b->battery_serial_number, $b->purchase_date ?: 'NA',
            $b->age_days ?? 'NA', BatteryQuery::approvalLabel($b->battery_approval_status),
        ])->all();

        return $this->download('old-batteries-'.$band.'-'.now()->format('Y-m-d').'.csv', self::OLD_HEADERS, $rows);
    }

    /** @param list<array<string|int, mixed>> $rows */
    private function download(string $name, array $headers, array $rows)
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, $headers);
            foreach (array_values($rows) as $i => $row) {
                fputcsv($out, [$i + 1, ...array_map(fn ($cell) => CsvCell::safe($cell), array_values($row))]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
