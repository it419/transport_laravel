<?php

namespace App\Services\Vendor;

use App\Integrations\WhatsApp\WhatsAppClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The WhatsApp a vendor gets when a vehicle is assigned to them: CI3's text (whatsapp_veh_assign), its literal '\n'
 * line breaks kept (Ultramsg turns them into new lines), ending with the toll-free number only instead of CI3's two
 * blank numbers (VN2). Each message is recorded in lv_vendor_messages and can be sent again.
 */
final class VendorMessages
{
    public const TABLE = 'lv_vendor_messages';

    public function __construct(private readonly WhatsAppClient $whatsapp) {}

    public function assigned(int $vendorId, int $vehicleId): bool
    {
        $vendor = DB::table('vendor')->where('vendor_id', $vendorId)->first(['mobile_no']);
        $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->first(['rc_number', 'contract_amount', 'daily_running_km', 'contract_km', 'contract_diesel_rate']);
        if ($vendor === null || $vehicle === null) {
            return false;
        }
        $body = 'Dear Contractor,\n\n'
            .'Vehicle No '.$vehicle->rc_number.' Successfully Assigned To You\n'
            .'Contract Amount: '.$vehicle->contract_amount.'\n'
            .'Running km: '.$vehicle->daily_running_km.'\n'
            .'Contract km: '.$vehicle->contract_km.'\n'
            .'Contract Diesel Rate: '.$vehicle->contract_diesel_rate.'\n\n'
            .'Amount was Add or Less as Per Agreement Terms And Conditions\n'
            .'For any query contact our toll-free number 1800200400';
        $mobile = trim((string) $vendor->mobile_no);
        $id = (int) DB::table(self::TABLE)->insertGetId(['vendor_id' => $vendorId, 'vehicle_id' => $vehicleId, 'mobile' => mb_substr($mobile, 0, 20),
            'body' => $body, 'sent' => false, 'created_at' => now()->format('Y-m-d H:i:s')]);

        return $this->send($id);
    }

    /** A recorded message of this vendor that did not go, sent again. */
    public function sendAgain(int $messageId, int $vendorId): bool
    {
        // Pressed twice: one send (review).
        $lock = Cache::lock('vendor-message:'.$messageId, 30);
        if (! $lock->get()) {
            return false;
        }
        try {
            $exists = DB::table(self::TABLE)->where('id', $messageId)->where('vendor_id', $vendorId)->where('sent', false)->exists();

            return $exists && $this->send($messageId);
        } finally {
            $lock->release();
        }
    }

    /** @return list<object> a vendor's messages with the vehicle, newest first */
    public function forVendor(int $vendorId): array
    {
        return DB::table(self::TABLE.' as m')->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'm.vehicle_id')
            ->where('m.vendor_id', $vendorId)->orderByDesc('m.id')->get(['m.*', 'v.rc_number'])->all();
    }

    private function send(int $id): bool
    {
        $message = DB::table(self::TABLE)->where('id', $id)->first();
        try {
            $sent = preg_match('/^\d{10}$/', (string) $message->mobile) === 1 && $this->whatsapp->sendChat('+91'.$message->mobile, (string) $message->body);
        } catch (Throwable) {
            $sent = false;
        }
        DB::table(self::TABLE)->where('id', $id)->update(['sent' => $sent]);

        return $sent;
    }
}
