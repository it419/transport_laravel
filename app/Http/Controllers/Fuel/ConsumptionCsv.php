<?php

namespace App\Http\Controllers\Fuel;

use App\Auth\StaffAcademies;
use App\Livewire\Fuel\Consumption;
use App\Queries\Fuel\FuelQuery;
use App\Queries\Maps\RouteQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/** Monthly consumption as CSV (decision FM7): the page's table for one financial year, formula-safe. */
class ConsumptionCsv
{
    public function __invoke(Request $request, FuelQuery $query)
    {
        Gate::authorize('menu', 'issue_fuel');
        $allowed = StaffAcademies::of($request->user());
        $years = $query->years($allowed);
        $asked = is_string($request->query('year')) && ctype_digit($request->query('year')) ? (int) $request->query('year') : null;
        $year = in_array($asked, $years, true) ? $asked : (int) Carbon::parse(RouteQuery::yearStart())->year;
        $report = $query->consumption($allowed, $year);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, ['Kind', 'Name', ...array_map(fn ($m) => Carbon::createFromFormat('!Y-m', $m)->format('M Y'), $report['months']), 'Total']);
            foreach ($report['rows'] as $row) {
                fputcsv($out, array_map(CsvCell::safe(...), [$row['kind'], $row['name'],
                    ...array_map(fn ($m) => Consumption::amount($row['by_month'][$m] ?? null), $report['months']), Consumption::amount($row['total'])]));
            }
            fclose($out);
        }, 'fuel-consumption-'.$year.'-'.($year + 1).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
