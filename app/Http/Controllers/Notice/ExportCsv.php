<?php

namespace App\Http\Controllers\Notice;

use App\Auth\StaffAcademies;
use App\Livewire\Notice\NoticeList;
use App\Queries\Notice\NoticeQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The notice list as CSV with the page's filters (decision IN6), formula-safe. */
class ExportCsv
{
    public function __invoke(Request $request, NoticeQuery $query)
    {
        Gate::authorize('menu', 'issuenotice');
        $allowed = StaffAcademies::of($request->user());
        $rows = $query->listing($allowed, NoticeList::filters($request->query(), $query, $allowed));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, ['Notice', 'Issued on', 'Staff or vendor', 'Issued to', 'Username or PAN', 'Academies', 'Notice type', 'Description']);
            foreach ($rows->cursor() as $r) {
                fputcsv($out, array_map(CsvCell::safe(...), [$r->notice_id, $r->added_date > '1000-01-01' ? $r->added_date : '', $r->staff_type,
                    $r->person_name, $r->person_detail, $r->academy_names, NoticeQuery::TYPES[$r->notice_type] ?? $r->notice_type, $r->description]));
            }
            fclose($out);
        }, 'notices-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
