<?php

namespace App\Services\Task;

use App\Integrations\WhatsApp\WhatsAppClient;
use App\Support\LegacyUploads;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Tasks Management's WhatsApp messages (decision TK1). CI3 sent them while the page waited, two seconds apart
 * (notify_staff_and_inspector, send_whatsapp); here they are queued with the task, in its transaction, and sent in the
 * background by task:send-messages (every minute), two seconds apart, or at once from the task page ("Send now").
 *
 * Texts are CI3's, line breaks written as CI3 writes them ('\n', which Ultramsg turns into a new line). Each assignee
 * gets one; a CTS's inspectors get a copy that names the CTS. New and reassigned tasks send the task's file after the
 * text, as a link the gateway can open (S3 only, as Issue Notice).
 *
 * The table is written through the legacy connection by its full name, so it changes in the task's transaction.
 */
final class TaskMessages
{
    public const TABLE = 'lv_task_messages';

    public const WAITING = 0;

    public const SENDING = 1;

    public const SENT = 2;

    public const FAILED = 3;

    /** CI3 WHATSAPP_SEND_DELAY_SECONDS: so Ultramsg's queue does not jam. */
    public const GAP_SECONDS = 2;

    /** How long the file link sent with a message stays valid. */
    /** WhatsApp fetches the file within minutes of the send that makes the link (security review S18: was a day). */
    public const LINK_MINUTES = 120;

    /** A message still "sending" after this long was cut off (the sender stopped): shown as failed. */
    public const STUCK_MINUTES = 10;

    public const STUCK_NOTE = 'Not confirmed: the sender stopped. Send it again if it did not arrive.';

    public function __construct(private readonly WhatsAppClient $whatsapp, private readonly LegacyUploads $uploads) {}

    /**
     * "Task has been assigned" (or, from the 3rd assignment, CI3's absence notice) to each new assignee.
     *
     * @param  array<int, int>  $assignments  staff id => assignment id
     */
    public function queueAssigned(int $taskId, array $assignments, string $caption, bool $final = false): void
    {
        $task = DB::table('tasks')->where('id', $taskId)->first();
        if ($task === null) {
            return;
        }
        $document = self::fileName($task->attachment);
        $text = $final
            ? fn () => 'This task has now been assigned to you for the 3rd and final time.\n\n'
                .'Task No: '.$task->task_no.'\n'
                .'Task Description: '.$task->description.'\n'
                .'Task Expiry: Open (no expiry)\n\n'
                .'Since this task has still not been approved, you will now be marked absent (Task Not Done) every day until it is approved.\n\n'
            : fn () => 'Task has been assigned.\n\n'
                .'Task No: '.$task->task_no.'\n'
                .'Task Description: '.$task->description.'\n'
                .'Task Expiry: '.($task->expiry_date ?: 'Open (no expiry)').'\n\n';

        foreach ($assignments as $staffId => $assignId) {
            $this->queueFor($taskId, $assignId, (int) $staffId, $final ? 'final' : 'assigned', $text, $document, $caption);
        }
    }

    /** "Task has been accepted / rejected" with the remark (no file, as CI3). */
    public function queueDecision(int $taskId, int $assignId, int $staffId, bool $accepted, string $remark): void
    {
        $task = DB::table('tasks')->where('id', $taskId)->first();
        if ($task === null) {
            return;
        }
        $marked = $accepted ? 'accepted' : 'rejected';
        $this->queueFor($taskId, $assignId, $staffId, $marked, fn () => 'Task has been '.$marked.'.\n\n'
            .'Task No: '.$task->task_no.'\n'
            .'Task Description: '.$task->description.'\n\n'
            .'Task Remark: '.$remark.'\n\n', null, null);
    }

