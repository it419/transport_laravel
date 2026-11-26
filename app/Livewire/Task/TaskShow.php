<?php

namespace App\Livewire\Task;

use App\Queries\Task\TaskQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Task\TaskAccess;
use App\Services\Task\TaskMessages;
use App\Services\Task\TaskRefused;
use App\Services\Task\Tasks;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * A task's page (CI3 Task::view / view_admin + mark_complete + complete + mark_approve + approve). Managers see every
 * assignment, others their own, inspectors also their CTS's; anyone else gets 404 (TK4; CI3 showed any task). Staff
 * complete their own assignment with a remark and proof before the expiry; managers (or the inspector who created an
 * inspector task) accept or reject a completed one with a remark. The task's WhatsApp messages are listed for those
 * who decide, with "Send now" and "Send again" (TK1).
 */
#[Layout('layouts.app')]
class TaskShow extends Component
{
    use WithFileUploads;

    /** CI3 complete(): gif|jpg|png|pdf|jpeg|mp4. */
    public const PROOF_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'mp4'];

    #[Locked]
    public int $taskId;

    /** The assignment the open decision dialog acts on, and the decision; set only by confirmDecision() after its checks. */
    #[Locked]
    public ?int $pendingAssign = null;

    #[Locked]
    public bool $pendingAccept = true;

    public string $remark = '';

    public string $completion = '';

    /** @var TemporaryUploadedFile|null */
    public $proof = null;

    public function mount(int $task): void
    {
        $this->taskId = $task;
        $this->visible();
    }

    /** @return array{0: object, 1: list<object>} the task and the assignments this user sees */
    private function visible(): array
    {
        $query = app(TaskQuery::class);
        $access = app(TaskAccess::class);
        abort_unless($access->mayOpen(auth()->user()), 403);
        $task = $query->find($this->taskId) ?? abort(404);
        $scope = $access->viewerIds(auth()->user());
        $rows = $query->assignments($this->taskId, $scope);
        abort_if($scope !== null && $rows === [], 404);

        return [$task, $rows];
    }

    /** @param list<object> $rows */
    private static function own(array $rows): ?object
    {
        return collect($rows)->first(fn ($r) => (int) $r->staff_id === (int) auth()->id());
    }

    private function mayHandleMessages(object $task): bool
    {
        return app(TaskAccess::class)->isManager(auth()->user()) || (int) $task->created_by === (int) auth()->id();
    }

    public function openComplete(TaskAccess $access): void
    {
        [$task, $rows] = $this->visible();
        $mine = self::own($rows) ?? abort(403);
        abort_unless($access->canComplete(auth()->user(), $task, $mine), 403);
        $this->reset('completion', 'proof');
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'task-complete');
    }

    public function complete(Tasks $tasks, TaskAccess $access, LegacyUploads $uploads): void
    {
        [$task, $rows] = $this->visible();
        $mine = self::own($rows) ?? abort(403);
        abort_unless($access->canComplete(auth()->user(), $task, $mine), 403);
        $video = $this->proof instanceof UploadedFile && strtolower($this->proof->getClientOriginalExtension()) === 'mp4';
        $this->validate([
            'completion' => ['required', 'string', 'max:5000', new StorableText],
            'proof' => ['required', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:'.implode(',', self::PROOF_TYPES),
                $video ? 'mimes:mp4' : new AllowedDocument(extra: ['gif'])],
        ], ['proof.extensions' => 'Upload a photo (JPG, PNG, GIF), a PDF or an MP4 video.', 'proof.mimes' => 'The video must be an MP4 file.'],
            ['completion' => 'remark', 'proof' => 'proof']);

        $file = $uploads->store($this->proof, Tasks::FOLDER, extra: ['gif', 'mp4']);
        try {
            $tasks->complete((int) $mine->id, trim($this->completion), $file);
        } catch (TaskRefused $e) {
            $uploads->delete(Tasks::FOLDER, $file);
            $this->dispatch('close-modal', 'task-complete');
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            $uploads->delete(Tasks::FOLDER, $file);
            abort(404);
        } catch (Throwable $e) {
            $uploads->delete(Tasks::FOLDER, $file); // nothing points at it (review of 2026-11-23)

            throw $e;
        }
        $this->reset('completion', 'proof');
        $this->dispatch('close-modal', 'task-complete');
        $this->dispatch('toast', message: 'Task marked as completed. It now waits to be accepted.', tone: 'success');
    }

    public function confirmDecision(int $assignment, bool $accept, TaskAccess $access): void
    {
        [$task, $rows] = $this->visible();
        $row = collect($rows)->firstWhere('id', $assignment) ?? abort(404);
        abort_unless($access->canDecide(auth()->user(), $task) && (int) $row->status === 1 && (int) $row->approval === 0, 403);
        $this->pendingAssign = $assignment;
        $this->pendingAccept = $accept;
        $this->remark = '';
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'task-decide');
    }

    public function decide(Tasks $tasks, TaskAccess $access): void
    {
        [$task, $rows] = $this->visible();
        collect($rows)->firstWhere('id', $this->pendingAssign ?? abort(404)) ?? abort(404);
        abort_unless($access->canDecide(auth()->user(), $task), 403);
        $this->validate(['remark' => ['required', 'string', 'max:2000', new StorableText]]);
        try {
            $tasks->decide((int) $this->pendingAssign, $this->pendingAccept, trim($this->remark), (int) auth()->id());
        } catch (TaskRefused $e) {
            $this->dispatch('close-modal', 'task-decide');
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $marked = $this->pendingAccept ? 'accepted' : 'rejected';
        $this->pendingAssign = null;
        $this->remark = '';
        $this->dispatch('close-modal', 'task-decide');
        $this->dispatch('toast', message: "Task marked as {$marked}. The staff member is told on WhatsApp.", tone: 'success');
    }

    /** Sends this task's waiting messages now (the page waits, two seconds between messages). */
    public function sendNow(TaskMessages $messages): void
    {
        [$task] = $this->visible();
        abort_unless($this->mayHandleMessages($task), 403);
        $this->toastResult($messages->sendWaiting(30, $this->taskId));
    }

    public function sendAgain(int $message, TaskMessages $messages): void
    {
        [$task] = $this->visible();
        abort_unless($this->mayHandleMessages($task), 403);
        abort_unless($messages->retry($message, $this->taskId), 404);
        $this->toastResult($messages->sendWaiting(10, $this->taskId));
    }

    /** @param array{sent: int, failed: int, busy: bool} $result */
    private function toastResult(array $result): void
    {
        $this->dispatch('toast', ...match (true) {
            $result['busy'] => ['message' => 'Messages are being sent in the background right now; they will appear here as they go.', 'tone' => 'info'],
            $result['failed'] > 0 => ['message' => "{$result['sent']} sent, {$result['failed']} not sent.", 'tone' => 'warning'],
            default => ['message' => "{$result['sent']} sent.", 'tone' => 'success'],
        });
    }

    public function render(TaskAccess $access, TaskMessages $messages)
    {
        [$task, $rows] = $this->visible();
        $user = auth()->user();
        $handlesMessages = $this->mayHandleMessages($task);
        $mine = self::own($rows);

        return view('livewire.task.task-show', [
            'task' => $task,
            'rows' => $rows,
            'mine' => $mine,
            'managerView' => $access->viewerIds($user) === null,
            'expired' => TaskAccess::expired($task->expiry_date),
            'canComplete' => $mine !== null && $access->canComplete($user, $task, $mine),
            'canDecide' => $access->canDecide($user, $task),
            'canEdit' => $access->allows($user, 'edit_tasks'),
            'messages' => $handlesMessages ? $messages->forTask($this->taskId) : null,
            'pending' => $this->pendingAssign ? collect($rows)->firstWhere('id', $this->pendingAssign) : null,
        ])->title('Task '.$task->task_no);
    }
}
