<?php

namespace App\Migration\Parity;

use App\Queries\StaffVan\StaffVanQuery;
use Illuminate\Support\Facades\DB;

/**
 * Staff in Van (CI3 Staffvan::staffvan_listing and staffvan_csv) against StaffVanQuery: the listing of every active row
 * (an admin's), each academy's (a non-admin of that academy), each vehicle's, and the CSV's rows (academy, staff,
 * vehicle, stoppage, distance, date). Compared as sets: CI3 orders by added_date alone (a date), so rows added the same
 * day may come in any order; Laravel adds the id.
 */
final class StaffVanComparison implements Comparison
{
    private const LEGACY = 'SELECT staffvan_id FROM staffvan WHERE status="1"';

    public function __construct(private readonly StaffVanQuery $query) {}

    public function name(): string
    {
        return 'staffvan';
    }

    public function notes(): array
    {
        return ['Compared as sets: CI3 orders by the added date only, so same-day rows may come in any order.'];
    }

    public function run(): array
    {
        $ids = fn (array $rows) => collect($rows)->map(fn ($r) => (int) $r->staffvan_id)->sort()->values()->all();
        $mine = fn (?array $allowed, ?int $academy = null, ?int $vehicle = null) => $this->query->listing($allowed, $academy, $vehicle)
            ->pluck('sv.staffvan_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        $all = $ids(DB::select(self::LEGACY));
        $cases = [['case' => 'listing: all', 'legacy' => count($all), 'laravel' => count($mine(null)), 'match' => $all === $mine(null)]];

        [$legacyCount, $laravelCount, $match] = [0, 0, true];
        foreach (DB::table('staffvan')->where('status', 1)->distinct()->pluck('academy_id')->map(fn ($a) => (int) $a) as $academy) {
            $legacy = $ids(DB::select(self::LEGACY.' AND academy_id IN (?)', [$academy]));
            $laravel = $mine([$academy]);
            [$legacyCount, $laravelCount, $match] = [$legacyCount + count($legacy), $laravelCount + count($laravel), $match && $legacy === $laravel];
        }
        $cases[] = ['case' => 'listing: per academy', 'legacy' => $legacyCount, 'laravel' => $laravelCount, 'match' => $match];

        [$legacyCount, $laravelCount, $match] = [0, 0, true];
        foreach (DB::table('staffvan')->where('status', 1)->distinct()->pluck('vehicle_id')->filter(fn ($v) => ctype_digit((string) $v))->map(fn ($v) => (int) $v) as $vehicle) {
            $legacy = $ids(DB::select(self::LEGACY.' AND vehicle_id = ?', [(string) $vehicle]));
            $laravel = $mine(null, vehicle: $vehicle);
            [$legacyCount, $laravelCount, $match] = [$legacyCount + count($legacy), $laravelCount + count($laravel), $match && $legacy === $laravel];
        }
        $cases[] = ['case' => 'listing: per vehicle', 'legacy' => $legacyCount, 'laravel' => $laravelCount, 'match' => $match];

        // CI3's CSV, every column: its per-row lookups write "NA" when the stoppage (or vehicle) is missing, the name otherwise
        $legacyCsv = collect(DB::select('SELECT a.academy, ma.staff_type, ma.emp_name, v.vehicle_id AS vehicle_found, c.category_name, v.rc_number,
                s.stoppage_id AS stoppage_found, st.state_name, di.district_name, bl.block_name, vi.village_name, s.stoppage_name, s.distance_from_academy, ma.added_date
            FROM staffvan ma LEFT JOIN vehicle v ON ma.vehicle_id = v.vehicle_id LEFT JOIN category c ON v.vehicle_sub_type = c.id
            LEFT JOIN academy a ON a.academy_id = ma.academy_id LEFT JOIN stoppage s ON s.stoppage_id = ma.stoppage_id
            LEFT JOIN state st ON s.state_id = st.state_id LEFT JOIN district di ON s.district_id = di.district_id
            LEFT JOIN block bl ON s.block_id = bl.block_id LEFT JOIN village vi ON s.village_id = vi.village_id WHERE ma.status = 1'))
            ->map(function ($r) {
                $place = fn ($name) => $r->stoppage_found === null ? 'NA' : (string) $name;

                return implode('|', [(string) $r->academy, (string) $r->staff_type, (string) $r->emp_name, $r->vehicle_found === null ? 'NA' : (string) $r->category_name,
                    (string) $r->rc_number, $place($r->state_name), $place($r->district_name), $place($r->block_name), $place($r->village_name),
                    (string) $r->stoppage_name, (string) $r->distance_from_academy, (string) $r->added_date]);
            })->sort()->values()->all();
        $laravelCsv = collect($this->query->exportRows(null))->map(fn ($r) => implode('|', $r))->sort()->values()->all();
        $cases[] = ['case' => 'CSV rows', 'legacy' => count($legacyCsv), 'laravel' => count($laravelCsv), 'match' => $legacyCsv === $laravelCsv];

        return $cases;
    }
}
