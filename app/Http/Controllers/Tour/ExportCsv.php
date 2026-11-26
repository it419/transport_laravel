<?php

namespace App\Http\Controllers\Tour;

use App\Queries\Tour\TourQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Tours as CSV (CI3 Specialtour::csv_download): CI3's 19 columns, the list's filters, newest entered first, and,
 * unlike CI3, only the staff member's academies (ST5). Formula-safe cells.
 */
class ExportCsv
{
    public function __invoke(Request $request, TourQuery $query)
    {
        Gate::authorize('menu', 'tour');
        [$allowed, $filters] = ExportFilters::from($request, $query);
        $rows = $query->exportRows($allowed, $filters['academy'], $filters['year'], $filters['month'], $filters['approval']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, TourQuery::EXPORT_HEADERS);
            foreach ($rows as $i => $row) {
                fputcsv($out, array_map(CsvCell::safe(...), [$i + 1, ...$row]));
            }
            fclose($out);
        }, 'tour-report-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
