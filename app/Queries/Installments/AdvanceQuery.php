<?php

namespace App\Queries\Installments;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Advance Payments reads, from CI3's tables as CI3 reads them (Installments::installments_list, advance_csv, advance_pdf,
 * add / edit choices, get_vendor_vehicles, get_validation_bills). $inspector is the inspector's academies (CI3
 * inspector_academy_ids), or null for everyone else (no academy limit, as CI3).
 */
final class AdvanceQuery
{
    public const PER_PAGE = 25;

    /** CI3 inspector_scope_sql: agency advances of their academies, vendor advances of vehicles in them; never staff. @param list<int>|null $inspector */
    private static function scoped(Builder $query, ?array $inspector): Builder
    {
        if ($inspector === null) {
            return $query;
        }

        return $query->where(fn ($w) => $w->where(fn ($a) => $a->where('i.advance_to', 'agency')->whereIn('i.academy_id', $inspector))
            ->orWhere(fn ($v) => $v->where('i.advance_to', 'vendor')->whereIn('i.vehicle_id', DB::table('vehicle')->whereIn('academy_id', $inspector)->select('vehicle_id'))));
    }

    /**
     * CI3 installments_list: status 1 and being recovered (active 1), newest first; fully recovered ones (active 0) on
     * request (IN2); filters approval date, staff, vendor; waiting for approval (approve 0, the Home figure's link).
     *
     * @param  list<int>|null  $inspector
     */
    public function listing(?array $inspector, ?string $approvalDate = null, ?int $staffId = null, ?int $vendorId = null, bool $recovered = false, bool $waiting = false): Builder
    {
        return self::scoped(DB::table('installments as i'), $inspector)
            ->where('i.status', 1)->where('i.active', $recovered ? 0 : 1)
            ->when($waiting, fn ($q) => $q->where('i.approve', 0))
            ->when($approvalDate !== null, fn ($q) => $q->where('i.approval_date', $approvalDate))
            ->when($staffId !== null, fn ($q) => $q->where('i.staff_id', $staffId))
            ->when($vendorId !== null, fn ($q) => $q->where('i.vendor_id', $vendorId))
            ->select('i.*')->orderByDesc('i.created_at')->orderByDesc('i.id');
    }

    /** @param list<int>|null $inspector */
    public function find(int $id, ?array $inspector): ?object
    {
        return self::scoped(DB::table('installments as i'), $inspector)->where('i.id', $id)->first(['i.*']);
    }

