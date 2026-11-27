<?php

namespace App\Queries\Installments;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What has come back from an advance (port of CI3 Installments_model::get_recovery) and its ledger (Installments::
 * view_ledger). Vendor advances come back as installments of approved diesel bills (installments_log, paid 1; those of
 * bills still waiting for approval are "pending"); agency advances as deductions from own-vehicle bills
 * (agency_advance_deduction, status 1); staff advances as salary deductions (staff_advance_deduction), "not tracked" for
 * those approved (or unapproved) before salary deduction existed.
 */
final class Recovery
{
    /** @return array{amount: float, recovered: float, balance: float, percent: float, pending: float, tracked: bool, events: list<array{label: string, amount: float}>} */
    public function of(object $installment): array
    {
        return $this->ofMany([$installment])[$installment->id];
    }

    /**
     * of() for a whole page of advances: one query per kind of recovery, whatever their number (performance P10: the list
     * called of() per row).
     *
     * @param  iterable<object>  $installments
     * @return array<int|string, array> installment id => of()'s answer
     */
    public function ofMany(iterable $installments): array
    {
        $installments = collect($installments);
        if ($installments->isEmpty()) {
            return [];
        }
        $ids = fn (callable $which) => $installments->filter($which)->map(fn ($i) => (int) $i->id)->values()->all();
        $vendorLogs = self::grouped($ids(fn ($i) => $i->advance_to === 'vendor'), fn ($ids) => DB::table('installments_log as l')
            ->leftJoin('submit_diesel_bill as b', 'b.diesel_bill_submission_id', '=', 'l.bill_id')
            ->whereIn('l.installment_id', $ids)->where('l.status', 1)->orderBy('l.id')
            ->get(['l.installment_id', 'l.installment_amount', 'l.paid', 'b.diesel_bill_submission_id as bill_exists', 'b.year', 'b.month', 'b.approved', 'b.approve_upapproved', 'b.status as bill_status']));
        $agency = $this->agencyDeductionsFor($ids(fn ($i) => $i->advance_to === 'agency'));
        $salary = $this->salaryDeductionsFor($ids(fn ($i) => $i->advance_to === 'staff' && ! empty($i->salary_start_month)));

        return $installments->mapWithKeys(fn ($i) => [$i->id => $this->compute($i, $vendorLogs[(int) $i->id] ?? [], $agency[(int) $i->id] ?? [], $salary[(int) $i->id] ?? [])])->all();
    }

    /**
     * @param  list<int>  $ids
     * @param  callable(list<int>): iterable<object>  $query  rows with an installment_id
     * @return array<int, list<object>>
     */
    private static function grouped(array $ids, callable $query): array
    {
        $groups = [];
        if ($ids !== []) {
            foreach ($query($ids) as $row) {
                $groups[(int) $row->installment_id][] = $row;
            }
        }

        return $groups;
    }

    /**
     * @param  list<object>  $logs  the vendor advance's installments_log rows with their bills
     * @param  list<object>  $agencyDeductions
     * @param  list<object>  $salaryDeductions
     */
    private function compute(object $installment, array $logs, array $agencyDeductions, array $salaryDeductions): array
    {
        $events = [];
        $pending = 0.0;
        $tracked = true;

        if ($installment->advance_to === 'vendor') {
            foreach ($logs as $log) {
                if (! $log->paid) {
                    // only bills that still exist and wait for approval (logs of deleted bills are left behind)
                    if ($log->bill_exists && (string) $log->bill_status === '1' && (int) $log->approved === 0 && (int) $log->approve_upapproved !== 2) {
                        $pending += (float) $log->installment_amount;
                    }

                    continue;
                }
                $events[] = ['label' => $log->month ? 'Diesel bill '.Carbon::create((int) $log->year, (int) $log->month, 1)->format('M Y') : 'Diesel bill',
                    'amount' => (float) $log->installment_amount];
            }
        } elseif ($installment->advance_to === 'agency') {
            foreach ($agencyDeductions as $d) {
                $events[] = ['label' => 'Bill '.$d->bill_number.($d->bill_date ? ' ('.Carbon::parse($d->bill_date)->format('d M Y').')' : ''), 'amount' => (float) $d->amount];
            }
        } elseif ($installment->advance_to === 'staff') {
            if (empty($installment->salary_start_month)) {
                $tracked = ! in_array((int) $installment->approve, [1, 2], true);
            } else {
                foreach ($salaryDeductions as $d) {
                    $events[] = ['label' => 'Salary '.Carbon::create((int) $d->year, (int) $d->month, 1)->format('M Y'), 'amount' => (float) $d->amount];
                }
            }
        }

        $amount = round((float) $installment->advance_amount, 2);
        $recovered = round(array_sum(array_column($events, 'amount')), 2);

        return [
            'amount' => $amount,
            'recovered' => $recovered,
            'balance' => round(max(0, $amount - $recovered), 2),
            'percent' => $amount > 0 ? min(100.0, round($recovered / $amount * 100, 1)) : 0.0,
            'pending' => round(min($pending, max(0, $amount - $recovered)), 2), // can't recover more than the balance
            'tracked' => $tracked,
            'events' => $events,
        ];
    }

