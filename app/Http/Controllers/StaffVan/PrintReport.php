<?php

namespace App\Http\Controllers\StaffVan;

use App\Auth\StaffAcademies;
use App\Livewire\StaffVan\StaffVanList;
use App\Queries\StaffVan\StaffVanQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * CI3's staffvan_pdf: "Staff Travel in Student Van" with its 8 columns, the list's filters and the user's academies, as a
 * print-ready A4 landscape page (the browser saves it as PDF) until a PDF library is installed (as Special Tour's report).
 */
class PrintReport
{
    public function __invoke(Request $request, StaffVanQuery $query)
    {
        Gate::authorize('menu', 'staffvan');
        $allowed = StaffAcademies::of($request->user());
        $filters = StaffVanList::filters($request->query(), $query, $allowed);

        $scope = array_filter([
            $filters['academy'] !== null ? $query->academyChoices($allowed)[$filters['academy']] : 'All academies',
            $filters['vehicle'] !== null ? $query->vehicleFilter()[$filters['vehicle']] : null,
        ]);
        // CSV columns: academy 0, staff type 1, name 2, vehicle 4, stoppage 9, distance 10, added 11
        $rows = array_map(fn (array $r) => [$r[0], $r[1], $r[2], $r[4], $r[9], $r[10], $r[11]], $query->exportRows($allowed, $filters['academy'], $filters['vehicle']));

        return view('staff-van.report', ['rows' => $rows, 'scope' => implode(' · ', $scope)]);
    }
}
