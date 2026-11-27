<?php

namespace App\Http\Controllers\Vendor;

use App\Auth\StaffAcademies;
use App\Livewire\Vendor\VendorList;
use App\Queries\Vendor\VendorQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** CI3's download_vendor: its 13 columns, every vendor of the user's academies, the academy and approval filters; formula-safe. */
class ExportCsv
{
    public const HEADERS = ['Sr No', 'Zone Name', 'Academy Name', 'Vendor Name', 'PAN No', 'GST No.', 'Mobile No', 'Bank Name', 'Branchname', 'Account No.', 'IFSC Code', 'Address', 'Status'];

    public function __invoke(Request $request, VendorQuery $query)
    {
        Gate::authorize('menu', ['download_vendor', VendorList::GROUP]);
        $allowed = StaffAcademies::of($request->user());
        $filters = VendorList::filters($request->query(), $query, $allowed);
        $rows = $query->exportRows($allowed, $filters['academy'], $filters['approval']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::HEADERS);
            foreach ($rows as $i => $row) {
                // GST and account keep CI3's leading apostrophe (text in spreadsheets); the rest is made formula-safe.
                fputcsv($out, [$i + 1, ...array_map(fn ($cell) => str_starts_with((string) $cell, "'") ? $cell : CsvCell::safe($cell), $row)]);
            }
            fclose($out);
        }, 'vendor-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
