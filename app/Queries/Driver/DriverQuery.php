<?php

namespace App\Queries\Driver;

use App\Queries\AcademyRows;
use App\Services\Driver\RecordFixes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Driver Management reads (CI3 Driver: driver_listing, discontinued_driver_listing, download_driver, view_driver,
 * assign_driver, assign_trust_driver), each in one query. The vehicle shown is the contract vehicle that really has the
 * driver (as Conductor, CN2), not the flag; licences are flagged by their transport validity (DR4). Everything is
 * limited to the given academies (null = every academy, [] = none).
 */
class DriverQuery
{
    public const PER_PAGE = 25;

    /** Days before the transport licence's end that it reads "ends soon". */
    public const SOON_DAYS = 30;

    private const ON_VEHICLE = 'FROM vehicle v WHERE v.vehicle_type = 2 AND v.driver_id = d.driver_id AND v.assign_driver = 1';

    private const TRANSPORT_DOE = "STR_TO_DATE(NULLIF(d.transport_doe, ''), '%Y-%m-%d')";

    public static function approvalLabel(mixed $status): string
    {
        return (int) $status === 1 ? 'Approved' : 'Not approved';
    }

    /** 'expired', 'soon' (within SOON_DAYS), 'valid' or 'unknown' for a transport licence end date (yyyy-mm-dd text). */
    public static function licenceState(?string $transportDoe): string
    {
        $day = trim((string) $transportDoe);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
            return 'unknown';
        }
        $today = now()->toDateString();

