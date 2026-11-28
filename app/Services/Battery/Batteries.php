<?php

namespace App\Services\Battery;

use App\Queries\Battery\BatteryQuery;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Battery writes in CI3's row shapes (CI3 Battery: savebattery, updatebattery, approve_battery, changebattery):
 * one active battery per vehicle (BT1), no serial number on two active batteries, edits and approval only while not
 * approved, a change logged in battery_change_log in the same transaction (BT5).
 */
class Batteries
{
    /** CI3 changebattery: a reason is needed when the old battery is younger than 365 × 1.5 days. */
    public const REASON_DAYS = 365 * 1.5;

    /** CI3's test: an empty or unreadable purchase date asks no reason. */
    public static function needsReason(?string $purchaseDate): bool
    {
        $time = trim((string) $purchaseDate) === '' ? false : strtotime((string) $purchaseDate);

        return $time !== false && (now()->getTimestamp() - $time) / 86400 < self::REASON_DAYS;
    }

    /** @param array{vehicle_id: int, battery_model_id: int, battery_make_id: int, odo_meter: string, purchase_date: string, battery_serial_number: string, battery_document: string} $f */
    public function add(array $f, int $staffId): int
    {
        return $this->withSerialLock((string) $f['battery_serial_number'], fn () => DB::transaction(function () use ($f, $staffId) {
            $this->lockVehicle((int) $f['vehicle_id']);
            $this->refuseTaken((int) $f['vehicle_id'], (string) $f['battery_serial_number'], null);

            return (int) DB::table('battery')->insertGetId($this->values($f) + [
                'battery_sr_no' => '', 'battery_document' => (string) $f['battery_document'], 'created_by' => $staffId, 'status' => 1,
                'added_date' => now()->format('Y-m-d H:i:s'),
            ], 'battery_id');
        }));
    }

    /** @param array<string, mixed> $f as add(); battery_document null keeps the saved document */
    public function update(int $id, array $f): void
    {
        $this->withSerialLock((string) $f['battery_serial_number'], fn () => DB::transaction(function () use ($id, $f) {
            $row = $this->locked($id);
            if ((int) $row->status !== 1) {
                throw new BatteryRefused('Only an active battery can be edited.');
            }
            if ((int) $row->battery_approval_status === 1) {
                throw new BatteryRefused('An approved battery cannot be edited; use Change battery to replace it.');
            }
            // BT1 applies when the battery moves: a vehicle that has two active batteries today keeps them editable
            $moving = (int) $f['vehicle_id'] !== (int) $row->vehicle_id;
            if ($moving) {
                $this->lockVehicle((int) $f['vehicle_id']);
            }
            $this->refuseTaken($moving ? (int) $f['vehicle_id'] : null, (string) $f['battery_serial_number'], $id, (string) $row->battery_serial_number);

            DB::table('battery')->where('battery_id', $id)->update($this->values($f)
                + ($f['battery_document'] !== null ? ['battery_document' => (string) $f['battery_document']] : []));
        }));
    }

    /** CI3 approve_battery: 1 approves, 2 unapproves; only an active battery, while not approved. */
    public function setApproval(int $id, int $status): void
    {
        abort_unless(in_array($status, [1, 2], true), 404);
        DB::transaction(function () use ($id, $status) {
            $row = $this->locked($id);
            if ((int) $row->status !== 1) {
                throw new BatteryRefused('Only an active battery can be approved or unapproved.');
            }
            if ((int) $row->battery_approval_status === 1) {
                throw new BatteryRefused('This battery is already approved.');
            }
            DB::table('battery')->where('battery_id', $id)->update(['battery_approval_status' => $status]);
        });
    }

