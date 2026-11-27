<?php

namespace App\Queries\StaffVan;

use App\Queries\AcademyRows;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Staff in Van reads (CI3 Staffvan): active rows (status 1) of the user's academies (`$allowed` from StaffAcademies,
 * null for admins, [] sees nothing, as CI3's get_staff_by_academy_id), newest first. staffvan.vehicle_id is text in
 * CI3's schema; it is joined to vehicle as CI3 joins it (MySQL compares it as a number).
 */
final class StaffVanQuery
{
    public const PER_PAGE = 25;

    /** Stoppages the form's picker shows at a time. */
    public const STOPPAGE_PAGE = 20;

    /** CI3's staff types (add_staffvan.php). */
    public const TYPES = ['teaching' => 'Teaching', 'non-teaching' => 'Non-Teaching'];

    /** CI3's CSV columns (staffvan_csv), after "Sr No.". */
    public const CSV_HEADERS = ['Academy', 'Staff Type', 'Staff Name', 'Vehicle Sub Type', 'Vehicle', 'State', 'District', 'Block', 'Village', 'Stoppage', 'Distance From Academy', 'Added Date'];

    public function listing(?array $allowed, ?int $academy = null, ?int $vehicle = null): Builder
    {
        return $this->base($allowed)
            ->when($academy !== null, fn ($q) => $q->where('sv.academy_id', $academy))
            ->when($vehicle !== null, fn ($q) => $q->where('sv.vehicle_id', (string) $vehicle))
            ->orderByDesc('sv.added_date')->orderByDesc('sv.staffvan_id');
    }

    public function find(int $id, ?array $allowed): ?object
    {
        return $this->base($allowed)->where('sv.staffvan_id', $id)
            ->addSelect(['sv.created_by', 'sv.updated_date', DB::raw("TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) as created_by_name")])
            ->leftJoin('staff as c', 'c.staff_id', '=', 'sv.created_by')->first();
    }

    /** @return array<int, string> active academies of the user, by name (CI3's getAcademyList) */
    public function academyChoices(?array $allowed): array
    {
        return DB::table('academy')->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('academy')->pluck('academy', 'academy_id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return array<int, string> approved, not on hold, active vehicles of the user's active academies (CI3's add_staffvan, admins too) */
    public function vehicleChoices(?array $allowed): array
    {
        return DB::table('vehicle')->where('vehicle_approval_status', 1)->where('hold_type', 0)->where('status', 1)
            ->whereIn('academy_id', array_keys($this->academyChoices($allowed)))
            ->orderBy('rc_number')->pluck('rc_number', 'vehicle_id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return array<int, string> every approved vehicle (CI3's listing filter, not limited by academy) */
    public function vehicleFilter(): array
    {
        return DB::table('vehicle')->where('vehicle_approval_status', 1)
            ->orderBy('rc_number')->pluck('rc_number', 'vehicle_id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return array<int, string> stoppages of the user's academies, any status, as CI3's form */
    public function stoppageChoices(?array $allowed): array
    {
        return DB::table('stoppage')
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('stoppage_name')->pluck('stoppage_name', 'stoppage_id')->map(fn ($n) => trim((string) $n))->all();
    }

    /**
     * The form's stoppage picker: the same stoppages as stoppageChoices(), found by name, one page at a time, so the form
     * never carries thousands of them (performance P11). Ordered by name; the academy helps tell same-named stops apart.
     *
     * @param  list<int>|null  $allowed
     * @return list<array{id: int, name: string, academy: string}>
     */
    public function searchStoppages(string $term, ?array $allowed): array
    {
        if ($allowed === []) {
            return [];
        }
        $term = trim($term);

        return DB::table('stoppage as s')->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 's.academy_id')
            ->when($allowed !== null, fn ($q) => $q->whereIn('s.academy_id', $allowed))
            ->when($term !== '', fn ($q) => $q->where('s.stoppage_name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('s.stoppage_name')->orderBy('s.stoppage_id')->limit(self::STOPPAGE_PAGE)
            ->get(['s.stoppage_id', 's.stoppage_name', 'a.academy'])
            ->map(fn ($s) => ['id' => (int) $s->stoppage_id, 'name' => trim((string) $s->stoppage_name), 'academy' => trim((string) $s->academy)])->all();
    }

    /** Is this one of the stoppages the form offers (stoppageChoices), without loading them all? @param list<int>|null $allowed */
    public function stoppageAllowed(int $stoppageId, ?array $allowed): bool
    {
        return $allowed !== [] && DB::table('stoppage')->where('stoppage_id', $stoppageId)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))->exists();
    }

    /**
     * The rows for CI3's CSV (and, its first columns, the printable report), in the listing's order.
     *
     * @return list<list<string>> one row per entry, CSV_HEADERS' columns; "NA" where CI3 prints it
     */
    public function exportRows(?array $allowed, ?int $academy = null, ?int $vehicle = null): array
    {
        return $this->listing($allowed, $academy, $vehicle)
            ->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')
            ->leftJoin('state as st', 'st.state_id', '=', 's.state_id')
            ->leftJoin('district as di', 'di.district_id', '=', 's.district_id')
            ->leftJoin('block as bl', 'bl.block_id', '=', 's.block_id')
            ->leftJoin('village as vi', 'vi.village_id', '=', 's.village_id')
            ->addSelect(['c.category_name', 'st.state_name', 'di.district_name', 'bl.block_name', 'vi.village_name', 's.distance_from_academy', DB::raw('s.stoppage_id as stoppage_found'), DB::raw('v.vehicle_id as vehicle_found')])
            ->get()
            ->map(function ($r) {
                // CI3 prints "NA" when the stoppage (or vehicle) is not found, the name (or nothing) when it is
                $place = fn (?string $name) => $r->stoppage_found === null ? 'NA' : (string) $name;

                return [
                    (string) $r->academy, (string) $r->staff_type, (string) $r->emp_name,
                    $r->vehicle_found === null ? 'NA' : (string) $r->category_name, (string) $r->rc_number,
                    $place($r->state_name), $place($r->district_name), $place($r->block_name), $place($r->village_name),
                    (string) $r->stoppage_name, (string) $r->distance_from_academy, (string) $r->added_date,
                ];
            })->all();
    }

    private function base(?array $allowed): Builder
    {
        return DB::table('staffvan as sv')
            ->leftJoin('academy as a', 'a.academy_id', '=', 'sv.academy_id')
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'sv.vehicle_id') // text = number, as CI3's join (MySQL converts)
            ->leftJoin('stoppage as s', 's.stoppage_id', '=', 'sv.stoppage_id')
            ->where('sv.status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('sv.academy_id', $allowed))
            ->select(['sv.staffvan_id', 'sv.academy_id', 'sv.staff_type', 'sv.employee_id', 'sv.emp_name', 'sv.vehicle_id', 'sv.stoppage_id',
                'sv.added_date', 'sv.staff_approval_status', 'a.academy', 'v.rc_number', 's.stoppage_name']);
    }
}
