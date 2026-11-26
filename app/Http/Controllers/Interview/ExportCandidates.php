<?php

namespace App\Http\Controllers\Interview;

use App\Queries\Interview\InterviewCandidateQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** CSV download, same columns as CI3 Interview::csv_download (L260-317); the role filter now applies (D4). */
class ExportCandidates
{
    public function __invoke(Request $request, InterviewCandidateQuery $query)
    {
        Gate::authorize('menu', 'interview');

        $role = $request->query('role');
        $search = $request->query('q');
        $roleId = is_string($role) && ctype_digit($role) ? (int) $role : null;
        $rows = $query->exportRows($roleId, is_string($search) ? $search : '');

        if ($rows->isEmpty()) {
            return redirect()->route('interview.index')->with('toast', ['message' => 'No result found.', 'tone' => 'warning']);
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // so Excel reads the file as UTF-8 (Gurmukhi and Devanagari names)
            fputcsv($out, ['SRNO', 'Name', 'Role', 'Mobile No', 'Qualification', 'Experience', 'Prev Salary']);
            foreach ($rows->values() as $i => $row) {
                fputcsv($out, [$i + 1, ...array_map(CsvCell::safe(...), [$row->name, (string) $row->role_name, $row->mobile_no, $row->qualification, $row->experience, $row->prev_salary])]);
            }
            fclose($out);
        }, 'interview'.time().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
