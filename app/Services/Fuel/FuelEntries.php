<?php

namespace App\Services\Fuel;

use App\Support\LegacyIds;
use Illuminate\Support\Facades\DB;

/**
 * Writes to issue_fuel (CI3 Petrolstation::save_issue_fuel / update_issue_fuel), in CI3's row shape: a receipt fills
 * qty_receive, rate, amount and the pump meter; an issue fills issue_to, its target (vehicle_id, generator_id or
 * att_type_id), qty_issue and the odometer or a reference in the meter column; the unused ids are 0 and the unused texts
 * ''. issue_id has no AUTO_INCREMENT locally (LegacyIds). An update keeps the creator and the date entered.
 *
 * $fields: station_id, issue_type ('1' receive / '2' issue), fuel_type, quantity, meter, and rate + amount (receive) or
 * issue_to + target_id (issue); validated.
 */
final class FuelEntries
{
    private const TARGET = ['Vehicles' => 'vehicle_id', 'Generators' => 'generator_id', 'Others' => 'att_type_id'];

    public function create(array $fields, int $staffId): int
    {
        return LegacyIds::insert('issue_fuel', 'issue_id', fn (int $id) => DB::table('issue_fuel')->insert(self::columns($fields) + [
            'issue_id' => $id, 'created_by' => $staffId, 'added_date' => now()->format('Y-m-d H:i:s'), 'status' => 1,
        ]));
    }

    public function update(int $id, array $fields): void
    {
        DB::table('issue_fuel')->where('issue_id', $id)->where('status', 1)
            ->update(self::columns($fields) + ['updated_date' => now()->format('Y-m-d H:i:s')]);
    }

    private static function columns(array $f): array
    {
        $receive = $f['issue_type'] === '1';
        $row = [
            'station_id' => (int) $f['station_id'], 'issue_type' => $f['issue_type'], 'fuel_type' => $f['fuel_type'],
            'issue_to' => $receive ? '' : $f['issue_to'], 'vehicle_id' => 0, 'generator_id' => 0, 'att_type_id' => 0,
            'qty_receive' => $receive ? trim($f['quantity']) : '', 'rate' => $receive ? trim($f['rate']) : '', 'amount' => $receive ? trim($f['amount']) : '',
            'qty_issue' => $receive ? '' : trim($f['quantity']), 'odo_meter_reading' => trim((string) ($f['meter'] ?? '')),
        ];
        if (! $receive) {
            $row[self::TARGET[$f['issue_to']]] = (int) $f['target_id'];
        }

        return $row;
    }
}
