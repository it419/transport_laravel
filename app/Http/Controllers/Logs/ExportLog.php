<?php

namespace App\Http\Controllers\Logs;

use App\Auth\StaffAcademies;
use App\Livewire\Logs\LogList;
use App\Queries\Logs\LogQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * A log as CSV with the filters on screen (decision LG5): same query as the page, streamed, formula-safe, UTF-8 BOM;
 * limited to the staff member's academies as the page is (H7, rules in LogQuery).
 */
class ExportLog
{
    private const HEADERS = [
        'vehicles' => ['#', 'Vehicle', 'Change', 'Changed to', 'When', 'Recorded by'],
        'staff' => ['#', 'Staff', 'As', 'Change', 'From', 'To', 'When'],
        'stoppages' => ['#', 'Vehicle', 'Stoppage', 'When'],
        'discontinued' => ['#', 'Vehicle', 'Kind', 'Academy', 'Driver unassigned', 'Conductor unassigned', 'Vendor unassigned', 'Date', 'Remarks', 'Recorded by'],
    ];

    public function __invoke(string $kind, Request $request, LogQuery $logs)
    {
        abort_unless(isset(LogList::KINDS[$kind]), 404);
        Gate::authorize('menu', [LogList::KINDS[$kind]['slug'], LogList::GROUP]);

        $int = fn (string $key) => is_string($request->query($key)) && ctype_digit($request->query($key)) ? (int) $request->query($key) : null;
        $date = fn (string $key) => is_string($d = $request->query($key)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1
            && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)) ? $d : null;
        $filters = [
            'type' => $int('type'), 'vehicle' => $int('vehicle'), 'staff' => $int('staff'), 'stoppage' => $int('stoppage'), 'by' => $int('by'),
            'show' => in_array($request->query('show'), ['sold', 'both'], true) ? $request->query('show') : 'discontinue',
            'from' => $date('from'), 'to' => $date('to'), 'q' => is_string($request->query('q')) ? $request->query('q') : '',
        ];
        [$query, $shape] = LogList::query($kind, $filters, $logs, StaffAcademies::of($request->user()));

        return response()->streamDownload(function () use ($kind, $query, $shape) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // Excel reads UTF-8
            fputcsv($out, self::HEADERS[$kind]);
            $i = 0;
            foreach ($query instanceof Collection ? $query : $query->cursor() as $row) {
                $r = $shape($row);
                fputcsv($out, [++$i, ...array_map(CsvCell::safe(...), match ($kind) {
                    'vehicles' => [$r->rc_number, $r->type_label, $r->value, $r->added_date, $r->by],
                    'staff' => [$r->staff_name, $r->as, $r->type_label, $r->old, $r->new, $r->added_date],
                    'stoppages' => [$r->rc_number, $r->stoppage_name, $r->added_date],
                    'discontinued' => [$r->rc_number, $r->kind_label, $r->academy, $r->driver, $r->conductor, $r->vendor, $r->date ?? $r->date_typed, trim((string) $r->remarks), $r->by],
                })]);
            }
            fclose($out);
        }, str_replace('_', '-', LogList::KINDS[$kind]['slug']).'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
