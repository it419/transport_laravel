<?php

namespace App\Services\Notification;

use App\Integrations\WhatsApp\WhatsAppClient;
use App\Support\LegacyUploads;
use App\Support\Utf8mb4;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Bulk WhatsApp documents (CI3 Notification::savebulkmessage + process_bulkmessage_batch), same as CI3 (NT5):
 * the CSV's numbers go in whatsapp_bulk_message_queue (status 0 waiting, 1 sent, 2 failed; 500 rows per insert), the
 * batch in whatsapp_bulk_message_logs (utf8mb4: the description may hold emoji), the document in CI3's bulk_message
 * folder. Each tick sends the next 25 as a document message, unless UltraMsg's own queue is above PAUSE_ABOVE.
 * Ticks come from the open status page and from the every-minute command; one cache lock per batch keeps them apart,
 * and each row is claimed (status 0 -> 2) before it is sent, so a tick that outlives its lock, or CI3's own status page,
 * never sends a row twice. Counts move with each row: a row in flight is counted as failed until it is confirmed sent.
 */
final class BulkMessages
{
    public const FOLDER = 'bulk_message';

    public const PER_TICK = 25;

    /** A tick stops claiming rows after this long (each send may take up to 15 s); the lock outlives it. */
    public const TICK_SECONDS = 90;

    /**
     * A tick run from the status page (a browser waiting) stops sooner, so the request ends well before a proxy, the
     * browser or PHP gives up on it and leaves the batch locked; the background sender does the rest (security review S20).
     */
    public const WEB_TICK_SECONDS = 20;

    public const LOCK_SECONDS = 600;

    /** CI3's ULTRAMSG_QUEUE_PAUSE_THRESHOLD. */
    public const PAUSE_ABOVE = 20;

