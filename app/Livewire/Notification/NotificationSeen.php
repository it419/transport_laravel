<?php

namespace App\Livewire\Notification;

use App\Queries\Notification\NotificationQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Who has seen a notice and who has not yet (CI3 Notification::viewed_notification, which listed only those who had; NT1). */
#[Layout('layouts.app')]
class NotificationSeen extends Component
{
    #[Locked]
    public int $notificationId;

    public function mount(NotificationQuery $query, int $notification): void
    {
        Gate::authorize('menu', 'viewed_notification');
        $query->find($notification) ?? abort(404);
        $this->notificationId = $notification;
    }

    public function render(NotificationQuery $query)
    {
        Gate::authorize('menu', 'viewed_notification');
        $row = $query->find($this->notificationId) ?? abort(404);
        $seen = $query->seen($this->notificationId);
        $notSeen = $query->notSeen($this->notificationId);
        $audience = $query->audienceOf((int) $row->role_id)->pluck('staff_id')->all();

        return view('livewire.notification.notification-seen', [
            'row' => $row,
            'seen' => $seen,
            'notSeen' => $notSeen,
            'seenOfAudience' => $seen->whereIn('staff_id', $audience)->count(),
            'audience' => count($audience),
        ])->title('Who has seen it');
    }
}
