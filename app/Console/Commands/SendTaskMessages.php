<?php

namespace App\Console\Commands;

use App\Services\Task\TaskMessages;
use Illuminate\Console\Command;

/**
 * The background sender of Tasks Management's WhatsApp messages (decision TK1): every minute (routes/console.php) it
 * sends what is waiting, two seconds apart as CI3 did, for up to about 50 seconds so the next run can take over.
 *
 *   php artisan task:send-messages
 */
class SendTaskMessages extends Command
{
    protected $signature = 'task:send-messages {--seconds=50 : Stop starting new messages after this long}';

    protected $description = 'Send the waiting Tasks Management WhatsApp messages (run every minute by the scheduler)';

    public function handle(TaskMessages $messages): int
    {
        $result = $messages->sendWaiting(max(1, (int) $this->option('seconds')));
        $this->line($result['busy'] ? 'Another sender is running.' : "{$result['sent']} sent, {$result['failed']} failed, {$messages->waitingCount()} waiting");

        return self::SUCCESS;
    }
}
