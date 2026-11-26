<?php

namespace App\Http\Controllers\Task;

use App\Queries\Task\TaskQuery;
use App\Services\Task\TaskAccess;
use App\Services\Task\TaskMessages;
use App\Services\Task\Tasks;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;

/**
 * A task's file, or one assignment's proof, from CI3's tasks folder (CI3 linked its public assets URL): only for those
 * who may see the task (managers, its assignees, their inspectors), only CI3's types (also GIF and MP4 proofs).
 */
class ShowFile
{
    public function __invoke(Request $request, int $task, TaskQuery $query, TaskAccess $access, LegacyUploads $uploads, ?int $assignment = null)
    {
        abort_unless($access->mayOpen($request->user()), 403);
        $row = $query->find($task) ?? abort(404);
        $scope = $access->viewerIds($request->user());
        $visible = $query->assignments($task, $scope);
        abort_if($scope !== null && $visible === [], 404);

        if ($assignment === null) {
            [$stored, $label] = [$row->attachment, 'Task '.$row->task_no];
        } else {
            $proof = collect($visible)->firstWhere('id', $assignment) ?? abort(404);
            [$stored, $label] = [$proof->attachment, 'Task '.$row->task_no.' proof'];
        }

        return $uploads->response(Tasks::FOLDER, TaskMessages::fileName($stored), $label, extra: ['gif', 'mp4']) ?? abort(404);
    }
}
