<?php

namespace App\Http\Controllers\Documents;

use App\Auth\StaffAcademies;
use App\Livewire\Documents\DocumentPage;
use App\Queries\Documents\DocumentQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The papers' status as CSV (CI3 Document::csv_download, same columns), for the category on screen (DM9), with only
 * the vehicles of the user's academies (admins: all; H7).
 */
class ExportDocuments
{
    public function __invoke(Request $request, DocumentQuery $query)
    {
        Gate::authorize('menu', ['csv_download', DocumentPage::GROUP]);
        $category = is_string($request->query('category')) && ctype_digit($request->query('category')) ? (int) $request->query('category') : null;
        $rows = $query->exportRows($category, StaffAcademies::of($request->user()));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // Excel reads UTF-8
            fputcsv($out, ['SRNO', 'RC Number', 'Zone', 'Academy', 'Vehicle Sub Type', 'RC Document Status', 'Permit Upto', 'Permit Document Status', 'Fitness Upto', 'Fitness Document Status', 'Created Date']);
            foreach (array_values($rows) as $i => $r) {
                fputcsv($out, [$i + 1, ...array_map(CsvCell::safe(...), [
                    $r->rc_number ?? 'NA', $r->zone_name, $r->academy, $r->category_name ?? 'NA',
                    DocumentQuery::statusLabel($r->rc_document), $r->permit_valid_upto, DocumentQuery::statusLabel($r->permit_document),
                    $r->fit_up_to, DocumentQuery::statusLabel($r->fitness_document), $r->added_date,
                ])]);
            }
            fclose($out);
        }, 'document_report_'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
