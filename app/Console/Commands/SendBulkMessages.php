<?php

namespace App\Console\Commands;

use App\Services\Notification\BulkMessages;
use Illuminate\Console\Command;

/**
 * The background bulk sender (decision NT5): every minute (routes/console.php) it sends the waiting numbers of every
 * bulk WhatsApp batch, 25 at a time, as the status page does, so a batch finishes even when nobody keeps that page
 * open. It stops a batch for this run when UltraMsg's queue is full, the page is sending it right now, or the document
 * cannot be reached, and stops the run after about 50 seconds so the next minute's run can take over.
 *
 *   php artisan notification:send-bulk
 */
class SendBulkMessages extends Command
{
    protected $signature = 'notification:send-bulk {--seconds=50 : Stop starting new ticks after this long}';

    protected $description = 'Send the waiting numbers of bulk WhatsApp batches (run every minute by the scheduler)';

    public function handle(BulkMessages $bulk): int
    {
        $until = microtime(true) + max(1, (int) $this->option('seconds'));
        foreach ($bulk->unfinished() as $batch) {
            do {
                $tick = $bulk->tick($batch);
                $stop = $tick['done'] || $tick['waiting'] || $tick['busy'] || $tick['unreachable'];
            } while (! $stop && microtime(true) < $until);
            $this->line("Batch {$batch}: {$tick['sent']} sent, {$tick['failed']} failed, {$tick['pending']} waiting".($tick['waiting'] ? ' (UltraMsg busy)' : '').($tick['unreachable'] ? ' (document not reachable)' : ''));
            if (microtime(true) >= $until) {
                break;
            }
        }

        return self::SUCCESS;
    }
}
