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

    /** Columns a decision writes: they are not part of what the approver saw (version()). */
    private const DECISION_COLUMNS = ['approved_by_inspactor', 'ins_app_dates', 'ins_app_id', 'approved_by_maintenance', 'description',
        'approved_by_maintanence_date', 'updated_at'];

    /**
     * M1 (owner, 2026-11-27): a fingerprint of the bill and its lines as the approver sees them. CI3's own edits may not
     * touch updated_at, so the content is compared, not the time.
     */
    public function version(int $id): string
    {
        $bill = (array) (DB::table('generator_bill')->where('id', $id)->first() ?? throw new RecordNotFoundException);
        $lines = DB::table('generator_bill_material')->where('generator_bill_id', $id)->orderBy('id')->get()
            ->map(fn ($l) => array_diff_key((array) $l, ['updated_at' => 1]))->all();

        return sha1(json_encode([array_diff_key($bill, array_flip(self::DECISION_COLUMNS)), $lines]));
    }

    /** @param string|null $seen version() when the approver opened the bill: an approval is refused if it changed since */
    public function inspector(int $id, bool $approve, int $by, ?string $seen = null): void
    {
        DB::transaction(function () use ($id, $approve, $by, $seen) {
            $bill = $this->lock($id);
            if ($approve && (int) $bill->approved_by_inspactor === 1) {
                throw new GeneratorRefused('The inspector has already approved this bill.');
            }
            if ($approve && $seen !== null) {
                DB::table('generator_bill_material')->where('generator_bill_id', $id)->lockForUpdate()->get(['id']);
                if (! hash_equals($this->version($id), $seen)) {
                    throw new GeneratorRefused('The bill changed since you opened it. Look at it again before approving.');
                }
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
            // M3 (owner, 2026-11-27): maintenance approval is final; a rejected bill can still be approved
            if ((int) $bill->approved_by_maintenance === 1) {
                throw new GeneratorRefused('Maintenance approval is final: this bill can no longer be rejected.');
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
