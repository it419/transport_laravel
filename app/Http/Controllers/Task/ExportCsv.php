<?php

namespace App\Http\Controllers\Task;

use App\Queries\Task\TaskQuery;
use App\Services\Task\TaskAccess;
use App\Support\CsvCell;
use Illuminate\Http\Request;

/** CI3's download_csv: its 10 columns, managers every task, others their own assignments (TK3); needs "task_management". */
class ExportCsv
{
    public const HEADERS = ['S.No', 'Task No', 'Assign To', 'Employee ID', 'Employee Name', 'Completion Status', 'Approval Status', 'Task Detail', 'Expiry Date/Time', 'Added Date'];

    public function __invoke(Request $request, TaskQuery $query, TaskAccess $access)
    {
        $user = $request->user();
        abort_unless($access->allows($user, 'task_management'), 403);
        $rows = $query->exportRows($access->isManager($user) ? null : (int) $user->getAuthIdentifier());

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::HEADERS);
            foreach ($rows as $row) {
                fputcsv($out, array_map(CsvCell::safe(...), $row));
            }
            fclose($out);
        }, 'tasks_'.now()->format('YmdHis').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
