<?php

namespace App\Http\Controllers\Task;

use App\Livewire\Task\TaskPoints;
use App\Queries\Task\TaskQuery;
use App\Services\Task\TaskAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The two PDFs of CI3's points dialog, as print-ready pages (the browser saves them as PDF; no PDF library is installed):
 * "Task Performance Report" (all four lists) and, with ?only=rejected, "Rejected & Not Done Tasks Report" with an empty
 * "Reason" box under each task. Needs "points".
 */
class PointsReport
{
    public function __invoke(Request $request, int $staff, TaskQuery $query, TaskAccess $access)
    {
        abort_unless($access->allows($request->user(), 'points'), 403);
        abort_unless(DB::table('staff')->where('staff_id', $staff)->exists(), 404);
        $details = $query->details($staff);

        return view('task.points-report', [
            'details' => $details,
            'points' => TaskPoints::detailsPoints($details),
            'onlyRejected' => $request->query('only') === 'rejected',
            'name' => $details['username'] !== '' ? $details['username'] : (string) DB::table('staff')->where('staff_id', $staff)->value('username'),
        ]);
    }
}
