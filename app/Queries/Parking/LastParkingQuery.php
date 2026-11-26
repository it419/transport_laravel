<?php

namespace App\Queries\Parking;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Last-parking reports sent from the driver app (last_parking_apk; CI3 Parkinglocation::last_parking_*).
 * Staff who are not admins see the reports of their academies' vehicles (vehicle_academy, as CI3's list; decision
 * VP8 applies it to the report page and its actions too).
 */
final class LastParkingQuery
{
    public const STATES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];

    /** S3/local folder of the photos, as the app uploads them (CI3: uploads/refuel/parking_img/<name>). */
    public const PHOTOS = 'refuel/parking_img';

    /**
     * @param  list<int>|null  $onlyAcademies
     */
    public function listing(bool $archived = false, ?string $state = null, ?int $vehicleId = null, ?int $academyId = null, ?array $onlyAcademies = null, int $perPage = 25): LengthAwarePaginator
    {
        return $this->base($onlyAcademies)
            ->where('lp.status', $archived ? 0 : 1)
            ->when($state !== null, fn (Builder $q) => self::whereState($q, $state))
            ->when($vehicleId !== null, fn (Builder $q) => $q->where('lp.vehicle_id', $vehicleId))
            ->when($academyId !== null, fn (Builder $q) => $q->whereExists(fn ($e) => $e->from('vehicle_academy as va2')
                ->whereColumn('va2.vehicle_id', 'lp.vehicle_id')->where('va2.status', 1)->where('va2.academy_id', $academyId)))
            ->orderByDesc('lp.added_date')->orderByDesc('lp.park_id')
            ->paginate($perPage)
            ->through(fn ($row) => self::shape($row));
    }

    /** A report the user may see (live or archived), or null. */
    public function find(int $id, ?array $onlyAcademies = null): ?object
    {
        $row = $this->base($onlyAcademies)->where('lp.park_id', $id)->first();

        return $row ? self::shape($row) : null;
    }

    /** @param  list<int>|null  $onlyAcademies */
    public function pendingCount(?array $onlyAcademies = null): int
    {
        return self::whereState($this->scoped(DB::table('last_parking_apk as lp'), $onlyAcademies)->where('lp.status', 1), 'pending')->count();
    }

    /** @param  list<int>|null  $onlyAcademies  when the longest-waiting pending report was sent, or null */
    public function oldestPending(?array $onlyAcademies = null): ?string
    {
        return self::whereState($this->scoped(DB::table('last_parking_apk as lp'), $onlyAcademies)->where('lp.status', 1), 'pending')->min('lp.added_date');
    }

    /** @return list<object> the vehicle's latest live reports (VP13) */
    public function recentForVehicle(int $vehicleId, int $limit = 5): array
    {
        return $this->base(null)->where('lp.status', 1)->where('lp.vehicle_id', $vehicleId)
            ->orderByDesc('lp.added_date')->orderByDesc('lp.park_id')->limit($limit)->get()
            ->map(fn ($row) => self::shape($row))->all();
    }

    /** @return array<int, string> vehicles that have reports, for the filter */
    public function vehicleOptions(?array $onlyAcademies = null): array
    {
        return $this->scoped(DB::table('last_parking_apk as lp'), $onlyAcademies)
            ->join('vehicle as v', 'v.vehicle_id', '=', 'lp.vehicle_id')
            ->distinct()->orderBy('v.rc_number')->pluck('v.rc_number', 'lp.vehicle_id')->all();
    }

    private function base(?array $onlyAcademies): Builder
    {
        // One academy per report for display: the lowest of the vehicle's active vehicle_academy rows (CI3 joined all
        // of them and let GROUP BY pick one).
        $academy = DB::table('vehicle_academy')->where('status', 1)->groupBy('vehicle_id')->select('vehicle_id')->selectRaw('MIN(academy_id) AS academy_id');

        return $this->scoped(DB::table('last_parking_apk as lp'), $onlyAcademies)
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'lp.vehicle_id')
            ->leftJoin('parking_type as pt', 'pt.type_id', '=', 'lp.parking_type')
            ->leftJoin('staff as s', 's.staff_id', '=', 'lp.created_by')
            ->leftJoin('staff as appr', 'appr.staff_id', '=', 'lp.approved_by')
            ->leftJoinSub($academy, 'va', 'va.vehicle_id', '=', 'lp.vehicle_id')
            ->leftJoin('academy as a', 'a.academy_id', '=', 'va.academy_id')
            ->select(['lp.*', 'v.rc_number', 'pt.parking_type as parking_type_name', 'a.academy as academy_name',
                's.first_name as created_first', 's.last_name as created_last', 's.username as created_username',
                'appr.first_name as decided_first', 'appr.last_name as decided_last', 'appr.username as decided_username']);
    }

    /** @param  list<int>|null  $onlyAcademies */
    private function scoped(Builder $query, ?array $onlyAcademies): Builder
    {
        return $query->when($onlyAcademies !== null, fn (Builder $q) => $q->whereExists(fn ($e) => $e->from('vehicle_academy as vas')
            ->whereColumn('vas.vehicle_id', 'lp.vehicle_id')->where('vas.status', 1)->whereIn('vas.academy_id', $onlyAcademies)));
    }

    /** CI3: approved when is_approved = 1, else rejected when is_rejected = 1, else pending. */
    private static function whereState(Builder $query, string $state): Builder
    {
        return match ($state) {
            'approved' => $query->where('lp.is_approved', 1),
            'rejected' => $query->where(fn ($q) => $q->where('lp.is_approved', '!=', 1)->orWhereNull('lp.is_approved'))->where('lp.is_rejected', 1),
            default => $query->where(fn ($q) => $q->where('lp.is_approved', '!=', 1)->orWhereNull('lp.is_approved'))
                ->where(fn ($q) => $q->where('lp.is_rejected', '!=', 1)->orWhereNull('lp.is_rejected')),
        };
    }

    private static function shape(object $row): object
    {
        $row->park_id = (int) $row->park_id;
        $row->vehicle_id = (int) $row->vehicle_id;
        $row->state = (int) $row->is_approved === 1 ? 'approved' : ((int) $row->is_rejected === 1 ? 'rejected' : 'pending');
        $row->archived = (int) $row->status === 0;
        $row->created_by_name = self::name($row->created_first, $row->created_last, $row->created_username);
        $row->decided_by_name = $row->approved_by ? self::name($row->decided_first, $row->decided_last, $row->decided_username) : null;
        $row->photo = self::photoName($row->parking_img);

        return $row;
    }

    private static function name(?string $first, ?string $last, ?string $username): ?string
    {
        $name = trim(trim((string) $first).' '.trim((string) $last));

        return $name !== '' ? $name : ($username !== null && trim($username) !== '' ? trim($username) : null);
    }

    /** The photo's file name if it is a plain file name (served through the app, never a path; the types LegacyUploads serves), else null. */
    public static function photoName(?string $name): ?string
    {
        $name = trim((string) $name);

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,200}\.(?:jpe?g|png)$/i', $name) === 1 ? $name : null;
    }
}
