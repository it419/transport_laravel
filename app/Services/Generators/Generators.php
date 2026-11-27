<?php

namespace App\Services\Generators;

use App\Support\LegacyIds;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Generators (CI3 save_generator, update_generator, delete_row) in CI3's row shape, with CI3's generator_log rows: on
 * add one for the zone (log_type 1) and one for the academy (2); on edit one for each that changed. Documents are
 * kept unless a new one is given (the replaced names are returned for the caller to remove after saving). Delete is
 * CI3's status 0. Both tables have no AUTO_INCREMENT locally: ids come from LegacyIds.
 */
class Generators
{
    public const FILES = ['attachment', 'another_attachment', 'picture'];

    private const FIELDS = ['zone_id', 'academy_id', 'engine_no', 'generator_type', 'manufacturing_date', 'purchase_date', 'cooling_type', 'no_of_cylinders',
        'fuel_type', 'manufacturer_id', 'kva_id', 'average', 'base_type'];

    /** @var list<array{0: string, 1: string}> [folder, name] of documents replaced by the last save */
    private array $replaced = [];

    /**
     * @param  array<string, mixed>  $f
     * @param  array<string, string>  $files  kind => stored name (a new document)
     */
    public function save(?int $id, array $f, array $files, int $by): int
    {
        $this->replaced = [];
        $row = [];
        foreach (self::FIELDS as $field) {
            $row[$field] = is_string($f[$field] ?? null) ? trim($f[$field]) : $f[$field] ?? null;
        }
        $row['zone_id'] = (int) $row['zone_id'];
        $row['academy_id'] = (int) $row['academy_id'];
        $row['no_of_cylinders'] = (int) $row['no_of_cylinders'];
        $row['manufacturer_id'] = (int) $row['manufacturer_id'];
        $row['kva_id'] = (int) $row['kva_id'];
        $files = array_intersect_key($files, array_flip(self::FILES));

        return LegacyIds::transaction(['generators', 'generator_log'], function () use ($id, $row, $files, $by) {
            $this->replaced = []; // the work may run twice (LegacyIds retries)
            $now = now()->format('Y-m-d H:i:s');
            $log = fn (int $gen, int $type, array $where) => DB::table('generator_log')->insert(['id' => LegacyIds::next('generator_log', 'id'),
                'generator_id' => $gen, 'log_type' => $type, 'created_by' => $by, 'created_at' => $now, 'updated_at' => $now] + $where);
            if ($id === null) {
                $id = LegacyIds::next('generators', 'id');
                DB::table('generators')->insert(['id' => $id] + $row + array_fill_keys(self::FILES, '') + $files
                    + ['status' => 1, 'created_by' => $by, 'created_at' => $now, 'updated_at' => $now]);
                $log($id, 1, ['zone_id' => $row['zone_id']]);
                $log($id, 2, ['academy_id' => $row['academy_id']]);

                return $id;
            }
            $old = DB::table('generators')->where('id', $id)->where('status', 1)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            foreach ($files as $kind => $name) {
                if (trim((string) $old->{$kind}) !== '') {
                    $this->replaced[] = ['generator/'.$kind, (string) $old->{$kind}];
                }
            }
            DB::table('generators')->where('id', $id)->update($row + $files + ['updated_at' => $now]);
            if ((int) $old->zone_id !== $row['zone_id']) {
                $log($id, 1, ['zone_id' => $row['zone_id']]);
            }
            if ((int) $old->academy_id !== $row['academy_id']) {
                $log($id, 2, ['academy_id' => $row['academy_id']]);
            }

            return $id;
        });
    }

    /** @return list<array{0: string, 1: string}> [folder, name] of the documents the last save replaced */
    public function replaced(): array
    {
        return $this->replaced;
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            DB::table('generators')->where('id', $id)->where('status', 1)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            DB::table('generators')->where('id', $id)->update(['status' => 0, 'updated_at' => now()->format('Y-m-d H:i:s')]);
        });
    }
}
