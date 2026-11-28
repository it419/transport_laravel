<?php

namespace App\Console\Commands;

use App\Services\Driver\DriverMessages;
use Illuminate\Console\Command;

/**
 * The background sender of Driver Management's WhatsApp to the academy principal (decision DR2): every minute
 * (routes/console.php) it sends what is waiting, two seconds apart, for up to about 50 seconds.
 *
 *   php artisan driver:send-messages
 */
class SendDriverMessages extends Command
{
    protected $signature = 'driver:send-messages {--seconds=50 : Stop starting new messages after this long}';

    protected $description = 'Send the waiting Driver Management WhatsApp messages (run every minute by the scheduler)';

    public function handle(DriverMessages $messages): int
    {
        $result = $messages->sendWaiting(max(1, (int) $this->option('seconds')));
        $this->line($result['busy'] ? 'Another sender is running.' : "{$result['sent']} sent, {$result['failed']} failed, {$messages->waitingCount()} waiting");

        return self::SUCCESS;
    }
}
