<?php

namespace App\Services\Driver;

use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * The admins' fix pages (decision DR3; CI3 Driver::unassign_driver_conductor + update_assign_status /
 * update_assign_conductor_status, update_transaction_status + update_hp_status / update_excel_status, which checked
 * nothing): clear an active driver's or conductor's stale assigned flag, and switch a fuel transaction between settled
 * (1) and not (NULL), CI3's toggle. Each change is recorded in lv_record_changes (action 'fix'), in the same transaction.
 */
class RecordFixes
{
    /** person type => [table, key, flag, name column, vehicle link column] */
    public const PEOPLE = [
        'driver' => ['driver', 'driver_id', 'assign_driver', 'name', 'driver_id'],
        'conductor' => ['conductor', 'conductor_id', 'assign_conductor', 'conductor_name', 'conductor_id'],
    ];

    public const TRANSACTIONS = ['hp_transactions', 'transaction_excel'];

    /** The flag only: one still on a contract vehicle is taken off there (that keeps the vehicle and the log right). */
    public function clearAssignFlag(string $type, int $id, int $by): void
    {
        [$table, $key, $flag, , $link] = self::PEOPLE[$type] ?? abort(404);
        DB::transaction(function () use ($table, $key, $flag, $link, $id, $by) {
            $row = DB::table($table)->where($key, $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            // D5: only what the page offers: an active person marked assigned
            if ((int) $row->status !== 1 || (int) ($row->is_deleted ?? 0) === 1) {
                throw new DriverRefused('Only an active driver or conductor is offered here.');
            }
            if ((int) $row->{$flag} !== 1) {
                throw new DriverRefused('This one is not marked assigned.');
            }
            $on = DB::table('vehicle')->where('vehicle_type', 2)->where($link, $id)->where($flag, 1)->value('rc_number');
            if ($on !== null) {
                throw new DriverRefused('Really on vehicle '.$on.': take them off the vehicle instead, so the vehicle is freed and logged.');
            }
            DB::table($table)->where($key, $id)->update([$flag => 0]);
            RecordChanges::record($table, $id, $flag, '1', '0', RecordChanges::FIX, $by);
        });
    }

    /**
     * D4: to the state the user asked for (settled '1', or not: NULL, CI3's two values), refused when it is already
     * there, so a double click or a stale list cannot undo a settlement.
     *
     * @return string|null the new value
     */
    public function setSettled(string $table, int $id, bool $settled, int $by): ?string
    {
        abort_unless(in_array($table, self::TRANSACTIONS, true), 404);

        return DB::transaction(function () use ($table, $id, $settled, $by) {
            $row = DB::table($table)->where('id', $id)->lockForUpdate()->first(['id', 'is_settled']) ?? throw new RecordNotFoundException;
            $old = $row->is_settled === null ? null : (string) $row->is_settled;
            if (($old === '1') === $settled) {
                throw new DriverRefused('Transaction '.$id.' is already marked '.($settled ? 'settled' : 'not settled').'.');
            }
            $new = $settled ? '1' : null;
            DB::table($table)->where('id', $id)->update(['is_settled' => $new]);
            RecordChanges::record($table, $id, 'is_settled', $old, $new, RecordChanges::FIX, $by);

            return $new;
        });
    }
}
