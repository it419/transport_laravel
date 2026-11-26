<?php

namespace App\Livewire\Notification;

use App\Queries\Notification\NotificationQuery;
use App\Services\Notification\Notifications;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Notices to roles (CI3 Notification::notification + notification_listing + change_status + delete_row; NT1, NT6). */
#[Layout('layouts.app')]
#[Title('Notifications')]
class NotificationList extends Component
{
    use WithPagination;

    #[Url]
    public ?int $role = null;

    #[Url]
    public string $search = '';

    /** The notice the open confirm dialog acts on; set only by confirmToggle() / confirmDelete() after their checks. */
    #[Locked]
    public ?int $pendingId = null;

    public function mount(): void
    {
        Gate::authorize('menu', 'notification');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function confirmToggle(int $id, NotificationQuery $query): void
    {
        Gate::authorize('menu', 'change_notificaton_status');
        $query->find($id) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'notification-toggle');
    }

    /** CI3's change_status, but only on a notice (CI3 changed any table named in the URL). */
    public function toggle(Notifications $notifications): void
    {
        Gate::authorize('menu', 'change_notificaton_status');
        try {
            $status = $notifications->toggle($this->pendingId ?? abort(404));
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: $status === 1 ? 'Notice switched on: staff of the role see it again.' : 'Notice switched off: staff no longer see it.', tone: 'success');
    }

    public function confirmDelete(int $id, NotificationQuery $query): void
    {
        Gate::authorize('menu', 'delete_notification');
        $query->find($id) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'notification-delete');
    }

    /** CI3's delete_row, but only a notice (CI3 deleted from any table named in the form). */
    public function delete(Notifications $notifications): void
    {
        Gate::authorize('menu', 'delete_notification');
        try {
            $notifications->delete($this->pendingId ?? abort(404));
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Notice deleted.', tone: 'success');
    }

    public function render(NotificationQuery $query)
    {
        Gate::authorize('menu', 'notification');
        $roles = $query->roles();
        $role = $this->role !== null && isset($roles[$this->role]) ? $this->role : null;

        return view('livewire.notification.notification-list', [
            'rows' => $query->listing($role, $this->search)->paginate(NotificationQuery::PER_PAGE),
            'roles' => $roles,
            'pending' => $this->pendingId ? $query->find($this->pendingId) : null,
            'filtered' => $role !== null || trim($this->search) !== '',
            'canAdd' => Gate::allows('menu', 'add_notification'),
            'canEdit' => Gate::allows('menu', 'edit_notification'),
            'canToggle' => Gate::allows('menu', 'change_notificaton_status'),
            'canDelete' => Gate::allows('menu', 'delete_notification'),
            'canSeen' => Gate::allows('menu', 'viewed_notification'),
        ]);
    }
}
