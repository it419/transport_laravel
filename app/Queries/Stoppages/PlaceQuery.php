<?php

namespace App\Queries\Stoppages;

use App\Services\Stoppages\Places;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Route Management's places (CI3 Route::state_listing … village_listing, getDistrict / getBlock / getVillage), each list
 * in one query with its parents' names (CI3 ran a query per row). The tables have no index besides their keys (legacy
 * tables are not altered), so the village list (68,000 rows) waits for a block or a keyword.
 */
class PlaceQuery
{
    public const PER_PAGE = 25;

    /** @param array{state?: ?int, district?: ?int, block?: ?int, search?: ?string, status?: ?int} $f */
    public function list(string $kind, array $f = []): Builder
    {
        $k = Places::kind($kind);
        $q = DB::table($k['table'].' as p')->select(['p.'.$k['pk'].' as id', 'p.'.$k['name'].' as name', 'p.'.$k['code'].' as code', 'p.status', 'p.added_date']);
        foreach (['state' => 'state_id', 'district' => 'district_id', 'block' => 'block_id'] as $parent => $column) {
            if (in_array($column, $k['chain'], true)) {
                $pk = Places::kind($parent);
                $q->leftJoin($pk['table'].' as '.$parent, $parent.'.'.$pk['pk'], '=', 'p.'.$column)->addSelect([$parent.'.'.$pk['name'].' as '.$parent.'_name', 'p.'.$column]);
                $q->when($f[$parent] ?? null, fn ($w, $v) => $w->where('p.'.$column, $v));
            }
        }

        return $q->when(isset($f['status']) && $f['status'] !== null, fn ($w) => $w->where('p.status', (int) $f['status']))
            ->when(trim((string) ($f['search'] ?? '')) !== '', function ($w) use ($f, $k) {
                $like = '%'.addcslashes(trim((string) $f['search']), '%_\\').'%';
                $w->where(fn ($x) => $x->where('p.'.$k['name'], 'like', $like)->orWhere('p.'.$k['code'], 'like', $like));
            })
            ->orderBy('p.'.$k['name'])->orderBy('p.'.$k['pk']);
    }

    public function find(string $kind, int $id): ?object
    {
        $k = Places::kind($kind);

        return DB::table($k['table'])->where($k['pk'], $id)->first();
    }

    /**
     * Active places of a kind (under a parent), by name; a name used twice there shows its code. $keep: a place already
     * chosen that is now off, still offered (marked).
     *
     * @return array<int, string>
     */
    public function choices(string $kind, ?int $parentId = null, ?int $keep = null): array
    {
        $k = Places::kind($kind);
        $parentColumn = $k['chain'] === [] ? null : end($k['chain']);
        if ($parentColumn !== null && ! $parentId) {
            return [];
        }
        $rows = DB::table($k['table'])->when($parentColumn !== null, fn ($q) => $q->where($parentColumn, $parentId))
            ->where(fn ($q) => $q->where('status', 1)->when($keep, fn ($w) => $w->orWhere($k['pk'], $keep)))
            ->orderBy($k['name'])->orderBy($k['pk'])->get([$k['pk'].' as id', $k['name'].' as name', $k['code'].' as code', 'status']);
        $twice = $rows->countBy(fn ($r) => mb_strtolower(trim((string) $r->name)))->filter(fn ($n) => $n > 1);

        return $rows->mapWithKeys(fn ($r) => [(int) $r->id => trim((string) $r->name)
            .(isset($twice[mb_strtolower(trim((string) $r->name))]) && trim((string) $r->code) !== '' ? ' ('.trim((string) $r->code).')' : '')
            .((int) $r->status === 1 ? '' : ' (off)')])->all();
    }

    /**
     * The chain of a place chosen lower down (for a form opened on an existing row).
     *
     * @return array{state: ?int, district: ?int, block: ?int}
     */
    public function chainOf(string $kind, int $id): array
    {
        $row = $this->find($kind, $id);

        return ['state' => $row && isset($row->state_id) ? (int) $row->state_id : null, 'district' => $row && isset($row->district_id) ? (int) $row->district_id : null,
            'block' => $row && isset($row->block_id) ? (int) $row->block_id : null];
    }
}
