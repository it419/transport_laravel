<?php

namespace App\Services\Software;

use Illuminate\Support\Facades\DB;

/**
 * Writes to the legacy brokers table (CI3 Software::save_broker / update_broker / change_status) and the real mobile
 * number to lv_broker_phones: brokers.mobile_number is an int(10), so it gets what MySQL would keep (at most 2147483647).
 * lv_broker_phones is written through the legacy connection by its full name, so a broker and its number change in one
 * transaction (as Document Management does).
 */
final class BrokerCatalog
{
    public const INT_MAX = 2147483647;

    public const PHONES = 'lv_broker_phones';

    /**
     * Another active broker already has this number (in lv_broker_phones, or in the legacy column when it could hold
     * it). Deactivated brokers cannot be brought back, so their numbers are free again.
     */
    public function mobileTaken(string $mobile, ?int $exceptId = null): bool
    {
        $inPhones = DB::table(self::PHONES.' as p')->join('brokers as b', 'b.broker_id', '=', 'p.broker_id')
            ->where('p.mobile', $mobile)->where('b.status', 1)
            ->when($exceptId !== null, fn ($q) => $q->where('p.broker_id', '<>', $exceptId))->exists();
        $inLegacy = (int) $mobile < self::INT_MAX && DB::table('brokers')->where('mobile_number', (int) $mobile)->where('status', 1)
            ->when($exceptId !== null, fn ($q) => $q->where('broker_id', '<>', $exceptId))->exists();

        return $inPhones || $inLegacy;
    }

    public function create(string $name, string $mobile, string $email, int $staffId): int
    {
        return DB::transaction(function () use ($name, $mobile, $email, $staffId) {
            $id = (int) DB::table('brokers')->insertGetId([
                'name' => trim($name), 'mobile_number' => self::legacyMobile($mobile), 'email' => trim($email),
                'created_by' => $staffId, 'added_date' => now()->toDateString(), 'status' => 1,
            ], 'broker_id');
            $this->savePhone($id, $mobile);

            return $id;
        });
    }

    /** CI3 wrote this to the banks table (so no edit ever saved) and overwrote created_by: neither is kept. */
    public function update(int $id, string $name, string $mobile, string $email): void
    {
        DB::transaction(function () use ($id, $name, $mobile, $email) {
            DB::table('brokers')->where('broker_id', $id)->update([
                'name' => trim($name), 'mobile_number' => self::legacyMobile($mobile), 'email' => trim($email),
                'updated_date' => now()->toDateString(),
            ]);
            $this->savePhone($id, $mobile);
        });
    }

    public function deactivate(int $id): void
    {
        DB::table('brokers')->where('broker_id', $id)->update(['status' => 0]);
    }

    /** The number to show: the real one, else the legacy one unless it is the clamped 2147483647 (lost). */
    public static function displayMobile(?string $real, int|string|null $legacy): ?string
    {
        if ($real !== null && $real !== '') {
            return $real;
        }
        $legacy = (int) $legacy;

        return $legacy > 0 && $legacy < self::INT_MAX ? (string) $legacy : null;
    }

    private static function legacyMobile(string $mobile): int
    {
        return (int) min((int) $mobile, self::INT_MAX);
    }

    private function savePhone(int $id, string $mobile): void
    {
        if (DB::table(self::PHONES)->where('broker_id', $id)->exists()) {
            DB::table(self::PHONES)->where('broker_id', $id)->update(['mobile' => $mobile, 'updated_at' => now()]);
        } else {
            DB::table(self::PHONES)->insert(['broker_id' => $id, 'mobile' => $mobile, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
