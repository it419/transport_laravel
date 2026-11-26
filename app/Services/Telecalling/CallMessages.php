<?php

namespace App\Services\Telecalling;

use App\Integrations\WhatsApp\WhatsAppClient;
use Illuminate\Support\Facades\DB;

/**
 * Telecalling's WhatsApp messages, worded as CI3 (save_telecalling, verify_telecalling) with the assignee's name
 * instead of their username, and line breaks written as CI3 writes them ('\n', which Ultramsg turns into a new line).
 * Every message is recorded in lv_call_messages with whether the gateway accepted it (decision TC4); a number that is
 * not 10 digits is recorded as not sent without calling the gateway. The supervisor's number comes from
 * TELECALLING_SUPERVISOR_MOBILE (CI3 had it in the code); without it no supervisor copy is sent.
 */
final class CallMessages
{
    private const LOG = 'lv_call_messages';

    public function __construct(private readonly WhatsAppClient $whatsapp) {}

    /** @return array<string, bool> recipient => sent */
    public function logged(int $callId): array
    {
        $c = $this->call($callId);
        if ($c === null) {
            return [];
        }
        $c = self::oneLine($c);
        $assignee = $c->staff_name.' - '.$c->staff_mobile;
        $messages = [
            'caller' => [$c->caller_no, 'Hello '.$c->caller_name.',\nThanks for calling! Your Call has been accepted with\nTicket No : '.$c->ticket_no
                .'\nYour query has been forwarded to: '.$assignee.',\nThanks'],
            'assignee' => [$c->staff_mobile, 'Hello '.$c->staff_name.',\nA new telecalling has been assigned to you\nCaller Name: '.$c->caller_name
                .'\nNature Of call : '.$c->call_nature.'\nDescription Of call : '.$c->description.'\nTicket No : '.$c->ticket_no
                .'\nOpen it: '.route('telecalling.show', $callId).'\nThanks'], // the link: how the assignee finds "My calls" (review I2)
        ];
        $supervisor = trim((string) config('services.telecalling.supervisor_mobile'));
        if ($supervisor !== '') {
            $messages['supervisor'] = [$supervisor, 'Caller Name: '.$c->caller_name.'\nNature Of call : '.$c->call_nature.'\nTicket No : '.$c->ticket_no
                .'\nForwarded to: '.$assignee];
        }

        $sent = [];
        foreach ($messages as $recipient => [$mobile, $body]) {
            $sent[$recipient] = $this->send($callId, 'logged', $recipient, (string) $mobile, $body);
        }

        return $sent;
    }

    /** CI3's message to the caller when the call is resolved; a reopened message when it is reopened. */
    public function decided(int $callId, bool $resolved): bool
    {
        $c = $this->call($callId);
        if ($c === null) {
            return false;
        }
        $c = self::oneLine($c);
        $message = $resolved ? 'Your Query has been resolved successfully' : 'Your query has been reopened and is being looked into';
        $body = 'Hello '.$c->caller_name.',\n'.$message.'\nNature Of call : '.$c->call_nature.'\nTicket No : '.$c->ticket_no.'\nThanks for Calling!';

        return $this->send($callId, $resolved ? 'resolved' : 'reopened', 'caller', (string) $c->caller_no, $body);
    }

    /**
     * Values typed into a call, on one line: Ultramsg turns a typed "\n" into a new line too, so a caller name could
     * fake extra lines such as a second "Ticket No :" (review M2).
     */
    private static function oneLine(object $c): object
    {
        foreach (get_object_vars($c) as $key => $value) {
            if (is_string($value)) {
                $c->{$key} = trim((string) preg_replace('/\s+/u', ' ', str_replace(['\n', '\r'], ' ', $value)));
            }
        }

        return $c;
    }

    private function send(int $callId, string $purpose, string $recipient, string $mobile, string $body): bool
    {
        $mobile = trim($mobile);
        $sent = preg_match('/^\d{10}$/', $mobile) === 1 && $this->whatsapp->sendChat('+91'.$mobile, $body);
        DB::table(self::LOG)->insert(['call_id' => $callId, 'purpose' => $purpose, 'recipient' => $recipient, 'mobile' => mb_substr($mobile, 0, 20),
            'sent' => $sent, 'created_at' => now()->format('Y-m-d H:i:s')]);

        return $sent;
    }

    private function call(int $callId): ?object
    {
        return DB::table('telecalling as t')->leftJoin('staff as s', 's.staff_id', '=', 't.staff_id')->where('t.call_id', $callId)
            ->first(['t.caller_name', 't.caller_no', 't.call_nature', 't.description', 't.ticket_no', 's.mobile_number as staff_mobile',
                DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as staff_name")]);
    }
}
