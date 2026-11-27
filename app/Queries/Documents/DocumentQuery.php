<?php

namespace App\Queries\Documents;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Document Management (CI3 Document): where each vehicle's RC, permit and fitness papers are
 * (document_type), and the issue history (lv_document_issues, decision DM4).
 *
 * Every read the pages make takes `$academies` (App\Auth\StaffAcademies::of): null for admins (every academy), else
 * only vehicles whose vehicle.academy_id is one of them; an empty list means none (H7).
 */
final class DocumentQuery
{
    /** Paper => document_type column and label. */
    public const PAPERS = [
        'rc' => ['column' => 'rc_document', 'label' => 'RC'],
        'permit' => ['column' => 'permit_document', 'label' => 'Permit'],
        'fitness' => ['column' => 'fitness_document', 'label' => 'Fitness'],
    ];

    /** Stored value => label, as CI3's select shows them (decision DM2). */
    public const STATUSES = [
        'At Office' => 'At office',
        'Issued' => 'Issued',
        'Photocopy' => 'Lost, photocopy available',
        'Lost' => 'Lost, no record',
        'Expired' => 'Photocopy, expired',
        'ExpiredOG' => 'Original, expired',
        'Not Applicable' => 'Not applicable',
    ];

    /** Statuses that mean the paper is in the office (original or copy), so its expiry matters (DM6). */
    public const HELD = ['At Office', 'Photocopy'];

    /** The permit and fitness valid-up-to dates on the vehicle (vehicle.permit_valid_upto / fit_up_to). */
    public const EXPIRY = ['permit' => 'permit_valid_upto', 'fitness' => 'fit_up_to'];

    public static function statusLabel(?string $status): string
    {
        $status = trim((string) $status);

        if ($status === 'Not Applicable1') {
            return self::STATUSES['Not Applicable']; // what CI3's fitness select posts for "Not Applicable"
        }

        return $status === '' ? 'Not set' : (self::STATUSES[$status] ?? $status);
    }

    /**
     * The document_type row that is the vehicle's: the newest row of its current category, else its newest row (DM3).
     * Every read and write uses this one rule.
     */
    public function currentRow(int $vehicleId): ?object
    {
        return $this->currentRows([$vehicleId])[$vehicleId] ?? null;
    }

    /**
     * currentRow() for many vehicles in two queries, whatever their number (performance P10: lists called it per vehicle).
     *
     * @param  list<int>  $vehicleIds
     * @return array<int, object> vehicle id => its row; vehicles without a row are left out
     */
    public function currentRows(array $vehicleIds): array
    {
        if ($vehicleIds === []) {
            return [];
        }
        $categories = DB::table('vehicle')->whereIn('vehicle_id', $vehicleIds)->pluck('vehicle_sub_type', 'vehicle_id')->map(fn ($c) => (int) $c);
        $current = [];
        foreach (DB::table('document_type')->whereIn('vehicle_id', $vehicleIds)->orderByDesc('id')->get() as $row) {
            $id = (int) $row->vehicle_id;
            $own = (int) $row->vehicle_sub_type === ($categories[$id] ?? 0);
            // Rows come newest first: the first of the vehicle's category wins; until one turns up, the newest of any.
            if (! isset($current[$id]) || ($own && ! $current[$id][1])) {
                $current[$id] = [$row, $own];
            }
        }

        return array_map(fn (array $pick) => $pick[0], $current);
    }

    /**
     * Papers out per vehicle: a paper is out exactly while its status is "Issued" on any of the vehicle's rows.
     *
     * @param  list<int>  $vehicleIds
     * @return array<int, list<string>> vehicle id => papers out
     */
    public function papersOut(array $vehicleIds): array
    {
        if ($vehicleIds === []) {
            return [];
        }
        $out = [];
        foreach (DB::table('document_type')->whereIn('vehicle_id', $vehicleIds)->get(['vehicle_id', 'rc_document', 'permit_document', 'fitness_document']) as $row) {
            foreach (self::PAPERS as $paper => $meta) {
                if (trim((string) $row->{$meta['column']}) === 'Issued') {
                    $out[(int) $row->vehicle_id][$paper] = true;
                }
            }
        }

        return array_map(fn ($papers) => array_values(array_intersect(array_keys(self::PAPERS), array_keys($papers))), $out);
    }

    /** @return array<int, string> vehicle categories the document page offers (CI3: active, ids 1–10) */
    public function categories(): array
    {
        return DB::table('category')->where('status', '1')->whereBetween('id', [1, 10])->orderBy('id')->pluck('category_name', 'id')->all();
    }

