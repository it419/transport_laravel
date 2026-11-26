<?php

namespace App\Livewire\Notification;

use App\Support\Utf8mb4;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** Every bulk batch, newest first, with its counts (CI3 Notification::bulkmessage_log). Admins only. */
#[Layout('layouts.app')]
#[Title('Bulk message log')]
class BulkLog extends Component
{
    use AdminOnly, WithPagination;

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function render()
    {
        $this->authorizeAdmin();
        $rows = Utf8mb4::run(fn () => DB::table('whatsapp_bulk_message_logs as l')
            ->select(['l.*'])
            ->selectSub(fn ($q) => $q->from('whatsapp_bulk_message_queue as q')->whereColumn('q.batch_id', 'l.id')->where('q.status', 0)->selectRaw('COUNT(*)'), 'pending')
            ->orderByDesc('l.added_date')->orderByDesc('l.id')
            ->paginate(25));

        return view('livewire.notification.bulk-log', ['rows' => $rows]);
    }
}