    /** CI3's allowed document types (savebulkmessage) minus .zip, whose contents cannot be checked (security review S19). */
    public const TYPES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'gif', 'txt'];

    public function __construct(private readonly LegacyUploads $uploads, private readonly WhatsAppClient $whatsapp) {}

    /**
     * @param  array{numbers: list<string>, skipped: int}  $list  NumberLists::read(…, BULK)
     * @return int|null the batch id, or null when the gateway could not reach the document (nothing queued)
     */
    public function queue(array $list, UploadedFile $document, string $description): ?int
    {
        $stored = $this->uploads->store($document, self::FOLDER, extra: ['ppt', 'pptx', 'gif', 'txt']);
        $url = $this->documentUrl($stored);
        if ($url === null) {
            $this->uploads->delete(self::FOLDER, $stored);

            return null;
        }

        try {
            return $this->insertBatch($list, $document, $description, $stored, $url);
        } catch (\Throwable $e) {
            $this->uploads->delete(self::FOLDER, $stored); // no orphan file when the batch was not saved

            throw $e;
        }
    }

    private function insertBatch(array $list, UploadedFile $document, string $description, string $stored, string $url): int
    {
        return DB::transaction(function () use ($list, $document, $description, $stored, $url) {
            $batch = (int) Utf8mb4::run(fn () => DB::table('whatsapp_bulk_message_logs')->insertGetId([
                'filename' => $stored, 'original_filename' => basename($document->getClientOriginalName()), 'file_url' => $url,
                'description' => $description, 'total_numbers' => count($list['numbers']), 'sent_count' => 0, 'failed_count' => 0,
                'skipped_count' => $list['skipped'], 'added_date' => now()->format('Y-m-d H:i:s'),
            ]));
            foreach (array_chunk($list['numbers'], 500) as $chunk) {
                DB::table('whatsapp_bulk_message_queue')->insert(array_map(fn ($n) => ['batch_id' => $batch, 'send_to' => $n, 'status' => 0], $chunk));
            }

            return $batch;
        });
    }

    /**
     * Sends the next PER_TICK numbers of a batch (CI3's process_bulkmessage_batch).
     *
     * @return array{done: bool, pending: int, sent: int, failed: int, total: int, waiting: bool, busy: bool, unreachable: bool}
     */
    public function tick(int $batchId, int $seconds = self::TICK_SECONDS): array
    {
        $lock = Cache::lock('bulk-batch:'.$batchId, self::LOCK_SECONDS);
        if (! $lock->get()) {
            return $this->state($batchId) + ['waiting' => false, 'busy' => true, 'unreachable' => false];
        }
        try {
            $batch = Utf8mb4::run(fn () => DB::table('whatsapp_bulk_message_logs')->where('id', $batchId)->first());
            if ($batch === null) {
                return ['done' => true, 'pending' => 0, 'sent' => 0, 'failed' => 0, 'total' => 0, 'waiting' => false, 'busy' => false, 'unreachable' => false];
            }
            $rows = DB::table('whatsapp_bulk_message_queue')->where('batch_id', $batchId)->where('status', 0)->orderBy('id')->limit(self::PER_TICK)->get();
            $waiting = false;
            $unreachable = false;
            if ($rows->isNotEmpty()) {
                $queue = $this->whatsapp->queueSize() ?? 0; // CI3 treats an unreadable statistic as an empty queue
                $url = $queue > self::PAUSE_ABOVE ? null : $this->documentUrl((string) $batch->filename);
                $waiting = $queue > self::PAUSE_ABOVE;
                $unreachable = ! $waiting && $url === null;
                if ($url !== null) {
                    $this->sendRows($batchId, $rows, $batch, $url, $seconds);
                }
            }

            return $this->state($batchId) + ['waiting' => $waiting, 'busy' => false, 'unreachable' => $unreachable];
        } finally {
            $lock->release();
        }
    }

    /** @return list<int> batches with numbers still waiting, oldest first */
    public function unfinished(): array
    {
        return DB::table('whatsapp_bulk_message_queue')->where('status', 0)->distinct()->orderBy('batch_id')->pluck('batch_id')->map(fn ($id) => (int) $id)->all();
    }

    private function sendRows(int $batchId, $rows, object $batch, string $url, int $seconds): void
    {
        $until = now()->addSeconds($seconds);
        foreach ($rows as $row) {
            if (now()->gte($until)) {
                break; // the rest stay waiting for the next tick
            }
            // Claim the row first: another sender that already took it changes nothing here.
            $claimed = DB::table('whatsapp_bulk_message_queue')->where('id', $row->id)->where('status', 0)
                ->update(['status' => 2, 'modified_date' => now()->format('Y-m-d H:i:s')]);
            if ($claimed === 0) {
                continue;
            }
            DB::table('whatsapp_bulk_message_logs')->where('id', $batchId)->increment('failed_count');

            $ok = $this->whatsapp->sendDocument($row->send_to.'@c.us', (string) $batch->original_filename, $url, (string) $batch->description);

            DB::table('whatsapp_bulk_message_queue')->where('id', $row->id)->update([
                'status' => $ok ? 1 : 2, 'response' => json_encode(['sent' => $ok ? 'true' : 'false']), 'modified_date' => now()->format('Y-m-d H:i:s'),
            ]);
            if ($ok) {
                DB::table('whatsapp_bulk_message_logs')->where('id', $batchId)->incrementEach(['sent_count' => 1, 'failed_count' => -1]);
            }
        }
    }

    /** @return array{done: bool, pending: int, sent: int, failed: int, total: int} */
    private function state(int $batchId): array
    {
        $pending = DB::table('whatsapp_bulk_message_queue')->where('batch_id', $batchId)->where('status', 0)->count();
        $log = DB::table('whatsapp_bulk_message_logs')->where('id', $batchId)->first(['sent_count', 'failed_count', 'total_numbers']);

        return ['done' => $pending === 0, 'pending' => $pending, 'sent' => (int) ($log->sent_count ?? 0),
            'failed' => (int) ($log->failed_count ?? 0), 'total' => (int) ($log->total_numbers ?? 0)];
    }

    /** A link the gateway can fetch the document from, valid for a day (S3 only); null otherwise. */
    private function documentUrl(string $stored): ?string
    {
        return $this->uploads->temporaryUrl(self::FOLDER, $stored, 60 * 24);
    }
}
