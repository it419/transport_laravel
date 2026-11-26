<?php

namespace App\Http\Controllers\Tour;

use App\Auth\StaffAcademies;
use App\Livewire\Tour\TourList;
use App\Queries\Tour\TourQuery;
use Illuminate\Http\Request;

/** The list's filters read from an export link, with values the user cannot use dropped (as on the list). */
final class ExportFilters
{
    /** @return array{0: list<int>|null, 1: array{academy: ?int, year: ?int, month: ?int, approval: string}} */
    public static function from(Request $request, TourQuery $query): array
    {
        $approval = is_string($request->query('approval')) ? $request->query('approval') : '';
        $int = fn (string $key) => is_string($request->query($key)) && ctype_digit($request->query($key)) && strlen($request->query($key)) <= 9 ? (int) $request->query($key) : null;
        $allowed = StaffAcademies::of($request->user());

        return [$allowed, TourList::filters($allowed, $query->academyOptions($allowed), $int('academy'), $int('year'), $int('month'), $approval, $query->yearOptions())];
    }
}
