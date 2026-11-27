<?php

namespace App\Livewire\Task;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Services\Task\TaskAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Task types (CI3 Task::types + save_task_type + get_task_type + delete_task_type): a name and three point values, added
 * and edited in a dialog. Needs "types" (CI3 checked nothing). A type some task uses cannot be deleted (TK5; CI3 left
 * the tasks pointing at nothing). New tasks do not use types, as in CI3 today.
 */
#[Layout('layouts.app')]
#[Title('Task types')]
class TaskTypeList extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $pendingId = null;

    public string $name = '';

    public string $acceptedPoint = '';

    public string $rejectedPoint = '';

    public string $expiryPoint = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        $this->authorizeTypes(app(TaskAccess::class));
    }

    public function mount(TaskAccess $access): void
    {
        $this->authorizeAccess();
    }

    private function authorizeTypes(TaskAccess $access): void
    {
        abort_unless($access->allows(auth()->user(), 'types'), 403);
    }

    public function create(TaskAccess $access): void
    {
        $this->authorizeTypes($access);
        $this->reset('editingId', 'name', 'acceptedPoint', 'rejectedPoint', 'expiryPoint');
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'task-type');
    }

    public function edit(int $id, TaskAccess $access): void
    {
        $this->authorizeTypes($access);
        $type = DB::table('task_types')->where('id', $id)->first() ?? abort(404);
        $this->editingId = $id;
        $this->name = (string) $type->name;
        $this->acceptedPoint = (string) ($type->accepted_point ?? '');
        $this->rejectedPoint = (string) ($type->rejected_point ?? '');
        $this->expiryPoint = (string) ($type->expiry_point ?? '');
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'task-type');
    }

    public function save(TaskAccess $access): void
    {
        $this->authorizeTypes($access);
        $points = ['nullable', 'integer', 'between:-100000,100000'];
        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'acceptedPoint' => $points, 'rejectedPoint' => $points, 'expiryPoint' => $points,
        ], [], ['acceptedPoint' => 'accepted points', 'rejectedPoint' => 'rejected points', 'expiryPoint' => 'expiry points']);
        $row = [
            'name' => trim($this->name),
            'accepted_point' => $this->acceptedPoint === '' ? null : (int) $this->acceptedPoint,
            'rejected_point' => $this->rejectedPoint === '' ? null : (int) $this->rejectedPoint,
            'expiry_point' => $this->expiryPoint === '' ? null : (int) $this->expiryPoint,
        ];
        if ($this->editingId !== null) {
            abort_unless(DB::table('task_types')->where('id', $this->editingId)->exists(), 404);
            DB::table('task_types')->where('id', $this->editingId)->update($row);
        } else {
            DB::table('task_types')->insert($row); // utf8mb4 table: any text fits
        }
        $this->dispatch('close-modal', 'task-type');
        $this->dispatch('toast', message: $this->editingId ? 'Task type updated.' : 'Task type added.', tone: 'success');
        $this->reset('editingId', 'name', 'acceptedPoint', 'rejectedPoint', 'expiryPoint');
    }

    public function confirmDelete(int $id, TaskAccess $access): void
    {
        $this->authorizeTypes($access);
        DB::table('task_types')->where('id', $id)->exists() || abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'task-type-delete');
    }

    public function delete(TaskAccess $access): void
    {
        $this->authorizeTypes($access);
        $type = DB::table('task_types')->where('id', $this->pendingId ?? abort(404))->first() ?? abort(404);
        $uses = DB::table('tasks')->where('task_type_id', $type->id)->count();
        $this->pendingId = null;
        if ($uses > 0) {
            $this->dispatch('toast', message: "{$type->name} is used by {$uses} ".Str::plural('task', $uses).' and cannot be deleted.', tone: 'danger');

            return;
        }
        DB::table('task_types')->where('id', $type->id)->delete();
        $this->dispatch('toast', message: 'Task type deleted.', tone: 'success');
    }

    public function render()
    {
        return view('livewire.task.task-type-list', [
            'types' => DB::table('task_types as tt')->orderBy('tt.id')
                ->get(['tt.*', DB::raw('(SELECT COUNT(*) FROM tasks t WHERE t.task_type_id = tt.id) as uses')]),
            'pending' => $this->pendingId ? DB::table('task_types')->where('id', $this->pendingId)->first() : null,
        ]);
    }
}
