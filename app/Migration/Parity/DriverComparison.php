<?php

namespace App\Migration\Parity;

use App\Queries\Driver\DriverQuery;
use Illuminate\Support\Facades\DB;

/**
 * Driver Management (CI3 Driver::driver_listing, discontinued_driver_listing, download_driver) against DriverQuery,
 * CI3's SQL run as written (values bound, zone and academy names as CI3's ApiModel picks them), as an admin sees it.
 */
final class DriverComparison implements Comparison
{
    public function __construct(private readonly DriverQuery $query) {}

    public function name(): string
    {
        return 'driver';
    }

    public function notes(): array
    {
        return [
            'Lists are compared as sets of rows: CI3 orders by the added time only.',
            'Keyword cases: Laravel also searches the mobile number, CI3 only the name and licence; rows Laravel finds by the mobile number alone (one discontinued driver has a name there) are left out.',
            'The vehicle column is compared where CI3 shows one (approved, flagged assigned, on a contract vehicle): Laravel shows the vehicle that has the driver whatever the flag, so it also shows the drivers CI3 flags unassigned.',
            'CSV: CI3 joined every vehicle whose driver_id matched (a driver on two vehicles, or a trust vehicle\'s staff driver with the same number, gave extra rows); its rows are compared once per driver, without the vehicle column.',
            'Laravel leaves deleted drivers off the active list; the data has none.',
        ];
    }

    public function run(): array
    {
        $zones = DB::table('zone')->orderByDesc('status')->orderBy('id')->get(['zone_id', 'zone'])->unique('zone_id')
            ->mapWithKeys(fn ($z) => [(int) $z->zone_id => (string) $z->zone])->all();
        $academies = DB::table('academy')->orderByRaw('status = 1 DESC')->orderBy('id')->get(['academy_id', 'academy'])->unique('academy_id')
            ->mapWithKeys(fn ($a) => [(int) $a->academy_id => (string) $a->academy])->all();
        $shape = fn ($r, ?string $zone, ?string $academy) => implode('|', [(int) $r->driver_id, $zone ?? 'NA', $academy ?? 'NA', (string) $r->name,
            (string) $r->license_number, (int) $r->driver_approval_status]);
        $columns = 'driver_id, zone_id, academy_id, name, license_number, driver_approval_status';
        $case = function (string $name, string $where, array $bindings, array $filters, ?string $keyword = null) use ($shape, $zones, $academies, $columns) {
            // safe-sql: $where is one of the fixed CI3 conditions below and $columns a literal; values are bound
            $legacy = collect(DB::select('SELECT '.$columns.' FROM driver WHERE 1=1 '.$where, $bindings))
                ->map(fn ($r) => $shape($r, $zones[(int) $r->zone_id] ?? null, $academies[(int) $r->academy_id] ?? null))->sort()->values()->all();
            $laravel = $this->query->list(null, $filters)->get()
                ->when($keyword !== null, fn ($rows) => $rows->filter(fn ($r) => stripos((string) $r->name, $keyword) !== false || stripos((string) $r->license_number, $keyword) !== false))
                ->map(fn ($r) => $shape($r, $r->zone, $r->academy))->sort()->values()->all();

            return ['case' => $name, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];
        };

        $academy = (int) DB::table('driver')->where('status', 1)->groupBy('academy_id')->orderByRaw('COUNT(*) DESC')->value('academy_id');
        $cases = [
            $case('active list', 'AND status=1', [], ['status' => 1]),
            $case('discontinued list', 'AND status=0', [], ['status' => 0]),
            $case('active, not approved', 'AND status=1 AND driver_approval_status=?', [0], ['status' => 1, 'approval' => 0]),
            $case('active, commonest academy', 'AND status=1 AND academy_id=?', [$academy], ['status' => 1, 'academy' => $academy]),
            $case('active, keyword "SINGH"', 'AND status=1 AND ( name LIKE ? OR license_number LIKE ? )', ['%SINGH%', '%SINGH%'], ['status' => 1, 'search' => 'SINGH'], 'SINGH'),
            $case('discontinued, keyword "SINGH"', 'AND status=0 AND ( name LIKE ? OR license_number LIKE ? )', ['%SINGH%', '%SINGH%'], ['status' => 0, 'search' => 'SINGH'], 'SINGH'),
        ];

        // the vehicle CI3 shows: approved, flagged assigned, and a contract vehicle with the driver (its first row)
        $legacy = collect(DB::select('SELECT driver_id FROM driver WHERE status=1 AND driver_approval_status=1 AND assign_driver=1'))
            ->map(function ($r) {
                $v = DB::select('SELECT rc_number FROM vehicle WHERE driver_id=? AND vehicle_type=?', [$r->driver_id, '2']);

                return $v === [] ? null : (int) $r->driver_id.'|'.$v[0]->rc_number;
            })->filter()->sort()->values()->all();
        $shown = $this->query->list(null, ['status' => 1])->get()->keyBy('driver_id');
        $laravel = collect($legacy)->map(fn ($l) => (int) explode('|', $l)[0])->map(fn ($id) => $id.'|'.($shown[$id]->rc_number ?? ''))->sort()->values()->all();
        $cases[] = ['case' => 'vehicle shown where CI3 shows one', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // CI3 download_driver: every driver (once each), without the vehicle column
        $legacy = collect(DB::select('SELECT d.driver_id, d.zone_id, d.academy_id, d.adhaar_number, d.name, d.license_number, d.father_or_husband_name, d.dob,
                d.contact_number, d.permanent_address, d.transport_doe, d.vehicle_classes, d.driver_approval_status, v.rc_number
                FROM driver d LEFT JOIN vehicle v ON d.driver_id = v.driver_id WHERE 1=1'))->unique('driver_id')
            ->map(fn ($r) => implode('|', [$zones[(int) $r->zone_id] ?? 'NA', $academies[(int) $r->academy_id] ?? 'NA', (string) $r->adhaar_number, (string) $r->name,
                (string) $r->license_number, (string) $r->father_or_husband_name, (string) $r->dob, (string) $r->contact_number, (string) $r->permanent_address,
                (string) $r->transport_doe, (string) $r->vehicle_classes, match ((int) $r->driver_approval_status) {
                    1 => 'Approved', 0 => 'Not Approved', default => 'NA'
                }]))
            ->sort()->values()->all();
        $laravel = collect($this->query->csvRows(null, []))->map(fn ($r) => implode('|', [$r['Zone Name'], $r['Academy Name'], $r['Adhaar Number'], $r['Driver Name'],
            $r['License Number'], $r['Father Name'], $r['DOB'], $r['Contact Number'], $r['Address'], $r['Transport DOE'], $r['Vehicle Classes'], $r['Status']]))
            ->sort()->values()->all();
        $cases[] = ['case' => 'CSV rows', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
