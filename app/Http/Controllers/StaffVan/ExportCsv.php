<?php

namespace App\Http\Controllers\StaffVan;

use App\Auth\StaffAcademies;
use App\Livewire\StaffVan\StaffVanList;
use App\Queries\StaffVan\StaffVanQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** CI3's staffvan_csv: its 13 columns, the list's filters, the user's academies, formula-safe (CI3 put the filters into SQL). */
class ExportCsv
{
    public function __invoke(Request $request, StaffVanQuery $query)
    {
        Gate::authorize('menu', 'staffvan');
        $allowed = StaffAcademies::of($request->user());
        $filters = StaffVanList::filters($request->query(), $query, $allowed);
        $rows = $query->exportRows($allowed, $filters['academy'], $filters['vehicle']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, ['Sr No.', ...StaffVanQuery::CSV_HEADERS]);
            foreach ($rows as $i => $row) {
                fputcsv($out, [$i + 1, ...array_map(CsvCell::safe(...), $row)]);
            }
            fclose($out);
        }, 'staffvan-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
