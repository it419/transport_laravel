<?php

namespace App\Services\Gps;

use Illuminate\Support\Facades\DB;

/** Who may see which vehicles on the GPS pages (CI3 Gpsaccess: gps_full_access, gps_staff_vehicle_access). */
final class GpsAccess
{
    /** Staff the access form's picker shows at a time. */
    public const STAFF_PAGE = 20;

    /**
     * The access form's staff picker: active staff (whom a new grant may go to, as CI3's list) found by name or employee
     * ID, one page at a time, so the form never carries every staff member (performance P11). By name, as the old list.
     *
     * @return list<array{id: int, name: string, hint: string}>
     */
    public function searchStaff(string $term): array
    {
        $like = '%'.addcslashes(trim($term), '%_\\').'%';

        return DB::table('staff')->where('status', 1)
            ->when(trim($term) !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like])->orWhere('employee_id', 'like', $like)))
            ->orderBy('first_name')->orderBy('last_name')->orderBy('staff_id')->limit(self::STAFF_PAGE)
            ->get(['staff_id', 'first_name', 'last_name', 'employee_id'])
            ->map(fn ($s) => ['id' => (int) $s->staff_id, 'name' => trim($s->first_name.' '.$s->last_name), 'hint' => trim((string) $s->employee_id)])->all();
    }

    /** May a new grant go to this staff member (active, as the old list offered)? */
    public function staffChoosable(int $staffId): bool
    {
        return DB::table('staff')->where('staff_id', $staffId)->where('status', 1)->exists();
    }

    /**
     * Vehicles that can be given: active, approved and still in service (CI3 Gpsaccess::add), by RC.
     *
     * @return list<object{vehicle_id: int, rc_number: string, academy_id: int, academy: ?string}>
     */
    public function offerable(): array
    {
        return DB::table('vehicle as v')->leftJoin('academy as a', 'a.academy_id', '=', 'v.academy_id')
            ->where('v.status', 1)->where('v.vehicle_approval_status', 1)->where('v.hold_type', 0)
            ->orderBy('v.rc_number')->orderBy('v.vehicle_id')
            ->get(['v.vehicle_id', 'v.rc_number', 'v.academy_id', 'a.academy'])
            ->unique('vehicle_id')->values()->all();
    }

    /** @return array{full: bool, vehicle_ids: list<int>} */
    public function of(int $staffId): array
    {
        return [
            'full' => DB::table('gps_full_access')->where('staff_id', $staffId)->exists(),
            'vehicle_ids' => DB::table('gps_staff_vehicle_access')->where('staff_id', $staffId)->orderBy('id')
                ->pluck('vehicle_id')->map(fn ($id) => (int) $id)->all(),
        ];
    }

    /** Replaces what the staff member had, in one transaction (CI3 deleted and inserted without one). Full access wins. */
    public function save(int $staffId, bool $full, array $vehicleIds, int $by): void
    {
        DB::transaction(function () use ($staffId, $full, $vehicleIds, $by) {
            $this->remove($staffId);
            $now = now()->toDateTimeString();
            if ($full) {
                DB::table('gps_full_access')->insert(['staff_id' => $staffId, 'created_by' => $by, 'created_at' => $now]);

                return;
            }
            foreach (array_values(array_unique(array_map('intval', $vehicleIds))) as $vehicleId) {
                DB::table('gps_staff_vehicle_access')->insert(['staff_id' => $staffId, 'vehicle_id' => $vehicleId, 'created_by' => $by, 'created_at' => $now]);
            }
        });
    }

    public function remove(int $staffId): void
    {
        DB::table('gps_full_access')->where('staff_id', $staffId)->delete();
        DB::table('gps_staff_vehicle_access')->where('staff_id', $staffId)->delete();
    }

    /** Staff with full access or a vehicle list, by name (CI3 gps_access). */
    public function holders(): array
    {
        return DB::table('staff as s')
            ->select('s.staff_id', 's.first_name', 's.last_name', 's.employee_id', 's.status')
            ->selectSub(DB::table('gps_full_access as f')->selectRaw('count(*)')->whereColumn('f.staff_id', 's.staff_id'), 'full_access')
            ->selectSub(DB::table('gps_staff_vehicle_access as v')->selectRaw('count(*)')->whereColumn('v.staff_id', 's.staff_id'), 'vehicle_count')
            ->whereIn('s.staff_id', DB::table('gps_full_access')->select('staff_id')->union(DB::table('gps_staff_vehicle_access')->select('staff_id')))
            ->orderBy('s.first_name')->orderBy('s.last_name')->orderBy('s.staff_id')
            ->get()->all();
    }
}
