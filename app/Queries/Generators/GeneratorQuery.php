<?php

namespace App\Queries\Generators;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Generator Management reads (CI3 GeneratorController + Generator_model): generators, bills and their material lines,
 * CI3's CSV and bill report, and the generator page's figures (GN4). Always limited to the staff member's academies
 * (null = admin, every academy; [] = none).
 */
final class GeneratorQuery
{
    public const PER_PAGE = 25;

    /** CI3 Generator_model's fixed choices. */
    public const TYPES = ['Non Silent' => 'Non Silent', 'Silent' => 'Silent'];

    public const COOLING = ['Air Cooled' => 'Air Cooled', 'Oil Cooled' => 'Oil Cooled', 'Water Cooled' => 'Water Cooled', 'Liquid Cooled' => 'Liquid Cooled'];

    public const CYLINDERS = ['2' => '2', '4' => '4', '6' => '6'];

    public const FUELS = ['Diesel' => 'Diesel', 'CNG' => 'CNG'];

    public const BASES = ['On Wheel' => 'On Wheel', 'Fixed' => 'Fixed'];

    public const PAYMENT_MODES = ['cash' => 'Cash', 'credit' => 'Credit', 'online' => 'Online', 'advance' => 'Advance'];

    /** CI3's two approval filters, and the two waiting ones. */
    public const APPROVALS = ['inspector' => 'Approved by inspector', 'maintenance' => 'Approved by maintenance',
        'waiting_inspector' => 'Waiting for the inspector', 'waiting_maintenance' => 'Waiting for maintenance', 'rejected' => 'Rejected by maintenance'];

    /**
     * CI3 get_generators: active generators with their kVA, manufacturer, academy and zone (CI3's inner joins: one
     * missing hides it), in table order; filters kVA, manufacturer, fuel.
     *
     * @param  list<int>|null  $academies
     */
    public function generators(?array $academies, ?int $kva = null, ?int $manufacturer = null, ?string $fuel = null): Builder
    {
        return DB::table('generators as g')->where('g.status', 1)
            ->whereExists(fn ($q) => $q->from('generator_kva as k')->whereColumn('k.id', 'g.kva_id'))
            ->whereExists(fn ($q) => $q->from('generator_manufacturers as m')->whereColumn('m.id', 'g.manufacturer_id'))
            ->whereExists(fn ($q) => $q->from('academy as a')->whereColumn('a.academy_id', 'g.academy_id'))
            ->whereExists(fn ($q) => $q->from('zones as z')->whereColumn('z.id', 'g.zone_id'))
            ->when($academies !== null, fn ($q) => $q->whereIn('g.academy_id', $academies))
            ->when($kva !== null, fn ($q) => $q->where('g.kva_id', $kva))
            ->when($manufacturer !== null, fn ($q) => $q->where('g.manufacturer_id', $manufacturer))
            ->when($fuel !== null && $fuel !== '', fn ($q) => $q->where('g.fuel_type', $fuel))
            ->select('g.*')->orderBy('g.id');
    }

