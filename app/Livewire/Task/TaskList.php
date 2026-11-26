<?php

namespace App\Livewire\Task;

use App\Queries\Task\TaskQuery;
use App\Services\Task\TaskAccess;
use App\Services\Task\TaskRefused;
use App\Services\Task\Tasks;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The task list (CI3 Task::index + tasks_list + delete + reassign_task_submit): managers every task, others their own
 * assignments, inspectors also their CTS's; filters "Created by" (TK3: everyone who has created a task) and task number;
 * reassign from a dialog (TK6), delete for admins after confirming.
 */
#[Layout('layouts.app')]
#[Title('Tasks')]
class TaskList extends Component
{
    use WithPagination;

    #[Url(as: 'by')]
    public ?int $createdBy = null;

    #[Url(as: 'no')]
    public string $taskNo = '';

    /** The task the open reassign / delete dialog acts on; set only by confirmReassign() / confirmDelete() after their checks. */
    #[Locked]
    public ?int $pendingId = null;

    public string $newExpiry = '';

    public function mount(TaskAccess $access): void
    {
        $this->scope($access);
    }

    /** @return list<int>|null */
    private function scope(TaskAccess $access): ?array
    {
        $scope = $access->listScope(auth()->user());
        abort_if($scope === false, 403);

        return $scope;
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['createdBy', 'taskNo'], true)) {
            $this->resetPage();
        }
    }

    public function confirmReassign(int $id, TaskQuery $query, TaskAccess $access): void
    {
        $task = $query->find($id) ?? abort(404);
        abort_unless($access->canReassign(auth()->user(), $task) && ! self::hasChild($id), 403);
        $this->pendingId = $id;
        $this->newExpiry = '';
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'task-reassign');
    }

    public function reassign(Tasks $tasks, TaskQuery $query, TaskAccess $access): void
    {
        $task = $query->find($this->pendingId ?? abort(404)) ?? abort(404);
        abort_unless($access->canReassign(auth()->user(), $task), 403);
        $final = (int) $task->reassign_generation + 1 >= TaskAccess::FINAL_GENERATION;
        if (! $final) {
            $this->validate(['newExpiry' => ['required', 'date_format:Y-m-d\TH:i', 'after:now']], [], ['newExpiry' => 'new expiry']);
        }
        try {
            $new = $tasks->reassign((int) $task->id, $final ? null : str_replace('T', ' ', $this->newExpiry).':00', (int) auth()->id());
        } catch (TaskRefused $e) {
            $this->dispatch('close-modal', 'task-reassign');
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingId = null;
        $this->dispatch('close-modal', 'task-reassign');
        $this->dispatch('toast', message: 'Task reassigned as '.DB::table('tasks')->where('id', $new)->value('task_no').'. WhatsApp messages are on their way.', tone: 'success');
    }

    public function confirmDelete(int $id, TaskQuery $query, TaskAccess $access): void
    {
        abort_unless($access->canDelete(auth()->user()), 403);
        $query->find($id) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'task-delete');
    }

    public function delete(Tasks $tasks, TaskAccess $access): void
    {
        abort_unless($access->canDelete(auth()->user()), 403);
        try {
            $tasks->delete($this->pendingId ?? abort(404));
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Task deleted.', tone: 'success');
    }

    private static function hasChild(int $id): bool
    {
        return DB::table('tasks')->where('parent_task_id', $id)->exists();
    }

    public function render(TaskQuery $query, TaskAccess $access)
    {
        $user = auth()->user();
        $scope = $this->scope($access);
        $creators = $query->creators();
        $createdBy = $this->createdBy !== null && isset($creators[$this->createdBy]) ? $this->createdBy : null;
        $rows = $query->listing($scope, $createdBy, $this->taskNo)->paginate(TaskQuery::PER_PAGE);
        $ids = collect($rows->items())->pluck('id')->unique()->values()->all();
        $children = $ids === [] ? [] : DB::table('tasks')->whereIn('parent_task_id', $ids)->pluck('parent_task_id')->map(fn ($v) => (int) $v)->flip()->all();
        $pending = $this->pendingId ? $query->find($this->pendingId) : null;

        return view('livewire.task.task-list', [
            'rows' => $rows,
            'managerView' => $scope === null,
            'assignees' => $scope === null ? $query->assigneesFor($ids) : [],
            'creators' => $creators,
            'canReassign' => fn (object $task) => ! isset($children[(int) $task->id]) && $access->canReassign($user, $task),
            'canEdit' => $access->allows($user, 'edit_tasks'),
            'canDelete' => $access->canDelete($user),
            'canAdd' => $access->canAdd($user),
            'canExport' => $access->allows($user, 'task_management'),
            'pending' => $pending,
            'pendingFinal' => $pending !== null && (int) $pending->reassign_generation + 1 >= TaskAccess::FINAL_GENERATION,
            'filtered' => $createdBy !== null || trim($this->taskNo) !== '',
        ]);
    }
}
