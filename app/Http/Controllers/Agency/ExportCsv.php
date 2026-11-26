<?php

namespace App\Http\Controllers\Agency;

use App\Livewire\Agency\AgencyList;
use App\Queries\Agency\AgencyQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** CI3's download_agency: its 16 columns, the list's type and approval filters, formula-safe (CI3 put the URL values into SQL and checked no permission). */
class ExportCsv
{
    public const HEADERS = ['Sr. No.', 'Agency Type', 'Agency Name', 'GST Number', 'Mobile Number', 'PAN No', 'Address', 'Bank Name', 'Branch Name',
        'Account Number', 'IFSC Code', 'Any Relative Working', 'Yes Any Relative Working', 'Any Child Studying', 'Yes Any Child Studying', 'Agency Approval Status'];

    public function __invoke(Request $request, AgencyQuery $query)
    {
        Gate::authorize('menu', ['agency', AgencyList::GROUP]);
        $filters = AgencyList::filters($request->query(), $query);
        $rows = $query->exportRows($filters['type'], $filters['approval']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::HEADERS);
            foreach ($rows as $i => $row) {
                fputcsv($out, [$i + 1, ...array_map(CsvCell::safe(...), $row)]);
            }
            fclose($out);
        }, 'agency-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
