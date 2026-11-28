<?php

namespace App\Services\Battery;

use Illuminate\Support\Facades\DB;

/**
 * Battery makes and models (CI3 Battery: savebatterymake / updatebatterymake / savebatterymodel / updatebatterymodel,
 * change_status): one name once (the tables' collation ignores case), the creator kept on rename (CI3's make rename
 * overwrote it with the editor).
 */
class BatteryCatalog
{
    public const KINDS = [
        'make' => ['table' => 'battery_make', 'key' => 'battery_make_id', 'name' => 'battery_make', 'label' => 'battery make'],
        'model' => ['table' => 'battery_model', 'key' => 'battery_model_id', 'name' => 'battery_model', 'label' => 'battery model'],
    ];

    public function create(string $kind, string $name, int $staffId): int
    {
        $k = self::kind($kind);

        return $this->locked($kind, fn () => DB::transaction(function () use ($k, $kind, $name, $staffId) {
            $this->refuseTaken($kind, $name, null);
            $row = [$k['name'] => trim($name), 'created_by' => $staffId, 'status' => 1, 'added_date' => now()->format('Y-m-d H:i:s')];

            return (int) DB::table($k['table'])->insertGetId($row + ($kind === 'make' ? ['is_delete' => 0] : []), $k['key']);
        }));
    }

    /**
     * M12: saves of one kind take turns (a named lock held until the transaction inside has committed), so two people
     * adding the same name at once cannot both find it free (the tables have no unique index).
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function locked(string $kind, callable $work): mixed
    {
        $name = 'battery-catalog:'.$kind;
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 5) AS got', [$name])->got !== 1) {
            throw new BatteryRefused('Another save is in progress; try again in a moment.');
        }
        try {
            return $work();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }

    public function update(string $kind, int $id, string $name): void
    {
        $k = self::kind($kind);
        $this->locked($kind, fn () => DB::transaction(function () use ($k, $kind, $id, $name) {
            DB::table($k['table'])->where($k['key'], $id)->lockForUpdate()->first() ?? abort(404);
            $this->refuseTaken($kind, $name, $id);
            DB::table($k['table'])->where($k['key'], $id)->update([$k['name'] => trim($name)]);
        }));
    }

    public function setActive(string $kind, int $id, bool $active): void
    {
        $k = self::kind($kind);
        DB::table($k['table'])->where($k['key'], $id)->update(['status' => $active ? 1 : 0]);
    }

    public function taken(string $kind, string $name, ?int $except = null): bool
    {
        $k = self::kind($kind);

        return DB::table($k['table'])->where($k['name'], trim($name))->when($except !== null, fn ($q) => $q->where($k['key'], '!=', $except))->exists();
    }

    /** @return array{table: string, key: string, name: string, label: string} */
    public static function kind(string $kind): array
    {
        return self::KINDS[$kind] ?? abort(404);
    }

    private function refuseTaken(string $kind, string $name, ?int $except): void
    {
        if ($this->taken($kind, $name, $except)) {
            throw new BatteryRefused('This '.self::kind($kind)['label'].' already exists.');
        }
    }
}
