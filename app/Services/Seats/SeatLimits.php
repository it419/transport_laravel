<?php

namespace App\Services\Seats;

use App\Queries\Seats\SeatQuery;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Seat limits (CI3 save_ / update_*_seat_control, change_status, delete_row) in CI3's row shapes: one limit per academy
 * for every kind (CI3: vehicles by academy, conductors and drivers by zone and academy); the approve switch (SC2);
 * delete as CI3 (the row goes).
 */
class SeatLimits
{
    /** @param array<string, mixed> $f zone_id, academy_id and the kind's limit fields */
    /** @param bool $byAdmin M2 (owner, 2026-11-27): an approved limit is edited by admins only */
    public function save(string $kind, ?int $id, array $f, bool $byAdmin = false): int
    {
        $k = SeatQuery::kind($kind);
        $row = ['zone_id' => (int) $f['zone_id'], 'academy_id' => (int) $f['academy_id']];
        foreach (array_keys($k['fields']) as $field) {
            $row[$field] = (int) $f[$field];
        }

        return DB::transaction(function () use ($k, $id, $row, $byAdmin) {
            if ($id !== null) {
                $current = DB::table($k['table'])->where($k['key'], $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
                self::refuseApproved($current, $byAdmin);
            }
            // M13: the rows are read and locked (not "exists (… for update)"), so the lock is not in doubt
            $taken = DB::table($k['table'])->where('academy_id', $row['academy_id'])->when($id !== null, fn ($q) => $q->where($k['key'], '!=', $id))->lockForUpdate()->first();
            if ($taken !== null) {
                throw new SeatRefused('This academy already has a limit; edit that one.');
            }
            if ($id === null) {
                return (int) DB::table($k['table'])->insertGetId($row + ['added_date' => now()->format('Y-m-d H:i:s'), 'status' => 1], $k['key']);
            }
            DB::table($k['table'])->where($k['key'], $id)->update($row);

            return $id;
        }, 3); // two first adds into an empty table can deadlock on the gap lock: retried, the second is then refused
    }

    public function setApproved(string $kind, int $id, bool $approved): void
    {
        $k = SeatQuery::kind($kind);
        DB::table($k['table'])->where($k['key'], $id)->update(['approve' => $approved ? 1 : 0]);
    }

    public function delete(string $kind, int $id, bool $byAdmin = false): void
    {
        $k = SeatQuery::kind($kind);
        DB::transaction(function () use ($k, $id, $byAdmin) {
            $current = DB::table($k['table'])->where($k['key'], $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            self::refuseApproved($current, $byAdmin);
            DB::table($k['table'])->where($k['key'], $id)->delete();
        });
    }

    /** M2 (owner, 2026-11-27): once approved, a limit is changed or removed by admins only (CI3 let anyone with the slug). */
    public static function editable(object $limit, bool $byAdmin): bool
    {
        return $byAdmin || (int) $limit->approve !== 1;
    }

    private static function refuseApproved(object $limit, bool $byAdmin): void
    {
        if (! self::editable($limit, $byAdmin)) {
            throw new SeatRefused('This limit is approved: only an admin can change or delete it.');
        }
    }
}
