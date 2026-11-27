<?php

namespace App\Livewire\Task;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Task\TaskQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Task\TaskAccess;
use App\Services\Task\TaskMessages;
use App\Services\Task\Tasks;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Add / edit a task (CI3 Task::create + edit). Adding: an inspector for their own CTS (role fixed, no role picker), or a
 * manager holding "create" for active staff of the chosen role (CI3 getStaffList2). Editing needs "edit_tasks" (TK4;
 * CI3 only hid the button). The file is stored in CI3's tasks folder and saved as CI3's URL (TK5).
 */
#[Layout('layouts.app')]
class TaskForm extends Component
{
    use ReauthorizesOnUpdate;

    use WithFileUploads;

    /** Each new task queues WhatsApp messages: at most this many tasks per person in 10 minutes. */
    public const SAVE_LIMIT = 30;

    /** CI3's task file types (gif|jpg|png|pdf), plus jpeg. */
    public const FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'gif'];

    #[Locked]
    public ?int $taskId = null;

    #[Locked]
    public bool $byInspector = false;

    /** The edited task's assignees and role: still accepted when no longer offered. */
    #[Locked]
    public array $currentStaff = [];

    #[Locked]
    public ?int $currentRole = null;

    #[Locked]
    public ?string $currentFile = null;

    #[Locked]
    public string $currentExpiry = '';

    public ?int $roleId = null;

    /** @var list<int|string> */
    public array $staffIds = [];

    public string $description = '';

    public string $expiry = '';

    /** @var TemporaryUploadedFile|null */
    public $attachment = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        $access = app(TaskAccess::class);
        $user = auth()->user();
        abort_unless($this->taskId === null ? $access->canAdd($user) : $access->allows($user, 'edit_tasks'), 403);
    }

    public function mount(TaskQuery $query, TaskAccess $access, ?int $task = null): void
    {
        $user = auth()->user();
        if ($task === null) {
            $this->authorizeAccess();
            $this->byInspector = $access->isInspector($user);

            return;
        }
        $this->taskId = $task;
        $this->authorizeAccess();
        $row = $query->find($task) ?? abort(404);
        abort_unless(self::mayEdit($access, $row), 403);
        $this->byInspector = $access->isInspector($user);
        $this->taskId = $task;
        $this->roleId = $this->currentRole = (int) $row->role_id ?: null;
        $this->staffIds = $this->currentStaff = DB::table('tasks_assign')->where('task_id', $task)->orderBy('id')
            ->pluck('staff_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        $this->description = (string) $row->description;
        $this->expiry = $this->currentExpiry = $row->expiry_date ? Carbon::parse($row->expiry_date)->format('Y-m-d\TH:i') : '';
        $this->currentFile = TaskMessages::fileName($row->attachment);
    }

    /**
     * Holders of "edit_tasks" edit any task, as CI3 (office interns hold it); an inspector only an inspector task they
     * created, for their own CTS (review of 2026-11-23).
     */
    private static function mayEdit(TaskAccess $access, object $task): bool
    {
        $user = auth()->user();

        return ! $access->isInspector($user)
            || ((int) $task->is_inspector_task === 1 && (int) $task->created_by === (int) $user->getAuthIdentifier());
    }

    public function updatedRoleId(): void
    {
        $offered = $this->staffChoices();
        $this->staffIds = array_values(array_filter($this->staffIds, fn ($id) => isset($offered[(int) $id])));
    }

    public function selectAll(): void
    {
        $this->staffIds = array_keys($this->staffChoices());
    }

    /** @return array<int, string> */
    private function roleChoices(): array
    {
        $roles = app(TaskQuery::class)->roleChoices();
        if ($this->currentRole !== null && ! isset($roles[$this->currentRole])) {
            $roles[$this->currentRole] = trim((string) DB::table('roles')->where('id', $this->currentRole)->value('role_name')).' (no longer offered)';
        }

        return $roles;
    }

    /** @return array<int, string> who the task may be given to now */
    private function staffChoices(): array
    {
        $query = app(TaskQuery::class);
        $choices = $this->byInspector
            ? $query->namedStaff(app(TaskAccess::class)->ctsOf((int) auth()->id()))
            : ($this->roleId ? $query->staffChoices((int) $this->roleId) : []);
        $missing = array_diff($this->currentStaff, array_keys($choices));
        if ($missing !== []) {
            foreach ($query->namedStaff($missing) + array_fill_keys($missing, null) as $id => $name) {
                $choices[$id] ??= trim(($name ?? 'Staff #'.$id).' (already assigned)');
            }
        }

        return $choices;
    }

    protected function rules(): array
    {
        // An open-ended task (the 3rd assignment) may stay open when edited (review of 2026-11-23).
        $mayStayOpen = $this->taskId !== null && $this->currentExpiry === '';
        $expiry = [$mayStayOpen ? 'nullable' : 'required', 'date_format:Y-m-d\TH:i'];
        if ($this->taskId === null || $this->expiry !== $this->currentExpiry) {
            $expiry[] = 'after:now'; // an edited task may keep an expiry that has passed
        }

        return [
            'roleId' => $this->byInspector ? ['nullable'] : ['required', 'integer', Rule::in(array_keys($this->roleChoices()))],
            'staffIds' => ['required', 'array', 'min:1'],
            'staffIds.*' => ['integer', 'distinct', Rule::in(array_keys($this->staffChoices()))],
            'description' => ['required', 'string', 'max:5000', new StorableText],
            'expiry' => $expiry,
            'attachment' => [$this->taskId === null ? 'required' : 'nullable', 'file', 'max:'.LegacyUploads::MAX_KB,
                'extensions:'.implode(',', self::FILE_TYPES), new AllowedDocument(extra: ['gif'])],
        ];
    }

    protected function messages(): array
    {
        return [
            'staffIds.required' => 'Choose at least one staff member.',
            'staffIds.*.in' => $this->byInspector ? 'Choose your own CTS staff.' : 'Choose staff of the chosen role.',
            'attachment.extensions' => 'Upload a PDF, JPG, PNG or GIF.',
            'expiry.after' => 'The expiry must be in the future.',
        ];
    }

    protected function validationAttributes(): array
    {
        return ['roleId' => 'role', 'staffIds' => 'staff', 'description' => 'task detail', 'attachment' => 'attachment'];
    }

    public function save(Tasks $tasks, TaskAccess $access, LegacyUploads $uploads)
    {
        $user = auth()->user();
        abort_unless($this->taskId === null ? $access->canAdd($user) : $access->allows($user, 'edit_tasks'), 403);
        if ($this->taskId !== null) {
            abort_unless(self::mayEdit($access, app(TaskQuery::class)->find($this->taskId) ?? abort(404)), 403);
        }
        $this->validate();

        if ($this->taskId === null) {
            // Counted before the work (hit, then compare): parallel saves cannot all pass the check first.
            if (RateLimiter::hit('task-save:'.$user->getAuthIdentifier(), 600) > self::SAVE_LIMIT) {
                $this->addError('description', 'Too many tasks added in a short time; wait a few minutes and save again.');

                return null;
            }
            // Save pressed twice: one task (and one round of WhatsApp) per form.
            if (! Cache::add('task-form-saved:'.$this->getId(), true, 300)) {
                return redirect()->route('task.index');
            }
        }

        $fields = [
            'role_id' => $this->byInspector ? 6 : (int) $this->roleId,
            'description' => trim($this->description),
            'expiry_date' => $this->expiry === '' ? null : str_replace('T', ' ', $this->expiry).':00',
        ];
        $staffIds = array_map('intval', $this->staffIds);
        $file = null;
        try {
            // Stored inside the try: a failed upload releases the double-press guard too (review of 2026-11-23).
            $file = $this->attachment ? $uploads->store($this->attachment, Tasks::FOLDER, extra: ['gif']) : null;
            if ($this->taskId === null) {
                $id = $tasks->create($fields, $staffIds, (int) $user->getAuthIdentifier(), $this->byInspector, (string) $file);
            } else {
                $tasks->update($id = $this->taskId, $fields, $staffIds, $file);
            }
        } catch (RecordNotFoundException) {
            $file && $uploads->delete(Tasks::FOLDER, $file);
            abort(404);
        } catch (Throwable $e) {
            $file && $uploads->delete(Tasks::FOLDER, $file); // nothing points at it
            Cache::forget('task-form-saved:'.$this->getId()); // the next press may try again

            throw $e;
        }

        return redirect()->route('task.show', $id)->with('toast', $this->taskId === null
            ? ['message' => 'Task added. The WhatsApp messages are sent in the background.', 'tone' => 'success']
            : ['message' => 'Task saved.', 'tone' => 'success']);
    }

    public function render()
    {
        return view('livewire.task.task-form', [
            'roles' => $this->byInspector ? [] : $this->roleChoices(),
            'staff' => $this->staffChoices(),
        ])->title($this->taskId ? 'Edit task' : 'Add task');
    }
}
