<?php

namespace App\Http\Controllers\Task;

use App\Livewire\Task\TaskPoints;
use App\Queries\Task\TaskQuery;
use App\Services\Task\TaskAccess;
use App\Support\CsvCell;
use Illuminate\Http\Request;

/** CI3's points CSV (built in the browser there): the list's 8 columns and filters; needs "points". */
class PointsCsv
{
    public function __invoke(Request $request, TaskQuery $query, TaskAccess $access)
    {
        abort_unless($access->allows($request->user(), 'points'), 403);
        $filters = TaskPoints::filters($request->query(), $query);
        $rows = $query->points($filters['staff'], $filters['role']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, ['Sr No', 'Staff', 'Total Tasks', 'Approved', 'Rejected', 'Not Done', 'Pending Approval', 'Points']);
            foreach ($rows as $i => $r) {
                fputcsv($out, [$i + 1, CsvCell::safe(trim((string) $r->username).' ('.($r->employee_id ?? 'N/A').')'),
                    (int) $r->total_tasks, (int) $r->approved_tasks, (int) $r->rejected_tasks, (int) $r->not_done_tasks, (int) $r->pending_tasks, (int) $r->total_points]);
            }
            fclose($out);
        }, 'task_points_'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
