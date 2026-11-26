<?php

namespace App\Http\Controllers\Fuel;

use App\Auth\StaffAcademies;
use App\Queries\Fuel\FuelQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The fuel issue voucher (CI3 Petrolstation::download_issue_fuel_voucher, decision FM5): CI3's fields on a print-ready
 * page (no PDF library is installed), issues only, the staff member's stations only.
 */
class Voucher
{
    public function __invoke(Request $request, int $entry, FuelQuery $query)
    {
        Gate::authorize('menu', 'issue_fuel');
        $row = $query->findEntry($entry, StaffAcademies::of($request->user())) ?? abort(404);
        abort_unless((string) $row->issue_type === '2', 404);

        return view('fuel.voucher', ['e' => $row]);
    }
}