    /**
     * Sends waiting messages, oldest first, two seconds apart, for up to $seconds (only this task's when given). One
     * sender at a time: when another is running (the every-minute command, or a "Send now"), returns busy.
     *
     * @return array{sent: int, failed: int, busy: bool}
     */
    public function sendWaiting(int $seconds = 50, ?int $taskId = null): array
    {
        $this->releaseStuck();
        $done = ['sent' => 0, 'failed' => 0, 'busy' => false];
        $lock = Cache::lock('task-messages-sender', $seconds + 60);
        if (! $lock->get()) {
            return ['busy' => true] + $done;
        }
        try {
            $until = microtime(true) + $seconds;
            $first = true;
            while (microtime(true) < $until) {
                $row = DB::table(self::TABLE)->where('status', self::WAITING)
                    ->when($taskId !== null, fn ($q) => $q->where('task_id', $taskId))
                    ->orderBy('id')->first();
                if ($row === null) {
                    break;
                }
                // Claimed before sending: never sent twice, even if another sender started despite the lock.
                if (DB::table(self::TABLE)->where('id', $row->id)->where('status', self::WAITING)
                    ->update(['status' => self::SENDING, 'sent_at' => now()->format('Y-m-d H:i:s')]) === 0) {
                    continue;
                }
                if (! $first) {
                    Sleep::for(self::GAP_SECONDS)->seconds();
                }
                $first = false;
                [$status, $note] = $this->deliver($row);
                DB::table(self::TABLE)->where('id', $row->id)->update(['status' => $status, 'note' => $note, 'sent_at' => now()->format('Y-m-d H:i:s')]);
                $done[$status === self::SENT ? 'sent' : 'failed']++;
            }
        } finally {
            $lock->release();
        }

        return $done;
    }

    /**
     * Waiting messages that must no longer go (the task was deleted, staff were taken off it): marked not sent with the
     * reason, in the caller's transaction (review of 2026-11-23).
     *
     * @param  list<int>|null  $assignIds  only messages about these assignments; null = the whole task
     */
    public function cancel(int $taskId, ?array $assignIds, string $note): void
    {
        DB::table(self::TABLE)->where('task_id', $taskId)->where('status', self::WAITING)
            ->when($assignIds !== null, fn ($q) => $q->whereIn('task_assign_id', $assignIds))
            ->update(['status' => self::FAILED, 'note' => $note]);
    }

    /** A failed (or cut-off) message back in the queue ("Send again"); false when it is not one of this task. */
    public function retry(int $messageId, int $taskId): bool
    {
        return DB::table(self::TABLE)->where('id', $messageId)->where('task_id', $taskId)
            ->where(fn ($q) => $q->where('status', self::FAILED)
                ->orWhere(fn ($q) => $q->where('status', self::SENDING)->where('sent_at', '<', self::stuckBefore())))
            ->update(['status' => self::WAITING, 'note' => null]) === 1;
    }

    /**
     * @return list<object> a task's messages with the recipient's name, newest first; one cut off while sending is
     *                      shown as failed (read only: the page and migration:check change nothing)
     */
    public function forTask(int $taskId): array
    {
        $stuckBefore = self::stuckBefore();

        return DB::table(self::TABLE.' as m')->leftJoin('staff as s', 's.staff_id', '=', 'm.staff_id')
            ->leftJoin('staff as c', 'c.staff_id', '=', 'm.about_staff_id')
            ->where('m.task_id', $taskId)->orderByDesc('m.id')
            ->get(['m.*', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as recipient"),
                DB::raw("TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) as about")])
            ->map(function ($m) use ($stuckBefore) {
                if ((int) $m->status === self::SENDING && $m->sent_at < $stuckBefore) {
                    $m->status = self::FAILED;
                    $m->note = self::STUCK_NOTE;
                }

                return $m;
            })->all();
    }

    public function waitingCount(): int
    {
        return DB::table(self::TABLE)->where('status', self::WAITING)->count();
    }