    /**
     * Active vehicles of a category with their papers' status (CI3 get_vehicles), the permit and fitness dates, and
     * which document_type row is theirs: the newest row of the same category, else the newest row of the vehicle
     * (DM3; 13 vehicles have two rows, `rows` counts them).
     *
     * @param  list<int>|null  $academies  null = every academy
     * @return list<object>
     */
    public function vehiclesForCategory(int $category, ?array $academies = null): array
    {
        $vehicles = DB::table('vehicle as v')->leftJoin('academy as a', 'a.academy_id', '=', 'v.academy_id')
            ->where('v.status', 1)->where('v.vehicle_sub_type', $category)
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->orderBy('v.rc_number')
            ->get(['v.vehicle_id', 'v.rc_number', 'v.academy_id', 'a.academy', 'v.permit_valid_upto', 'v.fit_up_to']);

        $rows = $this->rowsOf($vehicles->pluck('vehicle_id')->map(fn ($id) => (int) $id)->all());
        $today = Carbon::today();

        return $vehicles->map(function ($v) use ($rows, $category, $today) {
            $mine = $rows[(int) $v->vehicle_id] ?? [];
            $row = collect($mine)->where('vehicle_sub_type', $category)->sortByDesc('id')->first() ?? collect($mine)->sortByDesc('id')->first();
            $v->vehicle_id = (int) $v->vehicle_id;
            $v->row_id = $row ? (int) $row->id : null;
            $v->rows = count($mine);
            foreach (self::PAPERS as $paper => $meta) {
                $v->{$paper} = $row ? trim((string) $row->{$meta['column']}) : '';
            }
            $v->expiry = self::expiry($v, $today);

            return $v;
        })->all();
    }

