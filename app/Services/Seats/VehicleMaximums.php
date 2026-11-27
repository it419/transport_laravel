<?php

namespace App\Services\Seats;

use App\Support\LegacyIds;
use Illuminate\Support\Facades\DB;

/**
 * A vehicle's maximum drivers and conductors (CI3 add_vehicle_max_conductor_driver, Ajax getVehicleDetails,
 * save_vehicle_max_conductor_driver; SC3): 4 when none is saved (or it is 0 / empty, as CI3's "?: 4"); saving updates
 * each table's row or creates it. Neither table has AUTO_INCREMENT locally: ids come from LegacyIds.
 */
class VehicleMaximums
{
    public const DEFAULT = 4;

    /** @return array{drivers: int, conductors: int} */
    public function of(int $vehicle): array
    {
        $drivers = (int) DB::table('vehicle_driver_max_count')->where('vehicle_id', $vehicle)->orderBy('id')->value('max_driver_allowed');
        $conductors = (int) DB::table('vehicle_conductor_max_count')->where('vehicle_id', $vehicle)->orderBy('id')->value('max_conductor_allowed');

        return ['drivers' => $drivers ?: self::DEFAULT, 'conductors' => $conductors ?: self::DEFAULT];
    }

    public function save(int $vehicle, int $drivers, int $conductors): void
    {
        LegacyIds::transaction(['vehicle_conductor_max_count', 'vehicle_driver_max_count'], function () use ($vehicle, $drivers, $conductors) {
            foreach ([['vehicle_driver_max_count', 'max_driver_allowed', $drivers], ['vehicle_conductor_max_count', 'max_conductor_allowed', $conductors]] as [$table, $column, $value]) {
                $row = DB::table($table)->where('vehicle_id', $vehicle)->orderBy('id')->lockForUpdate()->first();
                if ($row !== null) {
                    DB::table($table)->where('id', $row->id)->update([$column => $value]);
                } else {
                    DB::table($table)->insert(['id' => LegacyIds::next($table, 'id'), 'vehicle_id' => $vehicle, $column => $value]); // CI3's insert: these two only
                }
            }
        });
    }
}