    /** The stored file name of a task's attachment (CI3 stores a full URL), or null. */
    public static function fileName(?string $attachment): ?string
    {
        $name = basename((string) parse_url(trim((string) $attachment), PHP_URL_PATH));

        return $name !== '' && LegacyUploads::safeName($name) ? $name : null;
    }

    /** One row per recipient: the staff member, then (for a CTS) each related inspector with CI3's "your CTS" line. */
    private function queueFor(int $taskId, int $assignId, int $staffId, string $kind, Closure $text, ?string $document, ?string $caption): void
    {
        $recipients = [$staffId => null];
        foreach (app(TaskAccess::class)->inspectorsOf($staffId) as $inspectorId) {
            $recipients[$inspectorId] ??= $staffId;
        }
        // Names and mobiles only: a staff row averages ~24 KB on the real data (P12).
        $people = DB::table('staff')->whereIn('staff_id', array_keys($recipients))
            ->get(['staff_id', 'first_name', 'last_name', 'mobile_number', 'alternate_mobile_number'])->keyBy('staff_id');
        $about = $people[$staffId] ?? null;

        foreach ($recipients as $to => $aboutId) {
            $person = $people[$to] ?? null;
            if ($person === null) {
                continue; // CI3: "No staff found", nothing sent
            }
            $body = 'Hello '.$person->first_name.' '.$person->last_name.',\n\n';
            if ($aboutId !== null) {
                $body .= 'This is regarding a task for your CTS, '.($about ? trim($about->first_name.' '.$about->last_name) : 'your CTS').'.\n\n';
            }
            $mobile = trim((string) $person->mobile_number) !== '' ? trim((string) $person->mobile_number) : trim((string) $person->alternate_mobile_number);
            DB::table(self::TABLE)->insert([
                'task_id' => $taskId, 'task_assign_id' => $assignId, 'staff_id' => $to, 'about_staff_id' => $aboutId,
                'kind' => $kind, 'mobile' => mb_substr($mobile, 0, 20), 'body' => $body.$text().'Thanks',
                'document' => $document, 'caption' => $caption, 'status' => self::WAITING,
                'created_at' => now()->format('Y-m-d H:i:s'),
            ]);
        }
    }

    /** @return array{0: int, 1: ?string} the status and a note */
    private function deliver(object $row): array
    {
        if (preg_match('/^\d{10}$/', (string) $row->mobile) !== 1) {
            return [self::FAILED, 'No valid mobile number'];
        }
        $to = '+91'.$row->mobile;
        try {
            if (! $this->whatsapp->sendChat($to, (string) $row->body)) {
                return [self::FAILED, 'WhatsApp did not accept the message'];
            }
        } catch (Throwable) {
            return [self::FAILED, 'WhatsApp could not be reached'];
        }
        if ($row->document === null) {
            return [self::SENT, null];
        }
        try {
            $url = $this->uploads->temporaryUrl(Tasks::FOLDER, $row->document, self::LINK_MINUTES);
            if ($url === null) {
                return [self::SENT, $this->uploads->path(Tasks::FOLDER, $row->document) === null
                    ? 'File not sent: it is missing' : 'File not sent: no link WhatsApp can open (files are not on S3)'];
            }

            return $this->whatsapp->sendDocument($to, $row->document, $url, (string) $row->caption)
                ? [self::SENT, null] : [self::SENT, 'File not sent: WhatsApp did not accept it'];
        } catch (Throwable) {
            return [self::SENT, 'File not sent: file storage unavailable'];
        }
    }

    private static function stuckBefore(): string
    {
        return now()->subMinutes(self::STUCK_MINUTES)->format('Y-m-d H:i:s');
    }

    /** "Sending" for longer than STUCK_MINUTES: the sender stopped mid-way, so it may not have gone (never resent by itself). */
    private function releaseStuck(): void
    {
        DB::table(self::TABLE)->where('status', self::SENDING)->where('sent_at', '<', self::stuckBefore())
            ->update(['status' => self::FAILED, 'note' => self::STUCK_NOTE]);
    }
}
