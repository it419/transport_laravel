<?php

namespace App\Services\Stoppages;

use App\Support\LegacyIds;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * States, districts, blocks and villages in CI3's row shapes (CI3 Route::save* / update*, change_status). Each kind is
 * data: its table, key, name and code columns, its parent kind and the parent columns it keeps (a village keeps its
 * block, district and state, all taken from the block chosen). One place once: a state by name, the others by name and
 * code within their parent (CI3's add and import rule; RM5). Ids: state, district and village have no AUTO_INCREMENT,
 * so they come from LegacyIds, whose lock also makes the uniqueness check safe; block keeps its AUTO_INCREMENT.
 */
class Places
{
    public const KINDS = [
        'state' => ['table' => 'state', 'pk' => 'state_id', 'name' => 'state_name', 'code' => 'state_code', 'parent' => null, 'chain' => [],
            'label' => 'State', 'plural' => 'States', 'list' => 'state', 'add' => 'add_state', 'edit' => 'updatestate', 'auto' => false],
        'district' => ['table' => 'district', 'pk' => 'district_id', 'name' => 'district_name', 'code' => 'district_code', 'parent' => 'state',
            'chain' => ['state_id'], 'label' => 'District', 'plural' => 'Districts', 'list' => 'district', 'add' => 'add_district', 'edit' => 'updatedistrict',
            'auto' => false],
        'block' => ['table' => 'block', 'pk' => 'block_id', 'name' => 'block_name', 'code' => 'block_code', 'parent' => 'district',
            'chain' => ['state_id', 'district_id'], 'label' => 'Block', 'plural' => 'Blocks', 'list' => 'block', 'add' => 'add_block', 'edit' => 'updateblock',
            'auto' => true],
        'village' => ['table' => 'village', 'pk' => 'village_id', 'name' => 'village_name', 'code' => 'village_code', 'parent' => 'block',
            'chain' => ['state_id', 'district_id', 'block_id'], 'label' => 'Village', 'plural' => 'Villages', 'list' => 'village', 'add' => 'add_village',
            'edit' => 'updatevillage', 'auto' => false],
    ];

    /** @return array<string, mixed> */
    public static function kind(string $kind): array
    {
        return self::KINDS[$kind] ?? abort(404);
    }

    /** @param array{name: string, code?: ?string, parent?: ?int} $f */
    public function add(string $kind, array $f, int $by): int
    {
        $k = self::kind($kind);

        return LegacyIds::transaction([$k['table']], function () use ($kind, $k, $f, $by) {
            $chain = $this->chain($kind, $f['parent'] ?? null);
            $this->refuseTaken($kind, $f, $chain, null);
            $row = [$k['name'] => self::text($f['name']), $k['code'] => self::text($f['code'] ?? ''), 'staff_id' => $by,
                'added_date' => now()->format('Y-m-d H:i:s'), 'status' => 1] + $chain;
            if ($k['auto']) {
                return (int) DB::table($k['table'])->insertGetId($row, $k['pk']);
            }
            $id = LegacyIds::next($k['table'], $k['pk']);
            DB::table($k['table'])->insert([$k['pk'] => $id] + $row);

            return $id;
        });
    }

    /** CI3 update*: name, code and parent (a village moved to another block takes its district and state); recorded. */
    public function update(string $kind, int $id, array $f, int $by): void
    {
        $k = self::kind($kind);
        LegacyIds::transaction([$k['table']], function () use ($kind, $k, $id, $f, $by) {
            $row = DB::table($k['table'])->where($k['pk'], $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            $chain = $this->chain($kind, $f['parent'] ?? null);
            $this->refuseTaken($kind, $f, $chain, $id);
            $values = [$k['name'] => self::text($f['name']), $k['code'] => self::text($f['code'] ?? '')] + $chain;
            if (RecordChanges::diff($k['table'], $id, (array) $row, $values, RecordChanges::EDIT, $by) !== []) {
                DB::table($k['table'])->where($k['pk'], $id)->update($values);
                $this->moveChildren($kind, $id, $chain, $row);
            }
        });
    }

    /** CI3 change_status: on (1) or off (0); an inactive place is no longer offered in the forms. */
    public function setActive(string $kind, int $id, bool $active, int $by = 0): void
    {
        $k = self::kind($kind);
        DB::transaction(function () use ($k, $id, $active, $by) {
            $row = DB::table($k['table'])->where($k['pk'], $id)->lockForUpdate()->first([$k['pk'], 'status']) ?? throw new RecordNotFoundException;
            if (((int) $row->status === 1) === $active) {
                throw new StoppageRefused('It is already '.($active ? 'on' : 'off').'.');
            }
            DB::table($k['table'])->where($k['pk'], $id)->update(['status' => $active ? 1 : 0]);
            if ($by > 0) {
                RecordChanges::record($k['table'], $id, 'status', (string) $row->status, $active ? '1' : '0', RecordChanges::EDIT, $by);
            }
        });
    }

    /**
     * Review 6: a district or block moved to another parent takes the places and stoppages under it along (their state,
     * and for a block's children the district, follow), so lists, filters and the stoppage chain stay right.
     */
    private function moveChildren(string $kind, int $id, array $chain, object $before): void
    {
        $moved = array_filter($chain, fn ($value, $column) => (int) ($before->{$column} ?? 0) !== $value, ARRAY_FILTER_USE_BOTH);
        if ($moved === [] || $kind === 'state') {
            return;
        }
        $key = self::kind($kind)['pk'];
        $children = match ($kind) {
            'district' => ['block', 'village', 'stoppage'],
            'block' => ['village', 'stoppage'],
            default => ['stoppage'], // R2: a village's stoppages
        };
        foreach ($children as $table) {
            DB::table($table)->where($key, $id)->update($moved);
        }
    }

    /**
     * The parent columns a place keeps, read from the parent chosen.
     *
     * @return array<string, int>
     */
    public function chain(string $kind, ?int $parentId): array
    {
        $k = self::kind($kind);
        if ($k['parent'] === null) {
            return [];
        }
        $p = self::kind($k['parent']);
        $parent = $parentId ? DB::table($p['table'])->where($p['pk'], $parentId)->first() : null;
        if ($parent === null) {
            throw new StoppageRefused('Choose a '.strtolower($p['label']).' that exists.');
        }
        $chain = [];
        foreach ($k['chain'] as $column) {
            $chain[$column] = (int) $parent->{$column};
        }

        return $chain;
    }

    /** Whether the place is already there: a state by name, the others by name and code within their parent. */
    public function taken(string $kind, string $name, string $code, array $chain, ?int $except): bool
    {
        $k = self::kind($kind);
        $parentColumn = $k['chain'] === [] ? null : end($k['chain']);

        return DB::table($k['table'])->where($k['name'], self::text($name))
            ->when($parentColumn !== null, fn ($q) => $q->where($k['code'], self::text($code))->where($parentColumn, $chain[$parentColumn]))
            ->when($except !== null, fn ($q) => $q->where($k['pk'], '!=', $except))->exists();
    }

    private function refuseTaken(string $kind, array $f, array $chain, ?int $except): void
    {
        $k = self::kind($kind);
        if (self::text($f['name']) === '') {
            throw new StoppageRefused('The name is required.');
        }
        if ($this->taken($kind, (string) $f['name'], (string) ($f['code'] ?? ''), $chain, $except)) {
            throw new StoppageRefused($k['parent'] === null ? 'This '.strtolower($k['label']).' is already there.'
                : 'This '.strtolower($k['label']).' (name and code) is already there in this '.strtolower(self::kind($k['parent'])['label']).'.');
        }
    }

    public static function text(?string $value): string
    {
        return mb_substr(trim((string) $value), 0, 255);
    }
}
