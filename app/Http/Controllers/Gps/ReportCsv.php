<?php

namespace App\Http\Controllers\Gps;

use App\Livewire\Gps\Report;
use App\Services\Gps\GpsReport;
use App\Services\Gps\GpsScope;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The GPS Report as CSV (CI3 Livemap::gps_report_csv): CI3's 21 columns, the filters on screen, formula-safe, UTF-8 BOM. */
class ReportCsv
{
    public const HEADERS = ['Sr No', 'Vehicle No', 'Zone', 'Academy', 'Driver Name', 'Driver Mobile', 'Last Bill Date', 'Last Bill Work Type', 'Last Bill ID',
        'Vehicle Sub Type', 'IMEI (vehicle)', 'GPS Device', 'Device Disabled', 'Latitude', 'Longitude', 'Speed (km/h)', 'Device Time', 'Fix Time',
        'Last Position Received', 'Received Ago', 'Status'];

    public function __invoke(Request $request, GpsReport $report)
    {
        Gate::authorize('menu', 'gps_report');
        $int = fn (string $key) => is_string($request->query($key)) && ctype_digit($request->query($key)) ? (int) $request->query($key) : null;
        $filters = Report::filters($int('zone'), $int('academy'), $int('sub_type'), is_string($request->query('status')) ? $request->query('status') : '');
        $rows = array_filter($report->rows(GpsScope::for($request->user()), now()), fn (array $row) => Report::matches($row, $filters, true));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::HEADERS);
            $i = 0;
            foreach ($rows as $r) {
                $d = $r['device'];
                $imei = preg_replace('/[^A-Za-z0-9]/', '', $r['vehicle_imei']);
                fputcsv($out, [
                    ++$i,
                    ...array_map(CsvCell::safe(...), [
                        $r['rc_number'], $r['zone'], $r['academy'],
                        $r['driver_name'].($r['driver_active'] === false ? ' (discontinued)' : ''),
                        $r['driver_mobile'],
                        $r['last_bill'] ? date('d-m-Y', strtotime($r['last_bill']['date'])) : '',
                        $r['last_bill']['work_type'] ?? '',
                        $r['last_bill']['id'] ?? '',
                        $r['sub_type'],
                    ]),
                    // ="…" keeps a spreadsheet from showing a 15-digit IMEI as 3.56E+14 (CI3); only letters and digits go in.
                    $imei !== '' ? '="'.$imei.'"' : '',
                    ...array_map(CsvCell::safe(...), [
                        $d['name'] ?? '',
                        $d ? ($d['disabled'] ? 'Yes' : 'No') : '',
                        $d['latitude'] ?? '', $d['longitude'] ?? '', $d['speed'] ?? '',
                        $d['devicetime'] ?? '', $d['fixtime'] ?? '', $d['servertime'] ?? '', $d['ago'] ?? '',
                        GpsReport::STATUSES[$r['status']],
                    ]),
                ]);
            }
            fclose($out);
        }, 'gps-report-'.now()->format('Y-m-d_His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