    /**
     * Who each advance is for, as CI3's list shows it: staff (name, the academy of their staff_academy row, role),
     * vendor (name, its academy, the vehicle), agency (name, the advance's academy); the reason.
     *
     * @param  iterable<object>  $rows
     * @return array<int, array{name: string, academy: string, vehicle: string, role: string, reason: string}>
     */
    public function describe(iterable $rows): array
    {
        $rows = collect($rows);
        $ids = fn (string $key) => $rows->pluck($key)->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();
        $staff = DB::table('staff as s')->leftJoin('roles as r', 'r.id', '=', 's.role_id')->whereIn('s.staff_id', $ids('staff_id'))
            ->get(['s.staff_id', 's.first_name', 's.last_name', 'r.role_name'])->keyBy('staff_id');
        $staffAcademy = DB::table('staff_academy as sa')->join('academy as a', 'a.academy_id', '=', 'sa.academy_id')->whereIn('sa.staff_id', $ids('staff_id'))
            ->orderBy('sa.staff_academy_id')->orderBy('a.id')->get(['sa.staff_id', 'a.academy'])->groupBy('staff_id')->map(fn ($g) => (string) $g->first()->academy);
        $vendors = DB::table('vendor as v')->leftJoin('academy as a', 'a.academy_id', '=', 'v.academy_id')->whereIn('v.vendor_id', $ids('vendor_id'))
            ->orderBy('a.id')->get(['v.vendor_id', 'v.vendor_name', 'a.academy'])->unique('vendor_id')->keyBy('vendor_id');
        $agencies = DB::table('agency')->whereIn('agency_id', $ids('agency_id'))->pluck('agency_name', 'agency_id');
        $academies = DB::table('academy')->whereIn('academy_id', $ids('academy_id'))->orderByRaw('status = 1 DESC')->orderBy('id')->get(['academy_id', 'academy'])
            ->unique('academy_id')->pluck('academy', 'academy_id');
        $vehicles = DB::table('vehicle')->whereIn('vehicle_id', $ids('vehicle_id'))->pluck('rc_number', 'vehicle_id');
        $reasons = DB::table('installment_reasons')->whereIn('id', $ids('reason_id'))->pluck('reason', 'id');

        return $rows->mapWithKeys(function ($r) use ($staff, $staffAcademy, $vendors, $agencies, $academies, $vehicles, $reasons) {
            $about = ['name' => '', 'academy' => '', 'vehicle' => $r->vehicle_id ? (string) ($vehicles[$r->vehicle_id] ?? 'NA') : 'NA', 'role' => '',
                'reason' => (string) ($reasons[$r->reason_id] ?? '')];
            if ($r->advance_to === 'staff' && ($s = $staff[$r->staff_id] ?? null)) {
                $about = ['name' => $s->first_name.' '.$s->last_name, 'academy' => (string) ($staffAcademy[$r->staff_id] ?? ''), 'role' => (string) $s->role_name] + $about;
            } elseif ($r->advance_to === 'vendor' && ($v = $vendors[$r->vendor_id] ?? null)) {
                $about = ['name' => (string) $v->vendor_name, 'academy' => (string) $v->academy] + $about;
            } elseif ($r->advance_to === 'agency') {
                $about = ['name' => (string) ($agencies[$r->agency_id] ?? ''), 'academy' => (string) ($academies[$r->academy_id] ?? '')] + $about;
            }

            return [(int) $r->id => $about];
        })->all();
    }

    /**
     * CI3 advance_csv (the bank's bulk-payment file): approved advances with status 1, CI3's 33 columns after Sr No. For
     * staff the account number and branch are read from their own columns (CI3 read account_no and wrote its branch to a
     * misspelt variable, so both came out empty or "NA"; the bank needs them).
     *
     * @param  list<int>|null  $inspector
     * @return list<list<string>>
     */
    public function csvRows(?array $inspector, ?string $approvalDate = null, ?int $staffId = null, ?int $vendorId = null): array
    {
        $rows = self::scoped(DB::table('installments as i'), $inspector)->where('i.status', 1)->where('i.approve', 1)
            ->when($approvalDate !== null, fn ($q) => $q->whereDate('i.approval_date', $approvalDate))
            ->when($staffId !== null, fn ($q) => $q->where('i.staff_id', $staffId))
            ->when($vendorId !== null, fn ($q) => $q->where('i.vendor_id', $vendorId))
            ->orderByDesc('i.created_at')->orderByDesc('i.id')->get(['i.*']);

        $people = $this->beneficiaries($rows);

        return $rows->map(function ($r) use ($people) {
            $na = ['code' => 'NA', 'account' => 'NA', 'name' => 'NA', 'ifsc' => 'NA', 'bank' => 'NA', 'branch' => 'NA', 'pan' => 'NA', 'rc' => ''];
            if ($r->advance_to === 'staff' && ($s = $people['staff'][$r->staff_id] ?? null)) {
                $p = ['code' => $s->employee_id, 'account' => $s->account_number, 'name' => $s->username, 'ifsc' => $s->ifsc_code, 'bank' => $s->bank_name,
                    'branch' => $s->bank_branch_name, 'pan' => $s->pan_number, 'rc' => ''];
            } elseif ($r->advance_to === 'vendor') {
                $v = $people['vendors'][$r->vendor_id] ?? null;
                $p = ($v ? ['code' => $v->vendor_code, 'account' => $v->account_no, 'name' => $v->vendor_name, 'ifsc' => $v->ifsc_code, 'bank' => $v->bank_name,
                    'branch' => $v->bank_branchname, 'pan' => $v->pan_no] : $na) + ['rc' => (string) ($people['vehicles'][$r->vehicle_id] ?? 'NA')];
            } elseif ($r->advance_to === 'agency') {
                $a = $people['agencies'][$r->agency_id] ?? null;
                $p = $a ? ['code' => 'NA', 'account' => $a->account_number, 'name' => $a->agency_name, 'ifsc' => $a->ifsc_code, 'bank' => $a->bank_name,
                    'branch' => $a->branch_name, 'pan' => $a->pan_no, 'rc' => 'NA'] : ['rc' => 'NA'] + $na;
            } else {
                $p = $na;
            }
            $amount = (string) $r->advance_amount;

            return [(string) $p['code'], (string) $p['account'], $amount, (string) $p['name'], ...array_fill(0, 19, ''),
                (string) $p['ifsc'], (string) $p['bank'], (string) $p['branch'], '', (string) $p['pan'], (string) $p['rc'], $amount,
                (string) ((float) $amount * (1 / 100)), (int) $r->approve === 1 ? 'Approved' : 'Not Approved', (string) $r->remarks];
        })->all();
    }

