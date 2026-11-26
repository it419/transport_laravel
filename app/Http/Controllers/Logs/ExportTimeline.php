<?php

namespace App\Http\Controllers\Logs;

use App\Auth\StaffAcademies;
use App\Livewire\Logs\LogList;
use App\Queries\Logs\VehicleTimelineQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** A vehicle's timeline as CSV, with the kind and dates on screen (decision LG5); only a vehicle of the staff member's academies (H7). */
class ExportTimeline
{
    public function __invoke(int $vehicle, Request $request, VehicleTimelineQuery $timeline)
    {
        Gate::authorize('menu', ['vehicle_log', LogList::GROUP]);
        $row = $timeline->vehicle($vehicle, StaffAcademies::of($request->user())) ?? abort(404);

        $date = fn (string $key) => is_string($d = $request->query($key)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1
            && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)) ? $d : null;
        $allowed = VehicleTimelineQuery::allowedKinds();
        $kind = is_string($k = $request->query('kind')) && isset($allowed[$k]) ? $k : null;
        $events = $timeline->events($vehicle, $date('from'), $date('to'), $kind, array_keys($allowed));

        return response()->streamDownload(function () use ($events) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // Excel reads UTF-8
            fputcsv($out, ['When', 'Kind', 'Entry', 'Detail', 'Recorded by']);
            foreach ($events as $e) {
                fputcsv($out, array_map(CsvCell::safe(...), [$e->at, VehicleTimelineQuery::KINDS[$e->kind], $e->title, $e->detail, $e->by]));
            }
            fclose($out);
        }, 'history-'.preg_replace('/[^A-Za-z0-9]/', '', (string) $row->rc_number).'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
