<?php

namespace App\Http\Controllers\Parking;

use App\Auth\StaffAcademies;
use App\Livewire\Parking\LocationList;
use App\Queries\Parking\LastParkingQuery;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A last-parking report's photo from the app's upload folder (CI3 gave a 20-minute presigned S3 link). Served through
 * the app so it follows the report's permission and academy limit (VP8); only plain image file names.
 */
class ShowReportPhoto
{
    public function __invoke(int $report, Request $request, LastParkingQuery $query, LegacyUploads $uploads)
    {
        abort_unless(Gate::allows('menu', ['last_parking_view', LocationList::GROUP]) || Gate::allows('menu', ['last_parking_list', LocationList::GROUP]), 403);

        $row = $query->find($report, StaffAcademies::of($request->user())) ?? abort(404);

        return $uploads->response(LastParkingQuery::PHOTOS, $row->photo, 'Parking '.$row->park_id) ?? abort(404);
    }
}