    /**
     * The staff, vendors, agencies and vehicles of some advances, each read once (the CSV and the report).
     *
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return array{staff: \Illuminate\Support\Collection, vendors: \Illuminate\Support\Collection, agencies: \Illuminate\Support\Collection, vehicles: \Illuminate\Support\Collection}
     */
    private function beneficiaries($rows): array
    {
        $ids = fn (string $to, string $key) => $rows->where('advance_to', $to)->pluck($key)->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();

        return [
            // Only the columns the CSV and the report print: a staff row averages ~24 KB on the real data (P12).
            'staff' => DB::table('staff')->whereIn('staff_id', $ids('staff', 'staff_id'))
                ->get(['staff_id', 'employee_id', 'account_number', 'username', 'ifsc_code', 'bank_name', 'bank_branch_name', 'pan_number'])->keyBy('staff_id'),
            'vendors' => DB::table('vendor')->whereIn('vendor_id', $ids('vendor', 'vendor_id'))
                ->get(['vendor_id', 'vendor_code', 'account_no', 'vendor_name', 'ifsc_code', 'bank_name', 'bank_branchname', 'pan_no'])->keyBy('vendor_id'),
            'agencies' => DB::table('agency')->whereIn('agency_id', $ids('agency', 'agency_id'))
                ->get(['agency_id', 'account_number', 'agency_name', 'ifsc_code', 'bank_name', 'branch_name', 'pan_no'])->keyBy('agency_id'),
            'vehicles' => DB::table('vehicle')->whereIn('vehicle_id', $ids('vendor', 'vehicle_id'))->pluck('rc_number', 'vehicle_id'),
        ];
    }

    public const REPORT_HEADERS = ['SRNO', 'Academy', 'Vehicle', 'Staff Type', 'Name', 'Advance Type', 'Amount', 'TDS', 'No of Installments',
        'PAN No', 'IFSC Code', 'Bank Name', 'Bank Branch Name', 'Added Date', 'Due Date', 'Approval Date'];

