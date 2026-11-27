<?php

namespace App\Livewire\Notification;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Notification\NotificationQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Notification\Notifications;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Add / edit a notice to a role (CI3 Notification::add_notification + savenotification + updatenotification).
 * Adding needs `add_notification` (CI3's check was commented out, NT6), editing `edit_notification`.
 */
#[Layout('layouts.app')]
class NotificationForm extends Component
{
    use ReauthorizesOnUpdate;

    use WithFileUploads;

    #[Locked]
    public ?int $notificationId = null;

    #[Locked]
    public ?string $currentDocument = null;

    public ?int $roleId = null;

    public string $description = '';

    /** @var TemporaryUploadedFile|null */
    public $document = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', $this->notificationId === null ? 'add_notification' : 'edit_notification');
    }

    public function mount(NotificationQuery $query, ?int $notification = null): void
    {
        $this->notificationId = $notification;
        $this->authorizeAccess();
        if ($notification === null) {
            return;
        }
        $row = $query->find($notification) ?? abort(404);
        $this->roleId = (int) $row->role_id;
        $this->description = (string) $row->description;
        $this->currentDocument = trim((string) $row->notification_document) !== '' ? (string) $row->notification_document : null;
    }

    protected function rules(): array
    {
        return [
            'roleId' => ['required', 'integer', Rule::in(array_keys(app(NotificationQuery::class)->roles()))],
            // the legacy connection is utf8 (3 bytes): emoji would be saved as ???? (as in CI3), so they are refused
            'description' => ['required', 'string', 'max:5000', new StorableText],
            'document' => ['nullable', 'file', 'extensions:jpg,jpeg,png,pdf', 'max:'.LegacyUploads::MAX_KB, new AllowedDocument],
        ];
    }

    protected function messages(): array
    {
        return ['roleId.in' => 'Choose an active role.', 'document.extensions' => 'Upload a JPG, PNG or PDF.'];
    }

    protected function validationAttributes(): array
    {
        return ['roleId' => 'role'];
    }

    public function save(Notifications $notifications)
    {
        Gate::authorize('menu', $this->notificationId === null ? 'add_notification' : 'edit_notification');
        $this->validate();
        $description = trim($this->description);

        if ($this->notificationId !== null) {
            try {
                $notifications->update($this->notificationId, (int) $this->roleId, $description, $this->document);
            } catch (RecordNotFoundException) {
                abort(404);
            }

            return redirect()->route('notification.index')->with('toast', ['message' => 'Notice updated.', 'tone' => 'success']);
        }

        // Save pressed twice: one notice per form.
        if (! Cache::add('notification-form-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('notification.index');
        }
        try {
            $notifications->create((int) $this->roleId, $description, $this->document);
        } catch (\Throwable $e) {
            Cache::forget('notification-form-saved:'.$this->getId());

            throw $e;
        }

        return redirect()->route('notification.index')->with('toast', ['message' => 'Notice added: staff of the role see it on their dashboard.', 'tone' => 'success']);
    }

    public function render(NotificationQuery $query)
    {
        $roles = $query->roles();
        $role = $this->roleId !== null && isset($roles[$this->roleId]) ? $this->roleId : null;

        return view('livewire.notification.notification-form', [
            'roles' => $roles,
            'audience' => $role !== null ? $query->audienceOf($role)->count() : null,
            'roleName' => $role !== null ? $roles[$role] : null,
            'recent' => $role !== null ? $query->listing($role)->where('n.notification_id', '<>', $this->notificationId ?? 0)->limit(5)->get() : collect(),
        ])->title($this->notificationId ? 'Edit notification' : 'Add notification');
    }
}
