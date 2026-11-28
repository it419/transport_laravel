<?php

namespace App\Services\Driver;

use App\Integrations\WhatsApp\WhatsAppClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Driver Management's WhatsApp to the academy principal when a contract driver is assigned (decision DR2). CI3 sent it
 * while the page waited (saveassigndriver, sendWhatsAppMessage); here it is queued in the assignment's transaction and
 * sent in the background by driver:send-messages (every minute), or at once from the driver's page ("Send now"). The
 * text and number are CI3's: the principal is sim_assign's designation 2 of the vehicle's academy, the number its
 * sim_number.sim_no; '\n' is written as CI3 writes it (Ultramsg turns it into a new line).
 *
 * The table is written through the legacy connection by its full name, so it changes in the assignment's transaction.
 */
final class DriverMessages
{
    public const TABLE = 'lv_driver_messages';

    public const WAITING = 0;

    public const SENDING = 1;

    public const SENT = 2;

    public const FAILED = 3;

    public const GAP_SECONDS = 2;

    /** A message still "sending" after this long was cut off (the sender stopped): shown as failed. */
    public const STUCK_MINUTES = 10;

    public const STUCK_NOTE = 'Not confirmed: the sender stopped. Send it again if it did not arrive.';

    public function __construct(private readonly WhatsAppClient $whatsapp) {}

    public function queueAssigned(object $driver, object $vehicle, int $by): void
    {
        $principal = DB::table('sim_assign as s')->leftJoin('sim_number as p', 'p.sim_id', '=', 's.sim_id')
            ->where('s.designation_id', 2)->where('s.academy_id', $vehicle->academy_id)
            ->orderByRaw('s.status = 1 DESC')->orderBy('s.phone_id')->value('p.sim_no');
        DB::table(self::TABLE)->insert([
            'driver_id' => $driver->driver_id, 'vehicle_id' => $vehicle->vehicle_id, 'kind' => 'assigned',
            'mobile' => mb_substr(trim((string) $principal), 0, 20),
            'body' => 'Respected Mam, A new Contract Driver has been assigned to the Vehicle: '.$vehicle->rc_number.',\n'
                .'Driver Name: '.$driver->name.'\n'
                .'Driver Contact No: '.$driver->contact_number.'\n',
            'status' => self::WAITING, 'created_by' => $by, 'created_at' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Sends waiting messages, oldest first, two seconds apart, for up to $seconds (only this driver's when given). One
     * sender at a time: when another is running, returns busy.
     *
     * @return array{sent: int, failed: int, busy: bool}
     */
    public function sendWaiting(int $seconds = 50, ?int $driverId = null): array
    {
        $done = ['sent' => 0, 'failed' => 0, 'busy' => false];
        $lock = Cache::lock('driver-messages-sender', $seconds + 60);
        if (! $lock->get()) {
            return ['busy' => true] + $done;
        }
        try {
            $until = microtime(true) + $seconds;
            $first = true;
            while (microtime(true) < $until) {
                $row = DB::table(self::TABLE)->where('status', self::WAITING)->when($driverId !== null, fn ($q) => $q->where('driver_id', $driverId))
                    ->orderBy('id')->first();
                if ($row === null) {
                    break;
                }
                // claimed before sending: never sent twice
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

    /** A failed (or cut-off) message back in the queue ("Send again"); false when it is not one of this driver's. */
    public function retry(int $messageId, int $driverId): bool
    {
        return DB::table(self::TABLE)->where('id', $messageId)->where('driver_id', $driverId)
            ->where(fn ($q) => $q->where('status', self::FAILED)
                ->orWhere(fn ($q) => $q->where('status', self::SENDING)->where('sent_at', '<', now()->subMinutes(self::STUCK_MINUTES)->format('Y-m-d H:i:s'))))
            ->update(['status' => self::WAITING, 'note' => null]) === 1;
    }

    /** @return list<object> a driver's messages with the vehicle, newest first; one cut off while sending reads failed (read only) */
    public function forDriver(int $driverId): array
    {
        $stuckBefore = now()->subMinutes(self::STUCK_MINUTES)->format('Y-m-d H:i:s');

        return DB::table(self::TABLE.' as m')->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'm.vehicle_id')
            ->where('m.driver_id', $driverId)->orderByDesc('m.id')->get(['m.*', 'v.rc_number'])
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

    /** @return array{0: int, 1: ?string} */
    private function deliver(object $row): array
    {
        if (preg_match('/^\d{10}$/', (string) $row->mobile) !== 1) {
            return [self::FAILED, 'No valid principal number for this academy'];
        }
        try {
            return $this->whatsapp->sendChat('+91'.$row->mobile, (string) $row->body)
                ? [self::SENT, null]
                : [self::FAILED, 'WhatsApp did not accept the message'];
        } catch (Throwable) {
            return [self::FAILED, 'WhatsApp could not be reached'];
        }
    }
}