    /**
     * CI3 advance_pdf: approved advances whatever their status (CI3's PDF did not check it), CI3's 15 columns after SRNO, in
     * table order. Each row has its own bank details: CI3 never read a staff member's and wrote the branch to a misspelt
     * variable, so a row showed the previous row's branch and vehicle.
     *
     * @param  list<int>|null  $inspector
     * @return list<list<string>>
     */
    public function reportRows(?array $inspector, ?string $approvalDate = null, ?int $staffId = null, ?int $vendorId = null): array
    {
        $rows = self::scoped(DB::table('installments as i'), $inspector)->where('i.approve', 1)
            ->when($approvalDate !== null, fn ($q) => $q->whereDate('i.approval_date', $approvalDate))
            ->when($staffId !== null, fn ($q) => $q->where('i.staff_id', $staffId))
            ->when($vendorId !== null, fn ($q) => $q->where('i.vendor_id', $vendorId))
            ->orderBy('i.id')->get(['i.*']);
        $about = $this->describe($rows);
        $people = $this->beneficiaries($rows);

        return $rows->map(function ($r) use ($about, $people) {
            $bank = match ($r->advance_to) {
                'staff' => ($s = $people['staff'][$r->staff_id] ?? null) ? (object) ['pan' => $s->pan_number, 'ifsc' => $s->ifsc_code, 'bank' => $s->bank_name, 'branch' => $s->bank_branch_name] : null,
                'vendor' => ($v = $people['vendors'][$r->vendor_id] ?? null) ? (object) ['pan' => $v->pan_no, 'ifsc' => $v->ifsc_code, 'bank' => $v->bank_name, 'branch' => $v->bank_branchname] : null,
                'agency' => ($a = $people['agencies'][$r->agency_id] ?? null) ? (object) ['pan' => $a->pan_no, 'ifsc' => $a->ifsc_code, 'bank' => $a->bank_name, 'branch' => $a->branch_name] : null,
                default => null,
            };
            $a = $about[(int) $r->id];
            $amount = (string) $r->advance_amount;
            $na = fn ($v) => trim((string) $v) === '' ? 'NA' : (string) $v;

            return [$a['academy'], $r->advance_to === 'vendor' ? $a['vehicle'] : 'NA', (string) $r->advance_to, $a['name'], $a['reason'], $amount,
                (string) ((float) $amount * (1 / 100)), (string) $r->no_of_installments, $na($bank->pan ?? ''), $na($bank->ifsc ?? ''), $na($bank->bank ?? ''),
                $na($bank->branch ?? ''), (string) $r->created_at, (string) $r->due_date, (string) $r->approval_date];
        })->all();
    }

    /** @return array<int, string> CI3 add: active roles other than admin */
    public function roleChoices(): array
    {
        return DB::table('roles')->where('status', 1)->where('slug', '!=', 'admin')->orderBy('id')->pluck('role_name', 'id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> active staff of a role, by username */
    public function staffChoices(int $roleId): array
    {
        return DB::table('staff')->where('status', 1)->where('role_id', $roleId)->orderBy('username')
            ->get(['staff_id', 'username', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($s) => [(int) $s->staff_id => trim($s->first_name.' '.$s->last_name).' ('.trim((string) $s->username).')'])->all();
    }

    /** @return array<int, string> the list's staff filter: active, approved staff by username */
    public function staffFilter(): array
    {
        return DB::table('staff')->where('staff_approval_status', 1)->where('status', 1)->orderBy('username')->pluck('username', 'staff_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> CI3 get_vendors: every vendor, or for an inspector those with a vehicle in their academies @param list<int>|null $inspector */
    public function vendorChoices(?array $inspector, bool $approvedOnly = false): array
    {
        $vendors = DB::table('vendor')->when($approvedOnly, fn ($q) => $q->where('vendor_approval_status', 1))->orderBy('vendor_name')
            ->get(['vendor_id', 'vendor_name', 'pan_no', 'assigned_vehicle']);
        if ($inspector !== null) {
            $theirs = DB::table('vehicle')->whereIn('academy_id', $inspector)->pluck('vehicle_id')->map(fn ($v) => (int) $v)->flip();
            $vendors = $vendors->filter(fn ($v) => collect(explode(',', (string) $v->assigned_vehicle))->contains(fn ($id) => isset($theirs[(int) $id])));
        }

        return $vendors->mapWithKeys(fn ($v) => [(int) $v->vendor_id => trim((string) $v->vendor_name).($v->pan_no ? ' ('.$v->pan_no.')' : '')])->all();
    }

    /** @return array<int, string> CI3 get_vendor_vehicles: the vendor's assigned vehicles (an inspector's academies only) @param list<int>|null $inspector */
    public function vendorVehicles(int $vendorId, ?array $inspector): array
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) DB::table('vendor')->where('vendor_id', $vendorId)->value('assigned_vehicle')))));

