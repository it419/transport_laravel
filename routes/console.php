<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Notification Management: bulk WhatsApp batches keep sending when nobody keeps the status page open (decision NT5).
// Needs the server to run `php artisan schedule:run` every minute (Windows Task Scheduler), see docs/migration/local-setup.md.
Schedule::command('notification:send-bulk')->everyMinute()->withoutOverlapping(10);

// Tasks Management: the WhatsApp messages queued when tasks are added, decided or reassigned (decision TK1).
Schedule::command('task:send-messages')->everyMinute()->withoutOverlapping(10);

// Driver Management: the principal's WhatsApp queued when a contract driver is assigned (decision DR2).
Schedule::command('driver:send-messages')->everyMinute()->withoutOverlapping(10);

// Dashboard: the admins' figures take seconds to build; rebuilt before the 5-minute cache runs out (performance P4).
Schedule::command('dashboard:warm')->cron('*/4 * * * *')->withoutOverlapping(5);
