<?php

namespace App\Migration\Parity;

use App\Queries\Battery\BatteryQuery;
use Illuminate\Support\Facades\DB;

/**
 * Battery Management (CI3 Battery: battery_listing, battery_csv_download, view_log_by_battery_id,
 * battery_change_performa_listing, battery_verification_listing) against BatteryQuery, CI3's SQL run as written
 * (values bound, the per-row name lookups done as CI3 does them), as an admin sees it.
 */
final class BatteryComparison implements Comparison
{
    public function __construct(private readonly BatteryQuery $query) {}

    public function name(): string
    {
        return 'battery';
    }

    public function notes(): array
    {
        return [
            'Lists are compared as sets of rows: CI3 orders by the added time only.',
            'The keyword search is compared with CI3\'s "odo LIKE … OR serial LIKE …" in brackets: as written, CI3\'s OR also let inactive batteries and other academies\' rows through (BT5).',
            'CSV: a vehicle without a battery reads "NA" for its added date (CI3 printed 01-01-1970).',
        ];
    }

    public function run(): array
    {
        $cases = [];
        $names = fn (string $table, string $key, string $col) => DB::table($table)->pluck($col, $key)->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
        $models = $names('battery_model', 'battery_model_id', 'battery_model');
        $makes = $names('battery_make', 'battery_make_id', 'battery_make');
        // CI3 battery_listing: SELECT academy FROM academy WHERE academy_id = … (the first row MySQL returns)
        $ci3Academy = [];
        $academyOf = function ($id) use (&$ci3Academy) {
            $id = (int) $id;

            return $ci3Academy[$id] ??= (DB::select('SELECT academy FROM academy WHERE academy_id = ?', [$id])[0]->academy ?? 'NA');
        };

        $shape = fn ($r, string $academy) => implode('|', [(int) $r->battery_id, $r->rc_number, $academy, $models[(int) $r->battery_model_id] ?? 'NA',
            $makes[(int) $r->battery_make_id] ?? 'NA', $r->odo_meter, $r->battery_serial_number, $r->purchase_date, BatteryQuery::approvalLabel($r->battery_approval_status)]);
        $listCase = function (string $case, string $where, array $bindings, array $filters) use ($shape, $academyOf) {
            // safe-sql: $where is one of the fixed CI3 conditions below; values are bound
            $legacy = collect(DB::select('SELECT b.*, v.* FROM battery AS b JOIN vehicle AS v ON b.vehicle_id = v.vehicle_id WHERE b.status = 1 '.$where, $bindings))
                ->map(fn ($r) => $shape($r, $academyOf($r->academy_id)))->sort()->values()->all();
            $laravel = $this->query->list(null, $filters)->get()->map(fn ($r) => $shape($r, $r->academy ?? 'NA'))->sort()->values()->all();

            return ['case' => $case, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];
        };

        $cases[] = $listCase('battery list', '', [], []);
        $model = (int) DB::table('battery')->where('status', 1)->groupBy('battery_model_id')->orderByRaw('COUNT(*) DESC')->value('battery_model_id');
        $make = (int) DB::table('battery')->where('status', 1)->groupBy('battery_make_id')->orderByRaw('COUNT(*) DESC')->value('battery_make_id');
        $cases[] = $listCase('list, commonest model', ' AND b.battery_model_id = ?', [$model], ['model' => $model]);
        $cases[] = $listCase('list, commonest make', ' AND b.battery_make_id = ?', [$make], ['make' => $make]);
        $cases[] = $listCase('list, keyword "12"', ' AND (b.odo_meter LIKE ? OR b.battery_serial_number LIKE ?)', ['%12%', '%12%'], ['search' => '12']);

        // CI3 battery_csv_download: every active trust vehicle LEFT JOIN its batteries
        $category = $names('category', 'id', 'category_name');
        $legacy = collect(DB::select('SELECT v.rc_number, v.academy_id, v.vehicle_sub_type, b.* FROM vehicle AS v LEFT JOIN battery AS b ON v.vehicle_id = b.vehicle_id WHERE 1=1 AND v.status = 1 AND v.vehicle_type = 1'))
            ->map(fn ($r) => implode('|', [
                $this->academyById($r->academy_id), $r->rc_number ?? 'NA', $category[(int) $r->vehicle_sub_type] ?? 'NA',
                $r->battery_model_id !== null ? ($models[(int) $r->battery_model_id] ?? 'NA') : 'NA', $r->battery_make_id !== null ? ($makes[(int) $r->battery_make_id] ?? 'NA') : 'NA',
                $r->odo_meter ?? 'NA', $r->battery_serial_number ?? 'NA', $r->purchase_date ?? 'NA',
                $r->added_date !== null ? date('d-m-Y', strtotime($r->added_date)) : 'NA', (int) $r->battery_approval_status === 1 ? 'Approved' : 'Not Approved',
            ]))->sort()->values()->all();
        $laravel = collect($this->query->csvRows(null, []))->map(fn ($r) => implode('|', $r))->sort()->values()->all();
        $cases[] = ['case' => 'CSV rows', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // CI3 view_log_by_battery_id, for every battery with a change
        $batteries = DB::table('battery_change_log')->distinct()->pluck('battery_id')->map(fn ($v) => (int) $v)->filter()->values();
        $legacy = $batteries->map(fn ($b) => $b.':'.collect(DB::select('SELECT * FROM battery_change_log WHERE battery_id = ? ORDER BY created_at DESC', [$b]))->pluck('id')->implode(','))->all();
        $laravel = $batteries->map(fn ($b) => $b.':'.$this->query->history($b)->pluck('id')->implode(','))->all();
        $cases[] = ['case' => 'change history ('.$batteries->count().' batteries)', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // CI3 battery_change_performa_listing
        $legacy = collect(DB::select('SELECT b.*, v.* FROM battery_change_log AS b JOIN vehicle AS v ON b.vehicle_id = v.vehicle_id WHERE 1=1'))
            ->map(fn ($r) => (int) $r->id.'|'.$r->rc_number.'|'.$r->battery_serial_number)->sort()->values()->all();
        $laravel = $this->query->changes(null)->get()->map(fn ($r) => (int) $r->id.'|'.$r->rc_number.'|'.$r->battery_serial_number)->sort()->values()->all();
        $cases[] = ['case' => 'changes list', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // CI3 battery_verification_listing (academy by "select * from academy WHERE academy_id = …")
        $legacy = collect(DB::select('SELECT t.*, v.* FROM battery_verification AS t LEFT JOIN vehicle AS v ON t.vehicle_id = v.vehicle_id WHERE 1=1'))
            ->map(fn ($r) => (int) $r->bv_id.'|'.($r->rc_number ?? '').'|'.($r->academy_id !== null ? $academyOf($r->academy_id) : 'NA').'|'.$r->battery_serial_number)->sort()->values()->all();
        $laravel = $this->query->verifications(null)->get()->map(fn ($r) => (int) $r->bv_id.'|'.($r->rc_number ?? '').'|'.($r->academy ?? 'NA').'|'.$r->battery_serial_number)->sort()->values()->all();
        $cases[] = ['case' => 'verification list', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }

    /** CI3 ApiModel::getAcademyById as the CSV used it: the active row first, then the lowest id; 'NA' when none. */
    private function academyById($id): string
    {
        if (empty($id)) {
            return 'NA';
        }

        return (string) (DB::table('academy')->where('academy_id', $id)->orderByRaw('status = 1 DESC')->orderBy('id')->value('academy') ?? 'NA');
    }
}
