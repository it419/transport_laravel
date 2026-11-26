<?php

namespace App\Services\Fuel;

use App\Support\LegacyIds;
use Illuminate\Support\Facades\DB;

/**
 * Writes to petrol_station (CI3 Petrolstation::save_petrol_station / update_petrol_station). station_id has no
 * AUTO_INCREMENT locally, so ids come from LegacyIds. Unlike CI3, an update keeps the creator.
 *
 * $fields: zone_id, academy_id, station, contact_no, capacity, opening_bal, opening_meter, latitude, longitude (validated).
 */
final class Stations
{
    public function create(array $fields, int $staffId): int
    {
        return LegacyIds::insert('petrol_station', 'station_id', fn (int $id) => DB::table('petrol_station')->insert(self::columns($fields) + [
            'station_id' => $id, 'created_by' => $staffId, 'added_date' => now()->format('Y-m-d H:i:s'), 'status' => 1,
        ]));
    }

    public function update(int $id, array $fields): void
    {
        DB::table('petrol_station')->where('station_id', $id)->where('status', 1)
            ->update(self::columns($fields) + ['updated_date' => now()->format('Y-m-d H:i:s')]);
    }

    private static function columns(array $f): array
    {
        return [
            'zone_id' => (int) $f['zone_id'], 'academy_id' => (int) $f['academy_id'], 'station' => trim($f['station']), 'contact_no' => trim($f['contact_no']),
            'capacity' => trim($f['capacity']), 'opening_bal' => trim($f['opening_bal']), 'opening_meter' => trim($f['opening_meter']),
            'latitude' => trim($f['latitude']), 'longitude' => trim($f['longitude']),
        ];
    }
}
