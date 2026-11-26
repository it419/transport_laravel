<?php

namespace App\Services\Installments;

use App\Integrations\SendGrid\SendGridClient;
use App\Support\LegacyUploads;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * CI3 send_advance_payment_email (decision IN1): on add ("created") and on approval ("approved"), its email to
 * admin@katebaa.org, copied to the adder, inderpreet@katebaa.org and payments@katebaa.org, from approvals@akalsewa.in,
 * with the advance's document attached. Recorded with CI3's email_logs columns in lv_email_logs; a failed one can be
 * sent again. The agency name is read by agency_id (CI3 read a non-existent "id" column and always wrote NA).
 */
final class AdvanceEmails
{
    public const LOG = 'lv_email_logs';

    public const TO = ['admin@katebaa.org'];

    public const ALWAYS_CC = ['inderpreet@katebaa.org', 'payments@katebaa.org'];

    public function __construct(private readonly SendGridClient $sendGrid, private readonly LegacyUploads $uploads) {}

    /** @param 'created'|'approved' $event */
    public function send(int $installmentId, string $event, int $actorId): bool
    {
        $i = DB::table('installments as i')->leftJoin('roles as r', 'r.id', '=', 'i.role_id')->leftJoin('staff as s', 's.staff_id', '=', 'i.staff_id')
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'i.vehicle_id')->leftJoin('installment_reasons as ir', 'ir.id', '=', 'i.reason_id')
            ->where('i.id', $installmentId)->first(['i.*', 'r.role_name', 's.first_name', 's.last_name', 'v.rc_number', 'ir.reason']);
        if ($i === null) {
            return false;
        }
        $creator = DB::table('staff')->where('staff_id', (int) $i->created_by)->first(['first_name', 'last_name', 'username', 'email_id']);
        $creatorEmail = $creator && filter_var(trim((string) $creator->email_id), FILTER_VALIDATE_EMAIL) ? trim((string) $creator->email_id) : '';
        $creatorName = $creator ? (trim($creator->first_name.' '.$creator->last_name) ?: (string) $creator->username) : 'Staff';
        $actor = DB::table('staff')->where('staff_id', $actorId)->first(['first_name', 'last_name', 'username']);
        $approvedBy = $actor ? (trim($actor->first_name.' '.$actor->last_name) ?: (string) $actor->username) : 'Admin';

        [$label, $beneficiary] = match ($i->advance_to) {
            'staff' => ['Staff Name & Designation', trim($i->first_name.' '.$i->last_name).($i->role_name ? ' ('.$i->role_name.')' : '')],
            'vendor' => ['Vehicle RC & Vendor', ($i->rc_number ?: 'NA').(($v = DB::table('vendor')->where('vendor_id', (int) $i->vendor_id)->value('vendor_name')) ? ' - '.$v : '')],
            'agency' => ['Agency & Academy', (DB::table('agency')->where('agency_id', (int) $i->agency_id)->value('agency_name') ?: 'NA').' / '
                .(DB::table('academy')->where('academy_id', (int) $i->academy_id)->orderByRaw('status = 1 DESC')->orderBy('id')->value('academy') ?: 'NA')],
            default => ['', ''],
        };
        $approved = $event === 'approved';
        $advanceTo = ucfirst((string) $i->advance_to);
        $amount = 'Rs. '.number_format((float) $i->advance_amount, 2);
        $subject = $approved
            ? "Advance Payment Approved - [ID: #{$installmentId}] - {$advanceTo} - {$amount}"
            : "New Advance Payment Request - [ID: #{$installmentId}] - {$advanceTo} - {$amount}";
        $html = view('emails.advance-payment', [
            'approved' => $approved, 'id' => $installmentId, 'advanceTo' => $advanceTo, 'beneficiaryLabel' => $label, 'beneficiary' => $beneficiary,
            'amount' => $amount, 'isAgency' => $i->advance_to === 'agency', 'installments' => (string) $i->no_of_installments, 'reason' => (string) $i->reason,
            'dueDate' => (string) $i->due_date, 'remarks' => (string) $i->remarks,
            'requestedBy' => $creatorName.($creatorEmail ? ' ('.$creatorEmail.')' : ''),
            'approvedBy' => $approvedBy.' on '.now()->format('d-m-Y H:i'), 'viewUrl' => route('installments.show', $installmentId),
        ])->render();

        $attachment = null;
        $document = trim((string) $i->installment_document);
        if ($document !== '' && ($path = $this->uploads->path(Advances::FOLDER, $document)) !== null) {
            try {
                $content = $this->uploads->disk()->get($path);
                $attachment = $content === null || $content === '' ? null : ['name' => basename($document), 'content' => $content,
                    'type' => LegacyUploads::TYPES[strtolower(pathinfo($document, PATHINFO_EXTENSION))] ?? 'application/octet-stream'];
            } catch (Throwable) {
                $attachment = null; // the email still goes, without the file
            }
        }

        $result = $this->sendGrid->send(self::TO, $subject, $html, [$creatorEmail, ...self::ALWAYS_CC], 'approvals@akalsewa.in', 'Approvals', $attachment);
        DB::table(self::LOG)->insert([
            'module' => 'advance_payment', 'reference_id' => $installmentId, 'event_type' => $event,
            'to_email' => implode(', ', $result['to']), 'cc_email' => $result['cc'] === [] ? null : implode(', ', $result['cc']),
            'from_email' => 'approvals@akalsewa.in', 'subject' => $subject, 'status' => $result['sent'] ? 'sent' : 'failed', 'status_code' => $result['status'],
            'response_message' => mb_substr($result['message'], 0, 1000), 'attachment' => $attachment['name'] ?? null,
            'created_by' => $actorId ?: null, 'sent_at' => now()->format('Y-m-d H:i:s'),
        ]);

        return $result['sent'];
    }

    /**
     * A failed email of an advance, sent again once (built afresh from the advance): the failed row is marked "resent"
     * first, so a second press finds nothing to send. A request email is not sent for an advance approved since, nor an
     * approval email for one no longer approved. The approval email keeps naming who approved it.
     */
    public function sendAgain(int $logId): bool
    {
        $log = DB::table(self::LOG)->where('id', $logId)->where('module', 'advance_payment')->where('status', 'failed')->first();
        if ($log === null) {
            return false;
        }
        $approve = DB::table('installments')->where('id', (int) $log->reference_id)->value('approve');
        if ($log->event_type === 'created' && (int) $approve === 1) {
            throw new AdvanceRefused('This advance is approved since; its request email is no longer sent.');
        }
        if ($log->event_type === 'approved' && (int) $approve !== 1) {
            throw new AdvanceRefused('This advance is no longer approved; its approval email is not sent.');
        }
        if (DB::table(self::LOG)->where('id', $logId)->where('status', 'failed')->update(['status' => 'resent']) === 0) {
            return false; // another press got it first
        }

        return $this->send((int) $log->reference_id, (string) $log->event_type, (int) ($log->created_by ?? auth()->id()));
    }

    /** @return list<object> */
    public function forAdvance(int $installmentId): array
    {
        return DB::table(self::LOG)->where('module', 'advance_payment')->where('reference_id', $installmentId)->orderByDesc('id')->get()->all();
    }
}
