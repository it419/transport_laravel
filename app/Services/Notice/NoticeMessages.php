<?php

namespace App\Services\Notice;

use App\Integrations\WhatsApp\WhatsAppClient;
use App\Queries\Notice\NoticeQuery;
use App\Support\LegacyUploads;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The WhatsApp message of a notice (decision IN3), worded as CI3's save_issue_notice (with the type's label instead of
 * its stored key): the text, then the document as an image or a document the gateway fetches from a temporary link
 * (CI3 sent a public assets/ link). Every message is recorded in lv_notice_messages with whether it was accepted and,
 * if not, why; a number that is not 10 digits (after +91 / 91) is not sent to the gateway.
 */
final class NoticeMessages
{
    private const LOG = 'lv_notice_messages';

    /** How long the gateway may take to fetch the document. */
    /** The link is made at send time and fetched within minutes (security review S18: was a day). */
    private const LINK_MINUTES = 120;

    public function __construct(private readonly WhatsAppClient $whatsapp, private readonly LegacyUploads $uploads) {}

    /** Notes of failures that sending again can fix; the others (no number, no file, no link) it cannot. */
    private const RETRYABLE = ['Not accepted by the WhatsApp gateway', 'File storage unavailable'];

    /** @return bool whether every message was accepted */
    public function send(int $noticeId, int $staffId): bool
    {
        return $this->deliver($noticeId, $staffId, ['text', 'document']);
    }

    /** "Send again": only the messages whose latest try failed for a reason sending again can fix. */
    public function resend(int $noticeId, int $staffId): bool
    {
        $kinds = $this->retryable($noticeId);

        return $kinds !== [] && $this->deliver($noticeId, $staffId, $kinds);
    }

    /** Whether a message's latest try failed for a reason sending again can fix ("Send again" is offered then). */
    public function lastFailed(int $noticeId): bool
    {
        return $this->retryable($noticeId) !== [];
    }

    /** @return list<string> */
    private function retryable(int $noticeId): array
    {
        $latest = DB::table(self::LOG)->where('notice_id', $noticeId)->selectRaw('MAX(id) as id')->groupBy('kind')->pluck('id');

        return DB::table(self::LOG)->whereIn('id', $latest)->where('sent', false)->whereIn('note', self::RETRYABLE)->orderBy('id')->pluck('kind')->all();
    }

    /** @param list<string> $kinds */
    private function deliver(int $noticeId, int $staffId, array $kinds): bool
    {
        $n = DB::table('issuenotice as i')->leftJoin('staff as s', 's.staff_id', '=', 'i.staff_id')->leftJoin('vendor as v', 'v.vendor_id', '=', 'i.vendor_id')
            ->where('i.notice_id', $noticeId)
            ->first(['i.staff_type', 'i.notice_type', 'i.description', 'i.notice_document', 's.first_name', 's.last_name', 's.mobile_number', 'v.vendor_name', 'v.mobile_no']);
        if ($n === null) {
            return false;
        }
        $vendor = $n->staff_type === 'Vendor';
        $name = $vendor ? trim((string) $n->vendor_name) : trim(trim((string) $n->first_name).' '.trim((string) $n->last_name));
        $raw = trim((string) ($vendor ? $n->mobile_no : $n->mobile_number));
        $mobile = self::mobile($raw);
        $all = true;

        if (in_array('text', $kinds, true)) {
            $body = "Notice Issued,\n\nName : {$name}\nNotice Type : ".(NoticeQuery::TYPES[$n->notice_type] ?? $n->notice_type)
                ."\nDescription : ".trim((string) $n->description)."\n";
            $all = $this->record($noticeId, 'text', $mobile ?? $raw, $staffId, $mobile === null ? 'No valid mobile number' : null,
                fn () => $this->whatsapp->sendChat('+91'.$mobile, $body));
        }

        $file = trim((string) $n->notice_document);
        if (in_array('document', $kinds, true) && $file !== '' && $file !== '0') {
            try {
                $url = $this->uploads->temporaryUrl(Notices::DOCUMENTS, $file, self::LINK_MINUTES);
                $missing = $url === null && $this->uploads->path(Notices::DOCUMENTS, $file) === null;
                $storage = true;
            } catch (Throwable) {
                [$url, $missing, $storage] = [null, false, false]; // S3 unreachable: recorded, can be sent again
            }
            $note = match (true) {
                $mobile === null => 'No valid mobile number',
                ! $storage => 'File storage unavailable',
                $missing => 'The file is missing',
                $url === null => 'No link the gateway can open (files are not on S3)',
                default => null,
            };
            $image = in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
            $all = $this->record($noticeId, 'document', $mobile ?? $raw, $staffId, $note, fn () => $image
                ? $this->whatsapp->sendImage('+91'.$mobile, (string) $url, 'Notice Document')
                : $this->whatsapp->sendDocument('+91'.$mobile, $file, (string) $url, 'Notice Document')) && $all;
        }

        return $all;
    }

    /** CI3: '+91' and the number without a leading +91 / 91; null unless that leaves 10 digits. */
    private static function mobile(string $raw): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', $raw);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^\d{10}$/', $digits) === 1 ? $digits : null;
    }

    private function record(int $noticeId, string $kind, string $mobile, int $staffId, ?string $note, callable $send): bool
    {
        $sent = $note === null && $send();
        DB::table(self::LOG)->insert(['notice_id' => $noticeId, 'kind' => $kind, 'mobile' => mb_substr($mobile, 0, 20), 'sent' => $sent,
            'note' => $sent ? null : ($note ?? 'Not accepted by the WhatsApp gateway'), 'staff_id' => $staffId, 'created_at' => now()->format('Y-m-d H:i:s')]);

        return $sent;
    }
}
