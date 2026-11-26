<?php

namespace App\Http\Controllers\Parking;

use App\Auth\StaffAcademies;
use App\Livewire\Parking\StatusPage;
use App\Queries\Parking\ParkingStatusQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;

/**
 * The parking status as CSV with the filters on screen (decision VP7: CI3's CSV differed from its screen), limited to
 * the staff member's academies like the screen (H7).
 */
class ExportStatus
{
    public function __invoke(Request $request, ParkingStatusQuery $query)
    {
        StatusPage::authorizeStatus();

        $category = is_string($request->query('category')) && ctype_digit($request->query('category')) ? (int) $request->query('category') : null;
        $status = is_string($request->query('status')) && array_key_exists($request->query('status'), ParkingStatusQuery::STATUSES) ? $request->query('status') : null;
        $search = is_string($request->query('q')) ? $request->query('q') : '';
        $rows = $query->rows($category, null, $status, $search, StaffAcademies::of($request->user()));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // Excel reads UTF-8
            fputcsv($out, ['Vehicle', 'Category', 'Academy', 'Status', 'Nearest parking place', 'Distance (m)', 'Vehicle latitude', 'Vehicle longitude', 'Place latitude', 'Place longitude', 'Last GPS address', 'Last GPS time']);
            foreach ($rows as $r) {
                fputcsv($out, array_map(CsvCell::safe(...), [
                    $r->rc_number, $r->category, $r->academy, ParkingStatusQuery::STATUSES[$r->status][0], $r->nearest?->location_name,
                    $r->metres === null ? null : (int) round($r->metres),
                    $r->position[0] ?? null, $r->position[1] ?? null, $r->nearest?->point[0] ?? null, $r->nearest?->point[1] ?? null,
                    $r->address, $r->gps_at,
                ]));
            }
            fclose($out);
        }, 'parking-status-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