    /**
     * Papers out now, as entries: one per open issue (its papers that are still out), and one per vehicle for papers out
     * with no open issue (issued in the old system, or set to "Issued" on the documents page). Filtered on the whole
     * list (DM8). Each entry has `key` ("i<id>" or "v<vehicle>"), `papers`, `issue` (or null) and the vehicle's row.
     *
     * @param  list<int>|null  $academies  null = every academy
     * @return list<object>
     */
    public function issuedOut(?int $category = null, string $search = '', ?array $academies = null): array
    {
        $search = trim($search);
        $vehicles = DB::table('document_type as d')->join('vehicle as v', 'v.vehicle_id', '=', 'd.vehicle_id')
            ->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')
            ->where(fn ($q) => $q->where('d.rc_document', 'Issued')->orWhere('d.permit_document', 'Issued')->orWhere('d.fitness_document', 'Issued'))
            ->when($category !== null, fn ($q) => $q->where('v.vehicle_sub_type', $category))
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->when($search !== '', fn ($q) => $q->where('v.rc_number', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('v.rc_number')
            ->get(['v.vehicle_id', 'v.rc_number', 'c.category_name'])->unique('vehicle_id');

        $ids = $vehicles->pluck('vehicle_id')->map(fn ($id) => (int) $id)->all();
        $out = $this->papersOut($ids);
        $open = $this->openIssues($ids);
        $rows = $this->currentRows($ids);
        $entries = [];
        foreach ($vehicles as $v) {
            $id = (int) $v->vehicle_id;
            $left = $out[$id] ?? [];
            foreach ($open[$id] ?? [] as $issue) {
                $papers = array_values(array_intersect($issue->papers, $left));
                if ($papers === []) {
                    continue; // its papers came back by another way; IssuedPage closes it (DocumentRegister::reconcile)
                }
                $left = array_values(array_diff($left, $papers));
                $entries[] = (object) ['key' => 'i'.$issue->id, 'vehicle_id' => $id, 'rc_number' => $v->rc_number, 'category_name' => $v->category_name,
                    'papers' => $papers, 'issue' => $issue, 'row' => null];
            }
            if ($left !== []) {
                $entries[] = (object) ['key' => 'v'.$id, 'vehicle_id' => $id, 'rc_number' => $v->rc_number, 'category_name' => $v->category_name,
                    'papers' => $left, 'issue' => null, 'row' => $rows[$id] ?? null];
            }
        }

        return $entries;
    }

    /**
     * @param  list<int>|null  $academies  null = every academy
     * @return list<object> the issue history, newest first (one vehicle, or all)
     */
    public function history(?int $vehicleId = null, int $limit = 50, ?array $academies = null): array
    {
        return DB::table('lv_document_issues')
            ->when($vehicleId !== null, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($academies !== null, fn ($q) => $q->whereIn('vehicle_id', $this->vehiclesOf($academies)))
            ->orderByDesc('id')->limit($limit)->get()
            ->map(fn ($row) => self::shapeIssue($row))->all();
    }

    /** @param  list<int>|null  $academies  null = every academy */
    public function issue(int $id, ?array $academies = null): ?object
    {
        $row = DB::table('lv_document_issues')->where('id', $id)
            ->when($academies !== null, fn ($q) => $q->whereIn('vehicle_id', $this->vehiclesOf($academies)))
            ->first();

        return $row ? self::shapeIssue($row) : null;
    }

    /**
     * The receiving document (issued_file) of a document_type row, when its vehicle is in the academies.
     *
     * @param  list<int>|null  $academies  null = every academy
     */
    public function rowFile(int $rowId, ?array $academies = null): ?string
    {
        return DB::table('document_type as d')->join('vehicle as v', 'v.vehicle_id', '=', 'd.vehicle_id')
            ->where('d.id', $rowId)
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->value('d.issued_file');
    }

    /**
     * Whether a vehicle exists and belongs to one of the academies (always, for null).
     *
     * @param  list<int>|null  $academies
     */
    public function vehicleIn(int $vehicleId, ?array $academies): bool
    {
        return DB::table('vehicle')->where('vehicle_id', $vehicleId)
            ->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->exists();
    }

    /**
     * Active vehicles with an RC number, for the issue form (RC by vehicle id).
     *
     * @param  list<int>|null  $academies  null = every academy
     * @return array<int, string>
     */
    public function vehicleChoices(?array $academies = null): array
    {
        return DB::table('vehicle')->where('status', 1)->whereNotNull('rc_number')->where('rc_number', '!=', '')
            ->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->orderBy('rc_number')->pluck('rc_number', 'vehicle_id')->all();
    }

    /**
     * Rows for the CSV (CI3 csv_download: every document_type row with its vehicle's zone, academy, category and
     * dates), with the category on screen; one query instead of one per row (DM9).
     *
     * @param  list<int>|null  $academies  null = every academy (rows of no vehicle included)
     * @return list<object>
     */
    public function exportRows(?int $category = null, ?array $academies = null): array
    {
        return DB::table('document_type as d')
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'd.vehicle_id')
            ->leftJoin('zone as z', 'z.zone_id', '=', 'v.zone_id')
            ->leftJoin('academy as a', 'a.academy_id', '=', 'v.academy_id')
            ->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')
            ->when($category !== null, fn ($q) => $q->where('v.vehicle_sub_type', $category))
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->orderBy('d.id')
            ->get(['d.id', 'v.rc_number', 'z.zone as zone_name', 'a.academy', 'c.category_name', 'd.rc_document', 'v.permit_valid_upto', 'd.permit_document', 'v.fit_up_to', 'd.fitness_document', 'd.added_date'])
            ->all();
    }

    /**
     * Expired papers still counted as held (DM6): paper => the date it expired, for permit and fitness when the paper
     * is at the office (original or photocopy) and its valid-up-to date has passed.
     *
     * @return array<string, string>
     */
    public static function expiry(object $vehicle, Carbon $today): array
    {
        $expired = [];
        foreach (self::EXPIRY as $paper => $column) {
            $date = self::date($vehicle->{$column} ?? null);
            if ($date !== null && $date->lt($today) && in_array($vehicle->{$paper} ?? '', self::HELD, true)) {
                $expired[$paper] = $date->toDateString();
            }
        }

        return $expired;
    }

    /** A real date from the vehicle's varchar date columns, or null. */
    public static function date(?string $value): ?Carbon
    {
        $value = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1 || $value === '0000-00-00') {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Vehicles of the academies, as a subquery for tables that hold only a vehicle id (lv_document_issues).
     *
     * @param  list<int>  $academies
     */
    private function vehiclesOf(array $academies): Builder
    {
        return DB::table('vehicle')->select('vehicle_id')->whereIn('academy_id', $academies);
    }

    /** @return array<int, list<object>> vehicle id => its document_type rows */
    private function rowsOf(array $vehicleIds): array
    {
        if ($vehicleIds === []) {
            return [];
        }

        return DB::table('document_type')->whereIn('vehicle_id', $vehicleIds)
            ->get(['id', 'vehicle_id', 'vehicle_sub_type', 'rc_document', 'permit_document', 'fitness_document'])
            ->map(function ($row) {
                $row->id = (int) $row->id;
                $row->vehicle_sub_type = (int) $row->vehicle_sub_type;

                return $row;
            })->groupBy('vehicle_id')->map->all()->all();
    }

    /** @return array<int, list<object>> vehicle id => its open issues, oldest first */
    public function openIssues(array $vehicleIds): array
    {
        if ($vehicleIds === []) {
            return [];
        }

        return DB::table('lv_document_issues')->whereIn('vehicle_id', $vehicleIds)->whereNull('returned_on')
            ->orderBy('id')->get()
            ->map(fn ($row) => self::shapeIssue($row))->groupBy('vehicle_id')->map->values()->map->all()->all();
    }

    private static function shapeIssue(object $row): object
    {
        $row->id = (int) $row->id;
        $row->vehicle_id = (int) $row->vehicle_id;
        $row->papers = array_values(array_filter(explode(',', (string) $row->papers), fn ($p) => isset(self::PAPERS[$p])));

        return $row;
    }
}
