<?php

namespace App\Services\Installments;

use App\Queries\Installments\AdvanceQuery;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Advance Payments writes, in CI3's row shapes (Installments::add, edit, approve, unapprove; Installments_model
 * set_staff_salary_start, release_installment_deductions): diesel bills, own-vehicle bills and salary sheets read and
 * recover these rows. Emails follow each add and approval (IN1), after the change is saved.
 */
final class Advances
{
    /** CI3's upload folder (assets/uploads/installment/installment_document). */
    public const FOLDER = 'installment/installment_document';

    public function __construct(private readonly AdvanceQuery $query, private readonly AdvanceEmails $emails) {}

    /**
     * CI3 add: one of staff (role, staff, reason), vendor (vendor, vehicle, reason), agency (agency, academy, reason;
     * one installment); today's year, month and due date; status 1, not approved; then the "created" email.
     *
     * @param  array<string, mixed>  $f
     */
    public function create(array $f, ?string $document, int $by): int
    {
        $row = $this->row($f, null);
        $id = (int) DB::table('installments')->insertGetId($row + [
            'installment_document' => (string) $document, 'year' => now()->format('Y'), 'month' => now()->format('m'),
            'due_date' => now()->toDateString(), 'status' => 1, 'approve' => 0, 'created_by' => $by,
        ]);
        $this->email($id, 'created', $by);

        return $id;
    }

    private const UNUSED_IDS = ['role_id' => null, 'staff_id' => null, 'vendor_id' => null, 'vehicle_id' => null, 'agency_id' => null, 'academy_id' => null];

    /** CI3 offered Edit only for an advance never approved: approve 0 (or empty, as vehicle insurance inserts it); not after unapproving. */
    public static function editable(object $installment): bool
    {
        return (int) $installment->approve === 0;
    }

    /**
     * CI3 edit, only before approval (CI3 only hid the link); the document stays unless a new one is given (CI3 emptied it).
     *
     * @param  array<string, mixed>  $f
     */
    public function update(int $id, array $f, ?string $document): void
    {
        DB::transaction(function () use ($id, $f, $document) {
            $current = DB::table('installments')->where('id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if (! self::editable($current)) {
                throw new AdvanceRefused('This advance has been approved and can no longer be edited.');
            }
            // the other kinds' ids are cleared: CI3 reads vehicle_id of any kind of advance for diesel-bill recovery
            DB::table('installments')->where('id', $id)->update($this->row($f, $id) + self::UNUSED_IDS + ($document !== null ? ['installment_document' => $document] : []));
        });
    }

    /**
     * CI3 approve: approved today; a staff advance gets the salary month its deductions start (this month, or next if this
     * month's salary is already approved; Installments_model::set_staff_salary_start); then the "approved" email.
     */
    public function approve(int $id, int $by): void
    {
        DB::transaction(function () use ($id) {
            $i = DB::table('installments')->where('id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if ((int) $i->approve === 1) {
                throw new AdvanceRefused('This advance is already approved.');
            }
            $set = ['approve' => 1, 'approval_date' => now()->toDateString()];
            if ($i->advance_to === 'staff' && empty($i->salary_start_month)) {
                $role = DB::table('staff')->where('staff_id', (int) $i->staff_id)->value('role_id');
                $start = now()->startOfMonth();
                if ($role !== null && DB::table('salary_sheet_summary')->where(['year' => (int) $start->format('Y'), 'month' => (int) $start->format('n'),
                    'role_id' => (int) $role, 'is_approved' => 1])->exists()) {
                    $start = $start->addMonthNoOverflow();
                }
                $set['salary_start_month'] = $start->format('Y-m');
            }
            DB::table('installments')->where('id', $id)->update($set);
        });
        $this->email($id, 'approved', $by);
    }

    /**
     * CI3 unapprove: approve 2; an agency advance gives back what own-vehicle bills recovered from it (deductions
     * released, the advance active again, those bills' advance_deduction recomputed).
     */
    public function unapprove(int $id, int $by): void
    {
        DB::transaction(function () use ($id, $by) {
            $i = DB::table('installments')->where('id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if ((int) $i->approve !== 1) {
                throw new AdvanceRefused('Only an approved advance can be unapproved.');
            }
            DB::table('installments')->where('id', $id)->update(['approve' => 2]);
            $active = DB::table('agency_advance_deduction')->where('installment_id', $id)->where('status', 1)->lockForUpdate()->get();
            foreach ($active as $d) {
                DB::table('agency_advance_deduction')->where('id', $d->id)->update(['status' => 0, 'released_by' => $by, 'released_at' => now()->format('Y-m-d H:i:s')]);
                DB::table('installments')->where('id', $d->installment_id)->update(['active' => 1]);
            }
            foreach ($active->pluck('trust_vehicle_id')->unique() as $bill) {
                $sum = (float) DB::table('agency_advance_deduction')->where('trust_vehicle_id', $bill)->where('status', 1)->sum('amount');
                DB::table('trust_vehicle')->where('trust_vehicle_id', $bill)->update(['advance_deduction' => round($sum, 2)]);
            }
        });
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function row(array $f, ?int $id): array
    {
        $to = (string) $f['advance_to'];
        $row = ['advance_to' => $to, 'advance_amount' => trim((string) $f['advance_amount']), 'remarks' => trim((string) ($f['remarks'] ?? '')),
            'no_of_installments' => $to === 'agency' ? 1 : (int) $f['no_of_installments'], 'reason_id' => (int) $f['reason_id']];
        if ($to === 'staff') {
            if ($id === null && $this->query->activeFor('staff', (int) $f['staff_id'], (int) $f['reason_id'])) {
                throw new AdvanceRefused('Another advance is already active for this staff member with this reason.');
            }

            return $row + ['role_id' => (int) $f['role_id'], 'staff_id' => (int) $f['staff_id']];
        }
        if ($to === 'vendor') {
            if ($id === null && $this->query->activeFor('vehicle', (int) $f['vehicle_id'], (int) $f['reason_id'])) {
                throw new AdvanceRefused('Another advance is already active for this vehicle with this reason.');
            }
            if ((int) $f['reason_id'] === $this->query->validationReasonId()) {
                $bills = $this->query->validationBills((int) $f['vendor_id'], (int) $f['vehicle_id']);
                $bill = (int) ($f['validation_bill_id'] ?? 0);
                if (! isset($bills[$bill])) {
                    throw new AdvanceRefused('Please select a validation bill for this vehicle.');
                }
                if ((float) $row['advance_amount'] > $bills[$bill]) {
                    throw new AdvanceRefused('The advance amount cannot be more than the validation bill\'s final amount ('.$bills[$bill].').');
                }
            }

            return $row + ['vendor_id' => (int) $f['vendor_id'], 'vehicle_id' => (int) $f['vehicle_id']];
        }

        return $row + ['agency_id' => (int) $f['agency_id'], 'academy_id' => (int) $f['academy_id']];
    }

    /** CI3 sent the email after saving and logged a failure; so does this (recorded, can be sent again). */
    private function email(int $id, string $event, int $by): void
    {
        try {
            $this->emails->send($id, $event, $by);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