        return match (true) {
            $day < $today => 'expired',
            $day <= now()->addDays(self::SOON_DAYS)->toDateString() => 'soon',
            default => 'valid',
        };
    }

    /**
     * @param  array{status?: int, academy?: ?int, approval?: ?int, assigned?: ?string, search?: ?string, licence?: ?string}  $f
     */
    public function list(?array $academies, array $f = []): Builder
    {
        $status = (int) ($f['status'] ?? 1);
        $today = now()->toDateString();

        return $this->drivers($academies)->where('d.status', $status)
            ->when($status === 1, fn ($q) => $q->where(fn ($w) => $w->whereNull('d.is_deleted')->orWhere('d.is_deleted', 0)))
            ->when($f['academy'] ?? null, fn ($q, $v) => $q->where('d.academy_id', $v))
            ->when(isset($f['approval']) && $f['approval'] !== null && $f['approval'] !== '', fn ($q) => $q->where('d.driver_approval_status', (int) $f['approval']))
            // safe-sql: ON_VEHICLE and TRANSPORT_DOE are this class's constants; the days are bound
            ->when(($f['assigned'] ?? null) === 'yes', fn ($q) => $q->whereRaw('EXISTS (SELECT 1 '.self::ON_VEHICLE.')'))
            ->when(($f['assigned'] ?? null) === 'no', fn ($q) => $q->whereRaw('NOT EXISTS (SELECT 1 '.self::ON_VEHICLE.')'))
            ->when(($f['licence'] ?? null) === 'expired', fn ($q) => $q->whereRaw(self::TRANSPORT_DOE.' < ?', [$today]))
            ->when(($f['licence'] ?? null) === 'soon', fn ($q) => $q->whereRaw(self::TRANSPORT_DOE.' BETWEEN ? AND ?', [$today, now()->addDays(self::SOON_DAYS)->toDateString()]))
            ->when(trim((string) ($f['search'] ?? '')) !== '', function ($q) use ($f) {
                $like = '%'.addcslashes(trim((string) $f['search']), '%_\\').'%';
                $q->where(fn ($w) => $w->where('d.name', 'like', $like)->orWhere('d.license_number', 'like', $like)->orWhere('d.contact_number', 'like', $like));
            })
            ->orderByDesc('d.added_date')->orderByDesc('d.driver_id');
    }

    public function find(int $id, ?array $academies): ?object
    {
        return $this->drivers($academies)->where('d.driver_id', $id)->first();
    }

    /** The driver's photo from the licence lookup (base64), read only when shown. */
    public function photo(int $id): ?string
    {
        $photo = DB::table('driver')->where('driver_id', $id)->value('profile_image');

        return $photo !== null && $photo !== '' ? (string) $photo : null;
    }

    /**
     * CI3 download_driver's rows: every driver of the user's academies (any status, as CI3), CI3's columns; the assigned
     * vehicle is the contract vehicle that has the driver (CI3 joined any vehicle whose driver_id matched, so a trust
     * vehicle's staff driver with the same number was shown too).
     *
     * @param  array{academy?: ?int, approval?: ?int}  $f
     * @return list<array<string, string>>
     */
    public function csvRows(?array $academies, array $f): array
    {
        return $this->drivers($academies)
            ->when($f['academy'] ?? null, fn ($q, $v) => $q->where('d.academy_id', $v))
            ->when(isset($f['approval']) && $f['approval'] !== null && $f['approval'] !== '', fn ($q) => $q->where('d.driver_approval_status', (int) $f['approval']))
            ->orderBy('d.driver_id')->get()
            ->map(fn ($r) => [
                'Zone Name' => $r->zone ?? 'NA', 'Academy Name' => $r->academy ?? 'NA', 'Adhaar Number' => (string) $r->adhaar_number, 'Driver Name' => (string) $r->name,
                'License Number' => (string) $r->license_number, 'Father Name' => (string) $r->father_or_husband_name, 'DOB' => (string) $r->dob,
                'Contact Number' => (string) $r->contact_number, 'Address' => (string) $r->permanent_address, 'Transport DOE' => (string) $r->transport_doe,
                'Vehicle Classes' => (string) $r->vehicle_classes, 'Assigned Vehicle' => (string) ($r->rc_number ?? ''),
                'Status' => match ((int) $r->driver_approval_status) {
                    1 => 'Approved', 0 => 'Not Approved', default => 'NA'
                },
            ])->all();
    }

    /** @return array<int, string> approved, active drivers of the user's academies on no contract vehicle, "NAME (licence)" */
    public function assignableDrivers(?array $academies): array
    {
        return DB::table('driver as d')->where('d.status', 1)->where('d.driver_approval_status', 1)
            ->where(fn ($w) => $w->whereNull('d.is_deleted')->orWhere('d.is_deleted', 0))
            // safe-sql: ON_VEHICLE is this class's constant
            ->whereRaw('NOT EXISTS (SELECT 1 '.self::ON_VEHICLE.')')
            ->when($academies !== null, fn ($q) => $q->whereIn('d.academy_id', $academies))
            ->orderBy('d.name')->orderBy('d.driver_id')->get(['d.driver_id', 'd.name', 'd.license_number'])
            ->mapWithKeys(fn ($d) => [(int) $d->driver_id => trim((string) $d->name).' ('.trim((string) $d->license_number).')'])->all();
    }

    /**
     * Approved, active contract vehicles with the driver on each, by the vehicle's own link (a link to a driver row that
     * is gone still counts).
     *
     * @return array<int, array{rc: string, driver_id: ?int, driver: ?string}>
     */
    public function contractVehicles(?array $academies): array
    {
        return DB::table('vehicle as v')->leftJoin('driver as d', 'd.driver_id', '=', 'v.driver_id')
            ->where('v.vehicle_type', 2)->where('v.vehicle_approval_status', 1)->where('v.status', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->orderBy('v.rc_number')->orderBy('v.vehicle_id')->get(['v.vehicle_id', 'v.rc_number', 'v.driver_id as linked', 'v.assign_driver', 'd.name'])
            ->mapWithKeys(function ($v) {
                $on = (int) $v->assign_driver === 1 && (int) $v->linked > 0 ? (int) $v->linked : null;

                return [(int) $v->vehicle_id => ['rc' => (string) $v->rc_number, 'driver_id' => $on,
                    'driver' => $on === null ? null : ($v->name !== null ? (string) $v->name : 'a removed driver (#'.$on.')')]];
            })->all();
    }

    /** @return array<int, string> active staff drivers (role 5) on no vehicle, of the user's academies */
    public function trustDrivers(?array $academies): array
    {
        return DB::table('staff as s')->where('s.role_id', 5)->where('s.status', 1)->where('s.assign_staff', 0)
            ->when($academies !== null, fn ($q) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('staff_academy as sa')->whereColumn('sa.staff_id', 's.staff_id')
                ->where('sa.status', 1)->whereIn('sa.academy_id', $academies)))
            ->orderBy('s.first_name')->orderBy('s.staff_id')
            ->get(['s.staff_id', DB::raw("COALESCE(NULLIF(TRIM(CONCAT(IFNULL(s.first_name, ''), ' ', IFNULL(s.last_name, ''))), ''), s.username) AS name")])
            ->mapWithKeys(fn ($s) => [(int) $s->staff_id => (string) $s->name])->all();
    }

    /** @return array<int, string> approved, active trust vehicles "In Working" with no driver, of the user's academies */
    public function trustVehicles(?array $academies): array
    {
        return DB::table('vehicle')->where('vehicle_type', 1)->where('vehicle_approval_status', 1)->where('status', 1)->where('vehicle_status', 'In Working')
            ->where('assign_driver', 0)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->orderBy('rc_number')->orderBy('vehicle_id')->pluck('rc_number', 'vehicle_id')->mapWithKeys(fn ($rc, $id) => [(int) $id => (string) $rc])->all();
    }

    /** @return list<object> trust vehicles of the user's academies with a staff driver on them (vehicle_id, rc_number, staff_id, name) */
    public function trustAssigned(?array $academies): array
    {
        return DB::table('vehicle as v')->join('staff as s', 's.staff_id', '=', 'v.driver_id')
            ->where('v.vehicle_type', 1)->where('v.assign_driver', 1)->where('v.driver_id', '>', 0)
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->orderBy('v.rc_number')
            ->get(['v.vehicle_id', 'v.rc_number', 's.staff_id', DB::raw("COALESCE(NULLIF(TRIM(CONCAT(IFNULL(s.first_name, ''), ' ', IFNULL(s.last_name, ''))), ''), s.username) AS name")])
            ->all();
    }

    /** @return array<int, string> active zones of the user's academies, by name */
    public function zoneChoices(?array $academies): array
    {
        $zoneIds = $academies === null ? null : DB::table('academy')->whereIn('academy_id', $academies)->pluck('zone_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

        return DB::table('zone')->where('status', 1)->when($zoneIds !== null, fn ($q) => $q->whereIn('zone_id', $zoneIds))
            ->orderBy('zone')->orderBy('id')->get(['zone_id', 'zone'])->unique('zone_id')->mapWithKeys(fn ($z) => [(int) $z->zone_id => trim((string) $z->zone)])->all();
    }

    /** @return array<int, string> active academies of the user's (of a zone when given), by name */
    public function academyChoices(?array $academies, ?int $zone = null): array
    {
        return DB::table('academy')->where('status', 1)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->when($zone !== null, fn ($q) => $q->where('zone_id', $zone))->orderBy('academy')->orderBy('id')->get(['academy_id', 'academy'])
            ->unique('academy_id')->mapWithKeys(fn ($a) => [(int) $a->academy_id => trim((string) $a->academy)])->all();
    }

    /**
     * DR3: active drivers and conductors marked assigned while no contract vehicle has them (CI3's page listed every
     * active one; the flag of one really on a vehicle is not offered).
     *
     * @return list<object> type, id, name, detail, academy
     */
    public function staleFlags(): array
    {
        $people = [];
        foreach (RecordFixes::PEOPLE as $type => [$table, $key, $flag, $name, $link]) {
            $detail = $type === 'driver' ? 'p.license_number' : 'p.conductor_adhaar_number';
            $rows = DB::table($table.' as p')->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'p.academy_id')
                ->where('p.status', 1)->where('p.'.$flag, 1)
                // safe-sql: table, key, flag, name, link and detail come from RecordFixes::PEOPLE and this method's literals
                ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('vehicle as v')->where('v.vehicle_type', 2)->whereColumn('v.'.$link, 'p.'.$key)->where('v.'.$flag, 1))
                ->orderBy('p.'.$name)->get([DB::raw('p.'.$key.' AS id'), DB::raw('p.'.$name.' AS name'), DB::raw($detail.' AS detail'), 'a.academy']);
            foreach ($rows as $row) {
                $row->type = $type;
                $people[] = $row;
            }
        }

        return $people;
    }

    /** DR3: a fuel transaction table's rows that CI3's page offered (settled or not), by vehicle number, newest first. */
    public function transactions(string $table, string $search): Builder
    {
        abort_unless(in_array($table, RecordFixes::TRANSACTIONS, true), 404);
        [$vehicle, $date, $type] = $table === 'hp_transactions' ? ['vehicleNo', 'transactionDate', 'transactionType'] : ['VehicleNoCard', 'TxnDate', 'TxnType'];

        return DB::table($table)->where(fn ($w) => $w->whereNull('is_settled')->orWhere('is_settled', '1'))
            ->when(trim($search) !== '', fn ($q) => $q->where($vehicle, 'like', '%'.addcslashes(trim($search), '%_\\').'%'))
            ->orderByDesc('id')->select(['id', $vehicle.' as vehicle_no', $date.' as txn_date', $type.' as txn_type', 'is_settled']);
    }

    /** Drivers (without the photo, ~10 KB each) with zone and academy names and the contract vehicle they are on. */
    private function drivers(?array $academies): Builder
    {
        $zones = DB::table('zone as z1')->select(['z1.zone_id', 'z1.zone'])
            ->whereRaw('z1.id = (SELECT z2.id FROM zone z2 WHERE z2.zone_id = z1.zone_id ORDER BY z2.status DESC, z2.id ASC LIMIT 1)');
        $columns = ['driver_id', 'driver_client_id', 'zone_id', 'academy_id', 'contact_number', 'adhaar_number', 'license_number', 'state', 'name', 'permanent_address',
            'permanent_zip', 'temporary_address', 'temporary_zip', 'citizenship', 'ola_name', 'ola_code', 'gender', 'father_or_husband_name', 'dob', 'doe',
            'transport_doe', 'doi', 'transport_doi', 'has_image', 'blood_group', 'vehicle_classes', 'initial_doi', 'assign_driver', 'dl_document', 'adhaar_document',
            'police_verification_document', 'driver_performa', 'gate_entry', 'any_other_driver_document', 'prev_driver_id', 'prev_vehicle_id', 'driver_approval_status',
            'created_by', 'status', 'added_date', 'discontinue_date', 'discontinue_reason', 'is_deleted', 'delete_remark', 'continue_count'];

        return DB::table('driver as d')
            ->leftJoinSub($zones, 'z', 'z.zone_id', '=', 'd.zone_id')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'd.academy_id')
            ->select([...array_map(fn ($c) => 'd.'.$c, $columns), 'z.zone', 'a.academy'])
            // safe-sql: ON_VEHICLE is this class's constant
            ->selectRaw('(SELECT v.vehicle_id '.self::ON_VEHICLE.' ORDER BY v.vehicle_id LIMIT 1) AS vehicle_id')
            ->selectRaw('(SELECT v.rc_number '.self::ON_VEHICLE.' ORDER BY v.vehicle_id LIMIT 1) AS rc_number')
            ->when($academies !== null, fn ($q) => $q->whereIn('d.academy_id', $academies));
    }
}
