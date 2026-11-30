<?php

namespace App\Queries\Stoppages;

use App\Queries\AcademyRows;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Route Management's stoppages (CI3 Route::stoppage_listing, csv_download, assign_stoppage's list), each read in one
 * query with the academy and place names (CI3 ran five queries a row), limited to the given academies (null = all).
 */
class StoppageQuery
{
    public const PER_PAGE = 25;

    public const SEARCH_LIMIT = 30;

    /** @param array{state?: ?int, district?: ?int, block?: ?int, village?: ?int, academy?: ?int, search?: ?string} $f */
    public function list(?array $academies, array $f = []): Builder
    {
        return $this->stoppages($academies)
            ->when($f['state'] ?? null, fn ($q, $v) => $q->where('s.state_id', $v))
            ->when($f['district'] ?? null, fn ($q, $v) => $q->where('s.district_id', $v))
            ->when($f['block'] ?? null, fn ($q, $v) => $q->where('s.block_id', $v))
            ->when($f['village'] ?? null, fn ($q, $v) => $q->where('s.village_id', $v))
            ->when($f['academy'] ?? null, fn ($q, $v) => $q->where('s.academy_id', $v))
            ->when(trim((string) ($f['search'] ?? '')) !== '', fn ($q) => $q->where('s.stoppage_name', 'like', '%'.addcslashes(trim((string) $f['search']), '%_\\').'%'))
            ->orderByDesc('s.added_date')->orderByDesc('s.stoppage_id');
    }

    public function find(int $id, ?array $academies): ?object
    {
        return $this->stoppages($academies)->where('s.stoppage_id', $id)->first();
    }

    /**
     * CI3 csv_download's rows and columns (SRNO added by the caller).
     *
     * @return list<array<string, string>>
     */
    public function csvRows(?array $academies, array $f): array
    {
        return $this->list($academies, $f)->get()->map(fn ($r) => [
            'Academy' => $r->academy ?? 'NA', 'State' => $r->state_name ?? 'NA', 'District' => $r->district_name ?? 'NA', 'Block' => $r->block_name ?? 'NA',
            'Village' => $r->village_name ?? 'NA', 'Stoppage' => (string) $r->stoppage_name, 'Lat/Lang' => $r->latitude.'/'.$r->longitude,
            'Distance from Academy' => (string) $r->distance_from_academy, 'Added Date' => (string) $r->added_date,
        ])->all();
    }

    /**
     * Stoppages to assign (CI3's list of every stop of the user's academies, too long to send whole): matching a name,
     * with the district, at most SEARCH_LIMIT.
     *
     * @return array<int, string>
     */
    public function search(?array $academies, string $term): array
    {
        if (trim($term) === '') {
            return [];
        }

        return $this->stoppages($academies)->where('s.status', 1)
            ->where('s.stoppage_name', 'like', '%'.addcslashes(trim($term), '%_\\').'%')->orderBy('s.stoppage_name')->orderBy('s.stoppage_id')->limit(self::SEARCH_LIMIT)
            ->get()->mapWithKeys(fn ($r) => [(int) $r->stoppage_id => trim((string) $r->stoppage_name).' · '.($r->district_name ?? 'NA').' · '.($r->academy ?? 'NA')])->all();
    }

    /** @return array<int, string> active academies of the user's, by name */
    public function academyChoices(?array $academies): array
    {
        return DB::table('academy')->where('status', 1)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->orderBy('academy')->orderBy('id')->get(['academy_id', 'academy'])->unique('academy_id')
            ->mapWithKeys(fn ($a) => [(int) $a->academy_id => trim((string) $a->academy)])->all();
    }

    /** @return array{0: float, 1: float}|null the academy's location when it is two numbers */
    public function academyPoint(int $academyId): ?array
    {
        $a = DB::table('academy')->where('academy_id', $academyId)->orderByRaw('status = 1 DESC')->orderBy('id')->first(['latitude', 'longitude']);

        return $a !== null && is_numeric(trim((string) $a->latitude)) && is_numeric(trim((string) $a->longitude))
            ? [(float) $a->latitude, (float) $a->longitude] : null;
    }

    private function stoppages(?array $academies): Builder
    {
        return DB::table('stoppage as s')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 's.academy_id')
            ->leftJoin('state as st', 'st.state_id', '=', 's.state_id')
            ->leftJoin('district as d', 'd.district_id', '=', 's.district_id')
            ->leftJoin('block as b', 'b.block_id', '=', 's.block_id')
            ->leftJoin('village as v', 'v.village_id', '=', 's.village_id')
            ->select(['s.*', 'a.academy', 'st.state_name', 'd.district_name', 'b.block_name', 'v.village_name'])
            ->when($academies !== null, fn ($q) => $q->whereIn('s.academy_id', $academies));
    }
}
