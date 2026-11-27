<?php

namespace App\Livewire\Notification;

use App\Services\Notification\BulkMessages;
use App\Support\Utf8mb4;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * A bulk batch's progress (CI3 Notification::bulkmessage_status): while the page is open it polls, and each poll sends
 * the next 25 numbers, as CI3's page did; the every-minute sender carries on without it (NT5). Admins only.
 */
#[Layout('layouts.app')]
#[Title('Bulk message status')]
class BulkStatus extends Component
{
    use AdminOnly;

    #[Locked]
    public int $batchId;

    /** What the last poll found: '' sending, 'waiting' (WhatsApp busy), 'busy' (the background sender has it), 'unreachable'. */
    public string $note = '';

    public function mount(int $batch): void
    {
        $this->authorizeAdmin();
        DB::table('whatsapp_bulk_message_logs')->where('id', $batch)->exists() || abort(404);
        $this->batchId = $batch;
    }

    public function tick(BulkMessages $bulk): void
    {
        $this->authorizeAdmin();
        $r = $bulk->tick($this->batchId, BulkMessages::WEB_TICK_SECONDS);
        $this->note = $r['waiting'] ? 'waiting' : ($r['busy'] ? 'busy' : ($r['unreachable'] ? 'unreachable' : ''));
    }

    public function render()
    {
        $this->authorizeAdmin();
        $batch = Utf8mb4::run(fn () => DB::table('whatsapp_bulk_message_logs')->where('id', $this->batchId)->first()) ?? abort(404);
        $pending = DB::table('whatsapp_bulk_message_queue')->where('batch_id', $this->batchId)->where('status', 0)->count();

        return view('livewire.notification.bulk-status', [
            'batch' => $batch,
            'pending' => $pending,
            'done' => (int) $batch->sent_count + (int) $batch->failed_count,
            'failedNumbers' => DB::table('whatsapp_bulk_message_queue')->where('batch_id', $this->batchId)->where('status', 2)->orderBy('id')->limit(50)->pluck('send_to'),
        ]);
    }
}
