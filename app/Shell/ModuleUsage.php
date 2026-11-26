<?php

namespace App\Shell;

use App\Models\Staff;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Home's "Favourites" (the managements a person starred, lv_module_pins) and "Most visited" (the ones they open most,
 * lv_module_visits, last DAYS days, at least MIN_VISITS, favourites left out). Only managements still in the person's
 * menu are shown.
 */
final class ModuleUsage
{
    public const MAX_PINS = 8;

    public const MOST_VISITED = 6;

    public const DAYS = 30;

    public const MIN_VISITS = 2;

    public function recordVisit(int $staffId, string $key): void
    {
        $this->db()->table('module_visits')->upsert(
            [['staff_id' => $staffId, 'management_key' => $key, 'visited_on' => now()->toDateString(), 'visits' => 1]],
            ['staff_id', 'management_key', 'visited_on'],
            ['visits' => DB::raw('visits + 1')],
        );
    }

    /** @return list<string> management keys, oldest pin first */
    public function pins(int $staffId): array
    {
        return $this->db()->table('module_pins')->where('staff_id', $staffId)->orderBy('id')
            ->pluck('management_key')->map(fn ($k) => (string) $k)->all();
    }

    /** False when the person already has MAX_PINS pins. */
    public function pin(int $staffId, string $key): bool
    {
        $pins = $this->pins($staffId);
        if (in_array($key, $pins, true)) {
            return true;
        }
        if (count($pins) >= self::MAX_PINS) {
            return false;
        }
        $this->db()->table('module_pins')->insertOrIgnore(['staff_id' => $staffId, 'management_key' => $key, 'created_at' => now()]);

        return true;
    }

    public function unpin(int $staffId, string $key): void
    {
        $this->db()->table('module_pins')->where('staff_id', $staffId)->where('management_key', $key)->delete();
    }

    /** @return array<string, int> management key => visits in the last DAYS days (at least MIN_VISITS), most first */
    public function frequent(int $staffId): array
    {
        return $this->db()->table('module_visits')
            ->where('staff_id', $staffId)
            ->where('visited_on', '>', now()->subDays(self::DAYS)->toDateString())
            ->groupBy('management_key')
            ->havingRaw('SUM(visits) >= ?', [self::MIN_VISITS])
            ->orderByRaw('SUM(visits) DESC')->orderBy('management_key')
            ->selectRaw('management_key, SUM(visits) AS total')
            ->pluck('total', 'management_key')->map(fn ($v) => (int) $v)->mapWithKeys(fn ($v, $k) => [(string) $k => $v])->all();
    }

    /**
     * The person's favourites, in the order they were starred, from their own areas (Launcher::areas).
     *
     * @return list<array<string, mixed>> managements (as Launcher builds them) + 'area_key'
     */
    public function favourites(Staff $user, array $areas): array
    {
        $byKey = self::byKey($areas);

        return array_values(array_filter(array_map(fn (string $key) => $byKey[$key] ?? null, $this->pins((int) $user->getAuthIdentifier()))));
    }

    /**
     * The managements the person opened most in the last DAYS days (at least MIN_VISITS), favourites left out, up to
     * MOST_VISITED, from their own areas (Launcher::areas).
     *
     * @return list<array<string, mixed>> managements (as Launcher builds them) + 'area_key', 'visits'
     */
    public function mostVisited(Staff $user, array $areas): array
    {
        $staffId = (int) $user->getAuthIdentifier();
        $byKey = self::byKey($areas);
        $pins = $this->pins($staffId);
        $list = [];
        foreach ($this->frequent($staffId) as $key => $visits) {
            if (count($list) >= self::MOST_VISITED) {
                break;
            }
            $key = (string) $key; // PHP turns numeric array keys back into integers
            if (isset($byKey[$key]) && ! in_array($key, $pins, true)) {
                $list[] = $byKey[$key] + ['visits' => $visits];
            }
        }

        return $list;
    }

    /** @return array<string, array<string, mixed>> management key => management + 'area_key' */
    private static function byKey(array $areas): array
    {
        $byKey = [];
        foreach ($areas as $area) {
            foreach ($area['managements'] as $management) {
                $byKey[(string) $management['key']] = $management + ['area_key' => $area['key']];
            }
        }

        return $byKey;
    }

    private function db(): Connection
    {
        return DB::connection('laravel');
    }
}
