<?php

namespace App\Services\Parking;

use App\Queries\Parking\ParkingLocationQuery;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/** Writes parking_locations (CI3 Parkinglocation::save / update / delete). */
final class ParkingLocations
{
    public function create(string $name, string $latitude, string $longitude, string $type): int
    {
        return (int) DB::table('parking_locations')->insertGetId([
            'location_name' => trim($name),
            'latitude' => trim($latitude),
            'longitude' => trim($longitude),
            'type' => $type,
            'created_at' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function update(int $id, string $name, string $latitude, string $longitude, string $type): void
    {
        $changed = DB::table('parking_locations')->where('id', $id)->update([
            'location_name' => trim($name),
            'latitude' => trim($latitude),
            'longitude' => trim($longitude),
            'type' => $type,
        ]);
        if ($changed === 0 && ! DB::table('parking_locations')->where('id', $id)->exists()) {
            throw new RecordNotFoundException('Parking location not found');
        }
    }

    /**
     * Deletes a location no vehicle assignment lists (VP2: CI3 left dead ids in the assignments). The row is locked
     * first, and assignments lock the locations they save (ParkingAssignments), so the check and the delete can't
     * be overtaken.
     *
     * @throws InUseException
     */
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            if (DB::table('parking_locations')->where('id', $id)->lockForUpdate()->first(['id']) === null) {
                throw new RecordNotFoundException('Parking location not found');
            }
            // This read must stay the transaction's first plain read: under REPEATABLE READ its snapshot is then taken
            // after the lock above, so it sees any assignment that committed while we waited.
            $vehicles = (new ParkingLocationQuery)->usage()[$id] ?? [];
            if ($vehicles !== []) {
                throw new InUseException($vehicles);
            }
            DB::table('parking_locations')->where('id', $id)->delete();
        });
    }
}
