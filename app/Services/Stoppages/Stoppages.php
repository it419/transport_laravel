<?php

namespace App\Services\Stoppages;

use App\Queries\Stoppages\StoppageQuery;
use App\Services\Maps\StopDistances;
use App\Support\LegacyIds;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Stoppage writes in CI3's row shape (CI3 Route::savestoppage, updatestoppage, change_status): the village chosen gives
 * the block, district and state; one name once in an academy's village (RM5); coordinates and the distance are numbers;
 * edits are recorded. `stoppage` has no AUTO_INCREMENT: ids from LegacyIds, whose lock also covers the name check. The
 * road distance from the academy is asked from the server (RM1).
 */
class Stoppages
{
    /** Road-distance lookups one person may make an hour (review 4: each is a Google call from the shared daily budget). */
    public const DISTANCE_LIMIT = 30;

    /** @param array{academy_id: int, village_id: int, stoppage_name: string, latitude: string, longitude: string, distance_from_academy: string} $f */
    public function add(array $f, int $by): int
    {
        return LegacyIds::transaction(['stoppage'], function () use ($f, $by) {
            $values = $this->values($f, null);
            $id = LegacyIds::next('stoppage', 'stoppage_id');
            $now = now()->format('Y-m-d H:i:s');
            DB::table('stoppage')->insert(['stoppage_id' => $id] + $values + ['staff_id' => $by, 'added_date' => $now, 'updated_date' => $now, 'status' => 1]);

            return $id;
        });
    }

    public function update(int $id, array $f, int $by): void
    {
        LegacyIds::transaction(['stoppage'], function () use ($id, $f, $by) {
            $row = DB::table('stoppage')->where('stoppage_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            $values = $this->values($f, $id);
            if (RecordChanges::diff('stoppage', $id, (array) $row, $values, RecordChanges::EDIT, $by) !== []) {
                DB::table('stoppage')->where('stoppage_id', $id)->update($values + ['updated_date' => now()->format('Y-m-d H:i:s')]);
            }
        });
    }

    /** CI3 change_status on a stoppage: on (1) or off (0). */
    public function setActive(int $id, bool $active, int $by): void
    {
        DB::transaction(function () use ($id, $active, $by) {
            $row = DB::table('stoppage')->where('stoppage_id', $id)->lockForUpdate()->first(['stoppage_id', 'status']) ?? throw new RecordNotFoundException;
            if (((int) $row->status === 1) === $active) {
                throw new StoppageRefused('This stoppage is already '.($active ? 'on' : 'off').'.');
            }
            DB::table('stoppage')->where('stoppage_id', $id)->update(['status' => $active ? 1 : 0, 'updated_date' => now()->format('Y-m-d H:i:s')]);
            RecordChanges::record('stoppage', $id, 'status', (string) $row->status, $active ? '1' : '0', RecordChanges::EDIT, $by);
        });
    }

    /** RM1: the road distance (km) from the academy to the point, from Google through Map Management's budget; null when unknown. */
    public function roadDistance(int $academyId, float $lat, float $lng, int $by): ?float
    {
        if (RateLimiter::hit('stoppage-distance:'.$by, 3600) > self::DISTANCE_LIMIT) {
            throw new StoppageRefused('Too many distance lookups in the last hour; type the distance or try again later.');
        }
        $from = app(StoppageQuery::class)->academyPoint($academyId) ?? throw new StoppageRefused('This academy has no location saved, so the distance cannot be worked out.');

        return app(StopDistances::class)->measure($from, [[$lat, $lng]], 1)[0];
    }

    public static function km(float $km): string
    {
        return rtrim(rtrim(number_format($km, 2, '.', ''), '0'), '.');
    }

    /** @return array<string, mixed> */
    private function values(array $f, ?int $except): array
    {
        $village = DB::table('village')->where('village_id', (int) $f['village_id'])->first(['village_id', 'block_id', 'district_id', 'state_id'])
            ?? throw new StoppageRefused('Choose a village that exists.');
        $name = Places::text($f['stoppage_name']);
        if ($name === '') {
            throw new StoppageRefused('The stoppage name is required.');
        }
        foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
            if (! is_numeric(trim((string) $f[$field])) || abs((float) $f[$field]) > $limit) {
                throw new StoppageRefused('The '.$field.' is not a valid number.');
            }
        }
        $distance = trim((string) ($f['distance_from_academy'] ?? ''));
        if ($distance !== '' && (! is_numeric($distance) || (float) $distance < 0)) {
            throw new StoppageRefused('The distance is a number of kilometres.');
        }
        $taken = DB::table('stoppage')->where('academy_id', (int) $f['academy_id'])->where('village_id', (int) $village->village_id)->where('stoppage_name', $name)
            ->when($except !== null, fn ($q) => $q->where('stoppage_id', '!=', $except))->exists();
        if ($taken) {
            throw new StoppageRefused('This academy already has a stoppage of this name in this village.');
        }

        return ['academy_id' => (int) $f['academy_id'], 'state_id' => (int) $village->state_id, 'district_id' => (int) $village->district_id, 'block_id' => (int) $village->block_id,
            'village_id' => (int) $village->village_id, 'stoppage_name' => $name, 'latitude' => trim((string) $f['latitude']), 'longitude' => trim((string) $f['longitude']),
            'distance_from_academy' => $distance];
    }
}