    /**
     * CI3 changebattery: the old values go to battery_change_log, the battery takes the new ones, creator and date.
     * The new battery waits for approval again (M6, owner 2026-11-27; CI3 left an approved battery approved).
     *
     * @param  array{battery_model_id: int, battery_make_id: int, odo_meter: string, purchase_date: string, battery_serial_number: string, battery_document: ?string, reason: ?string}  $f
     * @return int the change-log row
     */
    public function change(int $id, array $f, int $staffId): int
    {
        return $this->withSerialLock((string) $f['battery_serial_number'], fn () => DB::transaction(function () use ($id, $f, $staffId) {
            $old = $this->locked($id);
            if ((int) $old->status !== 1) {
                throw new BatteryRefused('Only an active battery can be changed.');
            }
            $reason = trim((string) ($f['reason'] ?? ''));
            if ($reason === '' && self::needsReason((string) $old->purchase_date)) {
                throw new BatteryRefused('This battery is less than 1.5 years old: give the reason for changing it.');
            }
            if (BatteryQuery::normalSerial((string) $f['battery_serial_number']) === BatteryQuery::normalSerial((string) $old->battery_serial_number)) {
                throw new BatteryRefused('The new battery has the same serial number as the one fitted now.');
            }
            $this->refuseTaken(null, (string) $f['battery_serial_number'], $id);

            $now = now()->format('Y-m-d H:i:s');
            $log = (int) DB::table('battery_change_log')->insertGetId([
                'battery_id' => $old->battery_id, 'vehicle_id' => $old->vehicle_id, 'battery_model_id' => $old->battery_model_id,
                'battery_make_id' => $old->battery_make_id, 'odo_meter' => $old->odo_meter, 'purchase_date' => $old->purchase_date,
                'battery_serial_number' => $old->battery_serial_number, 'rate' => $old->rate, 'battery_document' => $old->battery_document,
                'old_created_by' => $old->created_by, 'old_added_date' => $old->added_date, 'old_status' => $old->status,
                'created_by' => $staffId, 'remarks' => $reason, 'created_at' => $now, 'updated_at' => $now,
            ], 'id');

            DB::table('battery')->where('battery_id', $id)->update([
                'battery_model_id' => (int) $f['battery_model_id'], 'battery_make_id' => (int) $f['battery_make_id'],
                'odo_meter' => trim((string) $f['odo_meter']), 'purchase_date' => (string) $f['purchase_date'],
                'battery_serial_number' => trim((string) $f['battery_serial_number']), 'battery_document' => (string) ($f['battery_document'] ?? ''),
                // the old battery's rate is in the log; the trust-vehicle form shows this one, and the new price is not asked
                // M6 (owner, 2026-11-27): the new battery waits for approval (CI3 left an approved one approved)
                'rate' => null, 'battery_approval_status' => 0, 'created_by' => $staffId, 'added_date' => $now,
            ]);

            return $log;
        }));
    }

    /**
     * Two saves of one serial number (on different vehicles or batteries) take turns: a named lock on the normalised
     * serial, held until the transaction inside has committed, so both cannot find it free.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function withSerialLock(string $serial, callable $work): mixed
    {
        $name = 'battery-serial:'.md5(BatteryQuery::normalSerial($serial));
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 5) AS got', [$name])->got !== 1) {
            throw new BatteryRefused('Another save of this serial number is in progress; try again in a moment.');
        }
        try {
            return $work();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }

    /** @return array<string, mixed> */
    private function values(array $f): array
    {
        return [
            'vehicle_id' => (int) $f['vehicle_id'], 'battery_model_id' => (int) $f['battery_model_id'], 'battery_make_id' => (int) $f['battery_make_id'],
            'odo_meter' => trim((string) $f['odo_meter']), 'purchase_date' => (string) $f['purchase_date'],
            'battery_serial_number' => trim((string) $f['battery_serial_number']),
        ];
    }

    private function locked(int $id): object
    {
        return DB::table('battery')->where('battery_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
    }

    /** Serialises adds and moves onto one vehicle, so two at once cannot both find it free. */
    private function lockVehicle(int $vehicleId): void
    {
        DB::table('vehicle')->where('vehicle_id', $vehicleId)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
    }

    /**
     * BT1: the vehicle (when given) has no other active battery; the serial is on no other active battery, unless it is
     * the battery's own saved serial (32 serials are on two active batteries today; an edit that keeps it is allowed).
     */
    private function refuseTaken(?int $vehicleId, string $serial, ?int $except, ?string $ownSerial = null): void
    {
        if ($vehicleId !== null && app(BatteryQuery::class)->activeOn($vehicleId, $except) !== null) {
            throw new BatteryRefused('This vehicle already has an active battery; use Change battery on it.');
        }
        $normal = BatteryQuery::normalSerial($serial);
        if ($normal === '' || ($ownSerial !== null && BatteryQuery::normalSerial($ownSerial) === $normal)) {
            return;
        }
        // safe-sql: SERIAL_SQL is a constant around a fixed column name; the serial is bound
        $taken = DB::table('battery')->where('status', 1)->when($except !== null, fn ($q) => $q->where('battery_id', '!=', $except))
            ->whereRaw(sprintf(BatteryQuery::SERIAL_SQL, 'battery_serial_number').' = ?', [$normal])->exists();
        if ($taken) {
            throw new BatteryRefused('Another active battery has this serial number.');
        }
    }
}