    /** @param list<int>|null $academies */
    public function findGenerator(int $id, ?array $academies): ?object
    {
        return DB::table('generators')->where('id', $id)->where('status', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))->first();
    }

    /**
     * @param  iterable<object>  $rows
     * @return array<int, array{zone: string, academy: string, kva: string, manufacturer: string}>
     */
    public function describeGenerators(iterable $rows): array
    {
        $rows = collect($rows);
        $zones = $this->zoneNames($rows->pluck('zone_id'));
        $academies = $this->academyNames($rows->pluck('academy_id'));
        $kvas = DB::table('generator_kva')->whereIn('id', self::ids($rows, 'kva_id'))->pluck('kva', 'id');
        $makers = DB::table('generator_manufacturers')->whereIn('id', self::ids($rows, 'manufacturer_id'))->pluck('name', 'id');

        return $rows->mapWithKeys(fn ($g) => [(int) $g->id => [
            'zone' => $zones[(int) $g->zone_id] ?? 'NA', 'academy' => $academies[(int) $g->academy_id] ?? 'NA',
            'kva' => (string) ($kvas[$g->kva_id] ?? ''), 'manufacturer' => (string) ($makers[$g->manufacturer_id] ?? ''),
        ]])->all();
    }

    /**
     * CI3 generator_bill_listing: active bills (CI3 also listed deleted ones) of the user's academies, newest first;
     * filters month or year (bill date; CI3 needed both), academy, approval. The CSV and report use the same filter.
     *
     * @param  list<int>|null  $academies
     */
    public function bills(?array $academies, ?int $year = null, ?int $month = null, ?int $academy = null, ?string $approval = null, ?int $generator = null): Builder
    {
        return DB::table('generator_bill as b')->where('b.status', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('b.academy_id', $academies))
            ->when($year !== null && $month !== null, fn ($q) => $q->whereBetween('b.bill_date', [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-31', $year, $month)]))
            ->when($year !== null && $month === null, fn ($q) => $q->whereBetween('b.bill_date', [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]))
            ->when($academy !== null, fn ($q) => $q->where('b.academy_id', $academy))
            ->when($generator !== null, fn ($q) => $q->where('b.generator_id', $generator))
            ->when($approval !== null, fn ($q) => match ($approval) {
                'inspector' => $q->where('b.approved_by_inspactor', 1),
                'maintenance' => $q->where('b.approved_by_maintenance', 1),
                'waiting_inspector' => $q->where('b.approved_by_inspactor', '!=', 1)->where('b.approved_by_maintenance', 0),
                'waiting_maintenance' => $q->where('b.approved_by_inspactor', 1)->where('b.approved_by_maintenance', 0),
                'rejected' => $q->where('b.approved_by_maintenance', 2),
                default => $q,
            })
            ->select('b.*')->orderByDesc('b.created_at')->orderByDesc('b.id');
    }

    /** @param list<int>|null $academies */
    public function findBill(int $id, ?array $academies): ?object
    {
        return DB::table('generator_bill')->where('id', $id)->where('status', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))->first();
    }

    /**
     * Names for bills: generator engine number, work type, sub work type, agency.
     *
     * @param  iterable<object>  $rows
     * @return array<int, array{engine: string, work: string, subWork: string, agency: string}>
     */
    public function describeBills(iterable $rows): array
    {
        $rows = collect($rows);
        $engines = DB::table('generators')->whereIn('id', self::ids($rows, 'generator_id'))->pluck('engine_no', 'id');
        $works = DB::table('work_type')->whereIn('work_type_id', self::ids($rows, 'work_type_id'))->pluck('work_type', 'work_type_id');
        $subs = DB::table('sub_work_type')->whereIn('sub_work_type_id', self::ids($rows, 'sub_work_type_id'))->pluck('sub_work_type', 'sub_work_type_id');
        $agencies = DB::table('agency')->whereIn('agency_id', self::ids($rows, 'agency_id'))->pluck('agency_name', 'agency_id');

        return $rows->mapWithKeys(fn ($b) => [(int) $b->id => [
            'engine' => (string) ($engines[$b->generator_id] ?? 'NA'), 'work' => (string) ($works[$b->work_type_id] ?? 'NA'),
            'subWork' => (string) ($subs[$b->sub_work_type_id] ?? ''), 'agency' => (string) ($agencies[$b->agency_id] ?? 'NA'),
        ]])->all();
    }

    /**
     * A bill's material lines in entry order.
     *
     * @return list<array{id: int, material_type_id: int, material_unit_id: int, material_id: int, type: string, unit: string, material: string, quantity: float, rate: float, amount: float, remarks: string}>
     */
    public function lines(int $billId): array
    {
        return DB::table('generator_bill_material as l')
            ->leftJoin('material_type as t', 't.material_type_id', '=', 'l.material_type_id')
            ->leftJoin('material_unit as u', 'u.material_unit_id', '=', 'l.material_unit_id')
            ->leftJoin('material as m', 'm.material_id', '=', 'l.material_id')
            ->where('l.generator_bill_id', $billId)->orderBy('l.id')
            ->get(['l.*', 't.material_type', 'u.material_unit', 'm.material_name'])
            ->map(fn ($l) => ['id' => (int) $l->id, 'material_type_id' => (int) $l->material_type_id, 'material_unit_id' => (int) $l->material_unit_id,
                'material_id' => (int) $l->material_id, 'type' => (string) ($l->material_type ?? 'NA'), 'unit' => (string) ($l->material_unit ?? 'NA'),
                'material' => (string) ($l->material_name ?? 'NA'), 'quantity' => (float) $l->quantity, 'rate' => (float) $l->rate, 'amount' => (float) $l->amount,
                'remarks' => (string) $l->remarks])->all();
    }

    /**
     * GN4: a generator's active bills of the user's academies (newest first; a moved generator's old bills keep their
     * academy), its spend in the financial year now (April to March, by bill date) and its meter readings by bill date.
     *
     * @param  list<int>|null  $academies
     * @return array{bills: list<int>, spend: float, readings: list<array{date: string, reading: int}>}
     */
    public function generatorFigures(int $generator, ?array $academies): array
    {
        $bills = $this->bills($academies, generator: $generator)->get();
        $start = now()->month >= 4 ? now()->copy()->setDate(now()->year, 4, 1) : now()->copy()->setDate(now()->year - 1, 4, 1);
        $from = $start->toDateString();
        $to = $start->copy()->addYear()->subDay()->toDateString();

        return [
            'bills' => $bills->pluck('id')->map(fn ($v) => (int) $v)->all(),
            'spend' => round((float) $bills->filter(fn ($b) => $b->bill_date >= $from && $b->bill_date <= $to)->sum(fn ($b) => (float) $b->total_amount), 2),
            'readings' => $bills->filter(fn ($b) => (int) $b->meter_reading > 0 && $b->bill_date)->sortBy('bill_date')->values()
                ->map(fn ($b) => ['date' => Carbon::parse($b->bill_date)->format('d-m-Y'), 'reading' => (int) $b->meter_reading])->all(),
        ];
    }

    /**
     * CI3 csv_download: one row per bill line (CI3's JOIN), active bills of the user's academies (CI3 had no academy
     * limit and listed deleted bills), the list's filters (bill date, academy, approval; CI3 filtered on the year and
     * month columns and read the approval from POST on a GET download, so never applied it). Its "Amount" is the bill's
     * total, as CI3.
     *
     * @param  list<int>|null  $academies
     * @return list<list<string>>
     */
    public function csvRows(?array $academies, ?int $year, ?int $month, ?int $academy, ?string $approval): array
    {
        $rows = $this->exportBills($academies, $year, $month, $academy, $approval)
            ->join('generator_bill_material as bm', 'bm.generator_bill_id', '=', 'b.id')
            ->addSelect('bm.quantity', 'bm.rate')->reorder()->orderBy('b.id')->orderBy('bm.id')->get();

        return $this->exportCells($rows, fn ($r, $c) => [$c['zone'], $c['academy'], $c['work'], (string) $r->bill_date, (string) $r->bill_number,
            (string) $r->quantity, (string) $r->rate, number_format((float) $r->total_amount, 2), $c['engine'], $c['average'], $c['type'], $c['fuel'],
            $c['agency'], $c['account'], $c['bank'], $c['branch'], $c['ifsc'], (int) $r->approved_by_inspactor === 1 ? 'Approved' : 'Not Approved',
            (string) $r->ins_app_dates, (int) $r->approved_by_maintenance === 1 ? 'Approved' : 'Not Approved', (string) $r->created_at]);
    }

    public const REPORT_HEADERS = ['SRNO', 'Zone', 'Academy', 'Type of Work', 'Bill Date', 'Bill Number', 'Amount', 'Generator Number', 'Agency',
        'Account Number', 'Bank', 'Branch', 'IFSC Code', 'Added Date', 'Approved by Inspector', 'Approved by Maintenance'];

    /**
     * CI3 pdf_download: one row per bill, the same filters as the CSV.
     *
     * @param  list<int>|null  $academies
     * @return list<list<string>>
     */
    public function reportRows(?array $academies, ?int $year, ?int $month, ?int $academy, ?string $approval): array
    {
        $rows = $this->exportBills($academies, $year, $month, $academy, $approval)->reorder()->orderBy('b.id')->get();

        return $this->exportCells($rows, fn ($r, $c) => [$c['zone'], $c['academy'], $c['work'], (string) $r->bill_date, (string) $r->bill_number,
            number_format((float) $r->total_amount, 2), $c['engine'], $c['agency'], $c['account'], $c['bank'], $c['branch'], $c['ifsc'], (string) $r->created_at,
            (int) $r->approved_by_inspactor === 1 ? 'Approved' : 'Not Approved',
            match ((int) $r->approved_by_maintenance) { 1 => 'Approved', 2 => 'Rejected', default => 'Not Approved' }]);
    }

    /** The list's own filter (bill date), so an export matches the list it came from. @param list<int>|null $academies */
    private function exportBills(?array $academies, ?int $year, ?int $month, ?int $academy, ?string $approval): Builder
    {
        return $this->bills($academies, $year, $year !== null ? $month : null, $academy, $approval);
    }

    /**
     * The looked-up cells CI3 printed for each bill: zone (CI3 read the "zone" table by the bill's zone_id), academy,
     * work type, generator, agency with its bank (the bank's name by its alias; the account with CI3's apostrophe).
     *
     * @param  Collection<int, object>  $rows
     * @param  callable(object, array<string, string>): list<string>  $cells
     * @return list<list<string>>
     */
    private function exportCells(Collection $rows, callable $cells): array
    {
        $zones = DB::table('zone')->whereIn('zone_id', self::ids($rows, 'zone_id'))->orderBy('id')->get(['zone_id', 'zone'])->unique('zone_id')->pluck('zone', 'zone_id'); // CI3's CSV: first row
        $academies = DB::table('academy')->whereIn('academy_id', self::ids($rows, 'academy_id'))->orderBy('id')->get(['academy_id', 'academy'])->unique('academy_id')->pluck('academy', 'academy_id');
        $works = DB::table('work_type')->whereIn('work_type_id', self::ids($rows, 'work_type_id'))->pluck('work_type', 'work_type_id');
        $gens = DB::table('generators')->whereIn('id', self::ids($rows, 'generator_id'))->get(['id', 'engine_no', 'generator_type', 'fuel_type', 'average'])->keyBy('id');
        $agencies = DB::table('agency')->whereIn('agency_id', self::ids($rows, 'agency_id'))
            ->get(['agency_id', 'agency_name', 'account_number', 'bank_name', 'branch_name', 'ifsc_code'])->keyBy('agency_id');
        $banks = DB::table('banks')->whereIn('bank_alias_name', $agencies->pluck('bank_name')->filter()->unique()->values()->all())->pluck('bank_name', 'bank_alias_name');

        return $rows->map(function ($r) use ($cells, $zones, $academies, $works, $gens, $agencies, $banks) {
            $g = $gens[$r->generator_id] ?? null;
            $a = $agencies[$r->agency_id] ?? null;

            return $cells($r, [
                'zone' => (string) ($zones[$r->zone_id] ?? 'NA'), 'academy' => (string) ($academies[$r->academy_id] ?? 'NA'),
                'work' => (string) ($works[$r->work_type_id] ?? 'NA'),
                'engine' => $g ? (string) $g->engine_no : 'NA', 'average' => $g ? (string) $g->average : '', 'type' => $g ? (string) $g->generator_type : 'NA',
                'fuel' => $g ? (string) $g->fuel_type : '',
                'agency' => $a ? (string) $a->agency_name : 'NA', 'account' => $a ? "'".$a->account_number : 'NA',
                'bank' => $a ? (string) ($banks[$a->bank_name] ?? 'NA') : 'NA', 'branch' => $a ? (string) $a->branch_name : 'NA', 'ifsc' => $a ? (string) $a->ifsc_code : 'NA',
            ]);
        })->all();
    }

    /** @return array<int, string> the user's active generators: engine number · academy @param list<int>|null $academies */
    public function generatorChoices(?array $academies): array
    {
        $rows = $this->generators($academies)->get(['g.id', 'g.engine_no', 'g.academy_id']);
        $names = $this->academyNames($rows->pluck('academy_id'));

        return $rows->mapWithKeys(fn ($g) => [(int) $g->id => trim((string) $g->engine_no).' · '.($names[(int) $g->academy_id] ?? 'NA')])->all();
    }

    /** @return array<int, string> */
    public function kvaChoices(): array
    {
        return DB::table('generator_kva')->where('status', 1)->orderByRaw('CAST(kva AS DECIMAL(10,2))')->pluck('kva', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
    }

    /** @return array<int, string> */
    public function makerChoices(): array
    {
        return DB::table('generator_manufacturers')->where('status', 1)->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
    }

    /** @return array<int, string> every work type, as CI3's form (it had no status filter) */
    public function workTypeChoices(): array
    {
        return DB::table('work_type')->orderBy('work_type')->pluck('work_type', 'work_type_id')->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> */
    public function subWorkTypeChoices(int $workType): array
    {
        return DB::table('sub_work_type')->where('work_type_id', $workType)->orderBy('sub_work_type')->pluck('sub_work_type', 'sub_work_type_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> active agencies (CI3: status 1) */
    public function agencyChoices(): array
    {
        return DB::table('agency')->where('status', 1)->orderBy('agency_name')->pluck('agency_name', 'agency_id')->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, array{name: string, type: int, unit: int, label: string}> active materials with their type and unit */
    public function materialChoices(): array
    {
        return DB::table('material as m')->leftJoin('material_type as t', 't.material_type_id', '=', 'm.material_type_id')
            ->leftJoin('material_unit as u', 'u.material_unit_id', '=', 'm.material_unit_id')->where('m.status', 1)->orderBy('m.material_name')
            ->get(['m.material_id', 'm.material_name', 'm.material_type_id', 'm.material_unit_id', 't.material_type', 'u.material_unit'])
            ->mapWithKeys(fn ($m) => [(int) $m->material_id => ['name' => trim((string) $m->material_name), 'type' => (int) $m->material_type_id, 'unit' => (int) $m->material_unit_id,
                'label' => trim((string) $m->material_name).' ('.trim((string) ($m->material_unit ?? '')).')']])->all();
    }

    /** @return array<int, string> active academies (the user's only), one per academy_id @param list<int>|null $academies */
    public function academyChoices(?array $academies): array
    {
        return DB::table('academy')->where('status', 1)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->orderBy('academy')->orderBy('id')->get(['academy_id', 'academy'])->unique('academy_id')
            ->mapWithKeys(fn ($a) => [(int) $a->academy_id => trim((string) $a->academy)])->all();
    }

    /** @return array<int, string> zone_id => name from the "zone" table, the active row first, then the lowest id (CI3 ApiModel::getZoneById) */
    public function zoneNames(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        return $ids === [] ? [] : DB::table('zone')->whereIn('zone_id', $ids)->orderByDesc('status')->orderBy('id')->get(['zone_id', 'zone'])
            ->unique('zone_id')->mapWithKeys(fn ($z) => [(int) $z->zone_id => (string) $z->zone])->all();
    }

    /** @return array<int, string> CI3 getZoneList: active zones of the "zone" table, one per zone_id, by name */
    public function zoneChoices(): array
    {
        return DB::table('zone')->where('status', 1)->orderBy('zone')->orderBy('id')->get(['zone_id', 'zone'])->unique('zone_id')
            ->mapWithKeys(fn ($z) => [(int) $z->zone_id => trim((string) $z->zone)])->all();
    }

    /** @return array<int, string> id => name, the active row first, then the lowest id (CI3 ApiModel::getAcademyById) */
    public function academyNames(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        return $ids === [] ? [] : DB::table('academy')->whereIn('academy_id', $ids)->orderByRaw('status = 1 DESC')->orderBy('id')->get(['academy_id', 'academy'])
            ->unique('academy_id')->mapWithKeys(fn ($a) => [(int) $a->academy_id => (string) $a->academy])->all();
    }

    /** @return list<int> */
    private static function ids(Collection $rows, string $key): array
    {
        return $rows->pluck($key)->map(fn ($v) => (int) $v)->filter()->unique()->values()->all();
    }
}
