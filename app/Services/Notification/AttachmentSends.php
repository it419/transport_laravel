<?php

namespace App\Services\Notification;

use App\Integrations\WhatsApp\WhatsAppClient;
use App\Support\LegacyUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * An image or video sent to a list of numbers (CI3 Notification::savewhatsappattachment): the file is kept in CI3's
 * whatsapp_attachments folder, the gateway fetches it from a temporary link, each number gets it one by one
 * ("91…@c.us"), and the counts go in CI3's whatsapp_attachment_logs: the row is written first and kept up to date as each
 * number is tried (one in flight counts as failed until confirmed), so a request cut off half-way still shows who got it. At most MAX_NUMBERS per send (CI3 ran long lists
 * in one request until it timed out, with no record); longer lists go through the bulk message, which sends in the
 * background.
 */
final class AttachmentSends
{
    public const FOLDER = 'whatsapp_attachments';

    /** The link is sent at once and fetched within minutes; it is also logged, so it is short-lived (security review S18). */
    public const LINK_MINUTES = 120;

    public const MAX_NUMBERS = 200;

    public function __construct(private readonly LegacyUploads $uploads, private readonly WhatsAppClient $whatsapp) {}

    /**
     * @param  list<string>  $numbers  "91" + 10 digits (NumberLists)
     * @return array{sent: int, failed: int}|null null when the gateway cannot reach the file (nothing sent or logged)
     */
    public function send(string $type, UploadedFile $media, array $numbers, string $caption): ?array
    {
        $stored = $this->uploads->store($media, self::FOLDER, extra: ['gif', 'webp', 'bmp', 'mp4', '3gp', 'mov']);
        $url = $this->uploads->temporaryUrl(self::FOLDER, $stored, self::LINK_MINUTES);
        if ($url === null) {
            $this->uploads->delete(self::FOLDER, $stored);

            return null;
        }

        $log = (int) DB::table('whatsapp_attachment_logs')->insertGetId([
            'attachment_type' => $type, 'filename' => $stored, 'file_url' => $url, 'caption' => $caption,
            'total_numbers' => count($numbers), 'sent_count' => 0, 'failed_count' => 0,
            'added_date' => now()->format('Y-m-d H:i:s'),
        ]);
        $sent = 0;
        $failed = 0;
        foreach ($numbers as $number) {
            DB::table('whatsapp_attachment_logs')->where('id', $log)->increment('failed_count');
            $ok = $type === 'video'
                ? $this->whatsapp->sendVideo($number.'@c.us', $url, $caption)
                : $this->whatsapp->sendImage($number.'@c.us', $url, $caption);
            if ($ok) {
                DB::table('whatsapp_attachment_logs')->where('id', $log)->incrementEach(['sent_count' => 1, 'failed_count' => -1]);
                $sent++;
            } else {
                $failed++;
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }
}
