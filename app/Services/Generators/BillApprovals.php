<?php

namespace App\Services\Generators;

use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * GN1: a generator bill is approved in two steps, in order (CI3 verify_generator_bill, save_approved_ /
 * save_unapproved_bill_maintenance): the inspector approves (or takes it back while maintenance has not approved);
 * then maintenance approves (1) or rejects (2) with remarks. CI3's columns are written, including the maintenance
 * approval date its screens never set; every decision is recorded in lv_generator_bill_approvals.
 */
class BillApprovals
{
    public const LOG = 'lv_generator_bill_approvals';

    public function inspector(int $id, bool $approve, int $by): void
    {
        DB::transaction(function () use ($id, $approve, $by) {
            $bill = $this->lock($id);
            if ($approve && (int) $bill->approved_by_inspactor === 1) {
                throw new GeneratorRefused('The inspector has already approved this bill.');
            }
            if (! $approve && (int) $bill->approved_by_maintenance === 1) {
                throw new GeneratorRefused('The inspector\'s approval stays: maintenance has approved this bill.');
            }
            if (! $approve && (int) $bill->approved_by_inspactor !== 1) {
                throw new GeneratorRefused('The inspector has not approved this bill.');
            }
            // a bill maintenance rejected goes back to waiting for maintenance (its rejection stays in the history)
            $reset = (int) $bill->approved_by_maintenance === 2 ? ['approved_by_maintenance' => 0, 'description' => '', 'approved_by_maintanence_date' => null] : [];
            DB::table('generator_bill')->where('id', $id)->update(['approved_by_inspactor' => $approve ? 1 : 0,
                'ins_app_dates' => $approve ? now()->format('Y-m-d H:i:s') : null, 'ins_app_id' => $by, 'updated_at' => now()->format('Y-m-d H:i:s')] + $reset);
            $this->log($id, 'inspector', $approve ? 'approved' : 'unapproved', null, $by);
        });
    }

    public function maintenance(int $id, bool $approve, string $remarks, int $by): void
    {
        DB::transaction(function () use ($id, $approve, $remarks, $by) {
            $bill = $this->lock($id);
            if ((int) $bill->approved_by_inspactor !== 1) {
                throw new GeneratorRefused('The inspector has to approve this bill first.');
            }
            if ((int) $bill->approved_by_maintenance === ($approve ? 1 : 2)) {
                throw new GeneratorRefused($approve ? 'Maintenance has already approved this bill.' : 'Maintenance has already rejected this bill.');
            }
            $remarks = mb_substr(trim($remarks), 0, 111);
            DB::table('generator_bill')->where('id', $id)->update(['approved_by_maintenance' => $approve ? 1 : 2, 'description' => $remarks,
                'approved_by_maintanence_date' => $approve ? now()->format('Y-m-d H:i:s') : null, 'updated_at' => now()->format('Y-m-d H:i:s')]);
            $this->log($id, 'maintenance', $approve ? 'approved' : 'rejected', $remarks === '' ? null : $remarks, $by);
        });
    }

    private function lock(int $id): object
    {
        return DB::table('generator_bill')->where('id', $id)->where('status', 1)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
    }

    private function log(int $id, string $step, string $decision, ?string $remarks, int $by): void
    {
        DB::table(self::LOG)->insert(['bill_id' => $id, 'step' => $step, 'decision' => $decision, 'remarks' => $remarks, 'created_by' => $by,
            'created_at' => now()->format('Y-m-d H:i:s')]);
    }
}