    /**
     * CI3 view_ledger: agency deductions with the balance; staff salary months with the balance; otherwise the monthly
     * installments due so far (one per month after the due date, up to today).
     *
     * @return array{kind: string, rows: list<array<string, mixed>>, balance: ?float}
     */
    public function ledger(object $installment): array
    {
        if ($installment->advance_to === 'agency') {
            $rows = array_map(fn ($d) => ['amount' => (float) $d->amount, 'date' => (string) $d->bill_date, 'bill' => (string) $d->bill_number, 'vehicle' => (string) $d->rc_number],
                $this->agencyDeductions((int) $installment->id));

            return ['kind' => 'agency', 'rows' => $rows, 'balance' => $rows === [] ? null : round((float) $installment->advance_amount - array_sum(array_column($rows, 'amount')), 2)];
        }
        if ($installment->advance_to === 'staff' && ! empty($installment->salary_start_month)) {
            $rows = array_map(fn ($d, $i) => ['amount' => (float) $d->amount, 'date' => Carbon::create((int) $d->year, (int) $d->month, 1)->format('M Y'), 'number' => $i + 1],
                $deductions = $this->salaryDeductions((int) $installment->id), array_keys($deductions));

            return ['kind' => 'salary', 'rows' => $rows, 'balance' => $rows === [] ? null : round((float) $installment->advance_amount - array_sum(array_column($rows, 'amount')), 2)];
        }

        $rows = [];
        $count = max(1, (int) $installment->no_of_installments);
        $each = round((float) $installment->advance_amount / $count, 2);
        $due = $installment->due_date && $installment->due_date > '1000-01-01' ? Carbon::parse($installment->due_date) : null;
        for ($i = 0; $due !== null && $i < (int) $installment->no_of_installments; $i++) {
            $due = $due->copy()->modify('+1 month'); // CI3's DateTime::modify: 31 Jan + 1 month = 3 Mar, as its ledger shows
            if ($due->isAfter(now())) {
                break;
            }
            $rows[] = ['amount' => $each, 'date' => $due->format('d M Y'), 'number' => $i + 1];
        }

        return ['kind' => 'schedule', 'rows' => $rows, 'balance' => null];
    }

    /** @return list<object> */
    private function agencyDeductions(int $installmentId): array
    {
        return $this->agencyDeductionsFor([$installmentId])[$installmentId] ?? [];
    }

    /** @param list<int> $ids @return array<int, list<object>> */
    private function agencyDeductionsFor(array $ids): array
    {
        return self::grouped($ids, fn ($ids) => DB::table('agency_advance_deduction as d')->leftJoin('trust_vehicle as tv', 'tv.trust_vehicle_id', '=', 'd.trust_vehicle_id')
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'tv.vehicle_id')
            ->whereIn('d.installment_id', $ids)->where('d.status', 1)->orderBy('d.id')
            ->get(['d.installment_id', 'd.amount', 'tv.bill_number', 'tv.bill_date', 'v.rc_number']));
    }

    /** @return list<object> */
    private function salaryDeductions(int $installmentId): array
    {
        return $this->salaryDeductionsFor([$installmentId])[$installmentId] ?? [];
    }

    /** @param list<int> $ids @return array<int, list<object>> */
    private function salaryDeductionsFor(array $ids): array
    {
        return self::grouped($ids, fn ($ids) => DB::table('staff_advance_deduction')->whereIn('installment_id', $ids)->where('amount', '>', 0)
            ->orderBy('year')->orderBy('month')->get(['installment_id', 'year', 'month', 'amount']));
    }
}
