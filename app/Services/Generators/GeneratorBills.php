<?php

namespace App\Services\Generators;

use App\Queries\Generators\GeneratorQuery;
use App\Support\LegacyIds;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Generator bills with their material lines (CI3 savegeneratorbill, updategeneratorbill, delete_row) in CI3's row
 * shapes:
 * - each line is a quantity and an amount from the paper bill; the rate is worked out (amount ÷ quantity), the bill's
 *   totals are summed here (CI3 took all three from the browser); quantities go into CI3's whole-number columns (GN2);
 * - the zone and academy come from the generator (CI3 took the names from the form);
 * - a bill changes or is deleted only until the inspector approves it (GN3); its documents stay unless replaced (CI3's
 *   edit emptied them); its lines are always rewritten (CI3 skipped them when nothing else changed);
 * - delete is CI3's status 0. Neither table has AUTO_INCREMENT locally: ids come from LegacyIds.
 */
class GeneratorBills
{
    public const FILES = ['bill_copy', 'log_book_copy', 'anyother_document'];

    /** decimal(10,2) */
    public const MAX_MONEY = 99999999.99;

    /** @var list<array{0: string, 1: string}> */
    private array $replaced = [];

    public function __construct(private readonly GeneratorQuery $query) {}

    /**
     * @param  array<string, mixed>  $f  generator_id, work_type_id, sub_work_type_id, agency_id, estimate_title, bill_number, bill_date, payment_mode,
     *                                   last_meter_reading, meter_reading, total_expense_in_this_work_type, total_expense_on_generator,
     *                                   lines: list<array{material_id, quantity, amount, remarks}>
     * @param  array<string, string>  $files  kind => stored name
     */
    public function save(?int $id, array $f, array $files, int $by): int
    {
        $this->replaced = [];
        $files = array_intersect_key($files, array_flip(self::FILES));
        $materials = DB::table('material')->whereIn('material_id', array_map(fn ($l) => (int) $l['material_id'], $f['lines']))
            ->get(['material_id', 'material_type_id', 'material_unit_id'])->keyBy('material_id');
        $lines = array_map(function (array $l) use ($materials) {
            $m = $materials[(int) $l['material_id']] ?? throw new GeneratorRefused('A material on the bill no longer exists.');
            $quantity = (float) $l['quantity'];
            $amount = round((float) $l['amount'], 2);
            if ($quantity <= 0 || $amount <= 0) {
                throw new GeneratorRefused('Each line needs a quantity and an amount above zero.');
            }
            if ($quantity < 0.5) {
                throw new GeneratorRefused('A quantity must be at least 0.5: the old system stores it as a whole number.');
            }
            // an unchanged line keeps its rate (worked out from the quantity typed then; only the rounded one is stored)
            $rate = isset($l['keep_rate']) && is_numeric($l['keep_rate']) ? round((float) $l['keep_rate'], 2) : round($amount / $quantity, 2);
            if ($rate > self::MAX_MONEY) {
                throw new GeneratorRefused('A line\'s rate (amount ÷ quantity) is too large; check its quantity and amount.');
            }

            return ['material_type_id' => (int) $m->material_type_id, 'material_unit_id' => (int) $m->material_unit_id, 'material_id' => (int) $m->material_id,
                'quantity' => $quantity, 'rate' => $rate, 'amount' => $amount, 'remarks' => trim((string) ($l['remarks'] ?? ''))];
        }, array_values($f['lines']));
        if ($lines === []) {
            throw new GeneratorRefused('Add at least one line.');
        }

        return LegacyIds::transaction(['generator_bill', 'generator_bill_material'], function () use ($id, $f, $files, $lines, $by) {
            $this->replaced = []; // the work may run twice (LegacyIds retries)
            $gen = DB::table('generators')->where('id', (int) $f['generator_id'])->where('status', 1)->first() ?? throw new GeneratorRefused('Choose an active generator.');
            $date = (string) $f['bill_date'];
            $now = now()->format('Y-m-d H:i:s');
            $row = [
                'generator_id' => (int) $gen->id, 'work_type_id' => (int) $f['work_type_id'], 'sub_work_type_id' => (int) ($f['sub_work_type_id'] ?? 0),
                'zone' => $this->query->zoneNames([(int) $gen->zone_id])[(int) $gen->zone_id] ?? '', 'zone_id' => (int) $gen->zone_id, // CI3 getZoneById
                'academy' => $this->query->academyNames([(int) $gen->academy_id])[(int) $gen->academy_id] ?? '', 'academy_id' => (int) $gen->academy_id,
                'estimate_title' => trim((string) $f['estimate_title']), 'bill_number' => trim((string) $f['bill_number']), 'bill_date' => $date,
                'year' => (int) substr($date, 0, 4), 'month' => (int) substr($date, 5, 2), 'agency_id' => (int) $f['agency_id'],
                'total_expense_in_this_work_type' => self::decimal($f['total_expense_in_this_work_type'] ?? null),
                'total_expense_on_generator' => self::decimal($f['total_expense_on_generator'] ?? null),
                'last_meter_reading' => (int) ($f['last_meter_reading'] ?? 0), 'meter_reading' => (int) ($f['meter_reading'] ?? 0),
                'payment_mode' => ($f['payment_mode'] ?? '') === '' ? null : (string) $f['payment_mode'],
                'total_quantity' => array_sum(array_map(fn ($l) => (int) round($l['quantity']), $lines)), // as the lines store them
                'total_amount' => round(array_sum(array_column($lines, 'amount')), 2),
            ];
            if ($id === null) {
                $id = LegacyIds::next('generator_bill', 'id');
                DB::table('generator_bill')->insert(['id' => $id] + $row + array_fill_keys(self::FILES, '') + $files + ['created_by' => $by,
                    'approved_by_inspactor' => 0, 'ins_app_id' => 0, 'approved_by_maintenance' => 0, 'approved_by_audit' => 0, 'status' => 1, 'description' => '',
                    'created_at' => $now, 'updated_at' => $now]);
            } else {
                $old = $this->lockEditable($id);
                foreach ($files as $kind => $name) {
                    if (trim((string) $old->{$kind}) !== '') {
                        $this->replaced[] = ['generator/'.$kind, (string) $old->{$kind}];
                    }
                }
                DB::table('generator_bill')->where('id', $id)->update($row + $files + ['updated_at' => $now]);
                DB::table('generator_bill_material')->where('generator_bill_id', $id)->delete();
            }
            foreach ($lines as $line) {
                DB::table('generator_bill_material')->insert(['id' => LegacyIds::next('generator_bill_material', 'id'), 'generator_bill_id' => $id,
                    'quantity' => (int) round($line['quantity'])] + $line + ['created_by' => $by, 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }

            return $id;
        });
    }

    /** @return list<array{0: string, 1: string}> [folder, name] of the documents the last save replaced */
    public function replaced(): array
    {
        return $this->replaced;
    }

    /** CI3 delete_row for a bill: status 0, only until the inspector approves it (GN3). */
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $this->lockEditable($id);
            DB::table('generator_bill')->where('id', $id)->update(['status' => 0, 'updated_at' => now()->format('Y-m-d H:i:s')]);
        });
    }

    public static function editable(object $bill): bool
    {
        return (int) $bill->approved_by_inspactor !== 1 && (int) $bill->approved_by_maintenance !== 1;
    }

    private function lockEditable(int $id): object
    {
        $bill = DB::table('generator_bill')->where('id', $id)->where('status', 1)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
        if (! self::editable($bill)) {
            throw new GeneratorRefused('The inspector has approved this bill, so it can no longer change.');
        }

        return $bill;
    }

    private static function decimal(mixed $value): float
    {
        return is_numeric($value) ? round((float) $value, 2) : 0.0;
    }
}
