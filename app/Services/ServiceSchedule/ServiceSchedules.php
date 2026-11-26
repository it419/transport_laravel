<?php

namespace App\Services\ServiceSchedule;

use App\Queries\ServiceSchedule\ServiceScheduleQuery;
use Illuminate\Support\Facades\DB;

/**
 * Writes vehicle_service_schedule, ported from CI3 ServiceSchedule::save_service_schedule: one row per vehicle,
 * updated when it exists, added otherwise; an empty interval is NULL ("not set"). Only vehicles the schedule page
 * lists for the category are written (decision SS3: CI3 trusted any posted vehicle id), within the user's academies
 * (H7). A vehicle with no interval set and no row yet gets none (SS11).
 */
final class ServiceSchedules
{
    /**
     * @param  array<int, array<string, int|null>>  $rows  vehicle_id => interval column => whole number or null
     * @param  list<int>|null  $academies  only vehicles of these academies (the user's, H7); null = every academy
     * @return int vehicles whose row was updated or added
     */
    public function save(int $category, array $rows, ?array $academies = null): int
    {
        $allowed = DB::table('vehicle')
            ->where('hold_type', 0)->where('vehicle_approval_status', 1)->where('vehicle_type', 1)
            ->where('vehicle_sub_type', $category)
            ->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->whereIn('vehicle_id', array_map('intval', array_keys($rows)))
            ->pluck('vehicle_id')->map(fn ($id) => (int) $id)->all();

        $now = now()->format('Y-m-d H:i:s');

        return DB::transaction(function () use ($rows, $allowed, $now) {
            $written = 0;
            // Two saves at once wait for each other here, so neither adds a second row for a vehicle (no unique key).
            DB::table('vehicle')->whereIn('vehicle_id', $allowed)->lockForUpdate()->pluck('vehicle_id');

            foreach ($allowed as $vehicleId) {
                $values = ['updated_at' => $now];
                foreach (ServiceScheduleQuery::INTERVALS as $column) {
                    $values[$column] = isset($rows[$vehicleId][$column]) ? (int) $rows[$vehicleId][$column] : null;
                }

                $updated = DB::table('vehicle_service_schedule')->where('vehicle_id', $vehicleId)->update($values);
                // A vehicle with nothing set gets no row (CI3 added an empty one, which put it in every due list).
                $empty = array_filter(array_intersect_key($values, array_flip(ServiceScheduleQuery::INTERVALS)), fn ($v) => $v !== null) === [];
                if ($updated === 0 && ! $empty && ! DB::table('vehicle_service_schedule')->where('vehicle_id', $vehicleId)->exists()) {
                    DB::table('vehicle_service_schedule')->insert(['vehicle_id' => $vehicleId, 'created_at' => $now] + $values);
                    $updated = 1;
                }
                $written += $updated > 0 ? 1 : 0;
            }

            return $written;
        });
    }
}