        return DB::table('vehicle')->whereIn('vehicle_id', $ids)->when($inspector !== null, fn ($q) => $q->whereIn('academy_id', $inspector))
            ->orderBy('vehicle_id')->pluck('rc_number', 'vehicle_id')->mapWithKeys(fn ($rc, $id) => [(int) $id => trim((string) $rc)])->all();
    }

    /** @return array<int, string> CI3 get_active_agencies */
    public function agencyChoices(): array
    {
        return DB::table('agency')->where('status', 1)->orderBy('agency_name')->pluck('agency_name', 'agency_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> CI3 get_academies: active academies (an inspector's only), one per academy_id @param list<int>|null $inspector */
    public function academyChoices(?array $inspector): array
    {
        return DB::table('academy')->where('status', 1)->when($inspector !== null, fn ($q) => $q->whereIn('academy_id', $inspector))
            ->orderBy('academy')->pluck('academy', 'academy_id')->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> CI3 get_all_reasons($type), by reason */
    public function reasons(string $type): array
    {
        return DB::table('installment_reasons')->where('type', $type)->orderBy('reason')->pluck('reason', 'id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** CI3 get_validation_reason_id: looked up by name (its id differs between servers). */
    public function validationReasonId(): ?int
    {
        $id = DB::table('installment_reasons')->where('type', 'vendor')->where('reason', 'Advance Against Validation')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * CI3 get_validation_bills: the vehicle's validation bills not yet a bill nor rejected, newest first, with CI3's final
     * amount (validation_bill_final_amount), only those with something left.
     *
     * @return array<int, float> bill id => final amount
     */
    public function validationBills(int $vendorId, int $vehicleId): array
    {
        $bills = DB::table('submit_diesel_bill')->where('vendor_id', $vendorId)->where('vehicle_id', $vehicleId)
            ->where('approve_validation_status', 1)->where('convert_to_bill', 0)->where('approved', 0)->whereRaw('COALESCE(approve_upapproved,0) != 2')
            ->orderByDesc('year')->orderByDesc('month')->get();
        $out = [];
        foreach ($bills as $bill) {
            $final = self::finalAmount($bill);
            if ($final > 0) {
                $out[(int) $bill->diesel_bill_submission_id] = $final;
            }
        }

        return $out;
    }

    /** CI3 validation_bill_final_amount (as Dieselrate::freeze_bill_amounts). */
    public static function finalAmount(object $bill): float
    {
        if ($bill->final_amount !== null && $bill->final_amount !== '') {
            return round((float) $bill->final_amount, 2);
        }
        $total = (float) $bill->total_amount + (float) $bill->extra_km + (float) $bill->vehicle_extra_expenditure + (float) $bill->incentive_amount + (float) $bill->vehicle_incentive_total;
        $final = $total - $total * 0.01;
        if ((float) $bill->security > 0) {
            $final -= (float) $bill->security;
        }
        if ((float) $bill->installment_amount > 0) {
            $final -= (float) $bill->installment_amount;
        }

        return round($final - (float) $bill->deduction_amount, 2);
    }

    /** CI3 get_active_installment_by_*: another approved, active advance for this staff member or vehicle and reason. */
    public function activeFor(string $kind, int $id, int $reasonId, ?int $except = null): bool
    {
        return DB::table('installments')->where($kind === 'staff' ? 'staff_id' : 'vehicle_id', $id)->where('approve', 1)->where('active', 1)
            ->where('reason_id', $reasonId)->when($except !== null, fn ($q) => $q->where('id', '!=', $except))->exists();
    }

    /** Advances waiting for approval (Home's figure). @param list<int>|null $inspector */
    public function waitingCount(?array $inspector): int
    {
        return $this->listing($inspector, waiting: true)->count();
    }
}
