<?php

namespace App\Services\Stoppages;

use App\Support\LegacyIds;
use Illuminate\Support\Facades\DB;

/**
 * The places CSV import (decision RM4; CI3 Route::import_local_government_body_csv, admins only here): CI3's eight
 * columns (state code and name, district code and name, block code and name, village code and name), the first line a
 * header. Each row's state, district, block and village is found or added: a state by name, the others by code and name
 * within their parent (Places' rule), district names upper-cased as CI3 did; a row without a block (or village) adds
 * none, as CI3. The same routine runs as a preview (nothing written) and for real, in one transaction.
 */
final class PlacesImport
{
    public const MAX_ROWS = 20000;

    public const PREVIEW_LINES = 100;

    public const ERRORS_KEPT = 20;

    /** @var array<int, array<int, array<string, int>>> district => block => (code|name => village id), read once per district */
    private array $villages = [];

    /** @var array<string, array<string, int>> parent key => (code|name => id), loaded once per parent */
    private array $known = [];

    private int $fakeId = 0;

    /**
     * @return array{error_count: int, rows: int, added: array<string, int>, existing: array<string, int>, errors: list<string>, lines: list<string>}
     */
    public function run(string $csv, int $by, bool $write): array
    {
        $rows = $this->rows($csv);
        $work = function () use ($rows, $by, $write) {
            [$this->known, $this->villages, $this->fakeId] = [[], [], 0];
            $out = ['error_count' => 0, 'rows' => 0, 'added' => array_fill_keys(array_keys(Places::KINDS), 0), 'existing' => array_fill_keys(array_keys(Places::KINDS), 0), 'errors' => [], 'lines' => []];
            foreach ($rows as $line => $c) {
                $out['rows']++;
                if (trim($c[1]) === '' || trim($c[3]) === '') {
                    $this->error($out, 'Line '.$line.': the state and district names are required.');

                    continue;
                }
                if (collect($c)->contains(fn ($v) => mb_strlen($v) > 255 || preg_match('/[\x{10000}-\x{10FFFF}]/u', $v) === 1)) {
                    $this->error($out, 'Line '.$line.': a value is too long or has characters that cannot be stored.');

                    continue;
                }
                $state = $this->place('state', null, $c[0], $c[1], $by, $write, $out);
                $district = $this->place('district', $state, $c[2], mb_strtoupper(trim($c[3])), $by, $write, $out);
                if (trim($c[4]) === '' || trim($c[5]) === '') {
                    continue;
                }
                $block = $this->place('block', $district, $c[4], $c[5], $by, $write, $out);
                if (trim($c[6]) !== '' && trim($c[7]) !== '') {
                    $this->place('village', $block, $c[6], $c[7], $by, $write, $out);
                }
            }

            return $out;
        };

        return $write ? LegacyIds::transaction(['block', 'district', 'state', 'village'], $work) : $work();
    }

    /** @param array<string, mixed> $out */
    private function place(string $kind, ?int $parentId, string $code, string $name, int $by, bool $write, array &$out): int
    {
        $k = Places::kind($kind);
        $code = Places::text($code);
        $name = Places::text($name);
        $known = $this->load($kind, $parentId);
        $match = $kind === 'state' ? mb_strtolower($name) : mb_strtolower($code.'|'.$name);
        if (isset($known[$match])) {
            $out['existing'][$kind]++;

            return $known[$match];
        }
        if ($write) {
            $chain = $parentId === null ? [] : ($parentId > 0 ? app(Places::class)->chain($kind, $parentId) : []);
            $row = [$k['name'] => $name, $k['code'] => $code, 'staff_id' => $by, 'added_date' => now()->format('Y-m-d H:i:s'), 'status' => 1] + $chain;
            if ($k['auto']) {
                $id = (int) DB::table($k['table'])->insertGetId($row, $k['pk']);
            } else {
                $id = LegacyIds::next($k['table'], $k['pk']);
                DB::table($k['table'])->insert([$k['pk'] => $id] + $row);
            }
        } else {
            $id = --$this->fakeId; // a place the preview would add: its children are new too
        }
        $this->known[$kind.':'.$parentId][$match] = $id;
        $out['added'][$kind]++;
        if (count($out['lines']) < self::PREVIEW_LINES) {
            $out['lines'][] = $k['label'].' '.$name.($code !== '' ? ' ('.$code.')' : '');
        }

        return $id;
    }

    /** @param array<string, mixed> $out */
    private function error(array &$out, string $message): void
    {
        $out['error_count']++;
        if (count($out['errors']) < self::ERRORS_KEPT) {
            $out['errors'][] = $message;
        }
    }

    /** @return array<string, int> */
    private function load(string $kind, ?int $parentId): array
    {
        $key = $kind.':'.$parentId;
        if (! isset($this->known[$key]) && $kind === 'village' && $parentId !== null && $parentId > 0) {
            // review 5: village has no index; one read per district instead of one per block
            $district = (int) DB::table('block')->where('block_id', $parentId)->value('district_id');
            if (! isset($this->villages[$district])) {
                $this->villages[$district] = [];
                foreach (DB::table('village')->where('district_id', $district)->orderByDesc('village_id')->get(['village_id', 'block_id', 'village_name', 'village_code']) as $r) {
                    $this->villages[$district][(int) $r->block_id][mb_strtolower(trim((string) $r->village_code).'|'.trim((string) $r->village_name))] = (int) $r->village_id;
                }
            }
            $this->known[$key] = $this->villages[$district][$parentId] ?? [];
        }
        if (! isset($this->known[$key])) {
            $k = Places::kind($kind);
            $parentColumn = $k['chain'] === [] ? null : end($k['chain']);
            $this->known[$key] = $parentId !== null && $parentId < 0 ? [] : DB::table($k['table'])
                ->when($parentColumn !== null, fn ($q) => $q->where($parentColumn, $parentId))->orderBy($k['pk'])
                ->get([$k['pk'].' as id', $k['name'].' as name', $k['code'].' as code'])
                ->reverse() // so the first row wins where the data already has a place twice
                ->mapWithKeys(fn ($r) => [mb_strtolower($kind === 'state' ? trim((string) $r->name) : trim((string) $r->code).'|'.trim((string) $r->name)) => (int) $r->id])
                ->all();
        }

        return $this->known[$key];
    }

    /** @return array<int, list<string>> line number => 8 values */
    private function rows(string $csv): array
    {
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, preg_replace('/^\xEF\xBB\xBF/', '', $csv));
        rewind($handle);
        $rows = [];
        $line = 0;
        while (($values = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $line++;
            if ($line === 1 || $values === [null]) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new StoppageRefused('The file has more than '.number_format(self::MAX_ROWS).' rows; split it.');
            }
            $rows[$line] = array_map(fn ($v) => trim((string) $v), array_pad(array_slice($values, 0, 8), 8, ''));
        }
        fclose($handle);

        return $rows;
    }
}
