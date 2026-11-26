<?php

namespace App\Migration\Parity;

use App\Queries\Logs\LogQuery;
use Illuminate\Support\Facades\DB;

/**
 * CI3 Log::list_vehicle_log, list_staff_log, list_stoppage_log and list_vehicle_discontinue_log vs LogQuery: the same
 * rows, newest first, and the same names. CI3's base SQL is run as written; the names CI3 looked up one query per row
 * are looked up the same way here, from maps of the same tables.
 */
final class LogsComparison implements Comparison
{
    public function __construct(private readonly LogQuery $logs) {}

    public function name(): string
    {
        return 'logs';
    }

    public function notes(): array
    {
        return ['Rows with the same date are compared as a set (CI3 orders by date only). Names are compared ignoring spacing and capitals (display only); Laravel adds the employee id when there is one.'];
    }

    public function run(): array
    {
        $staff = DB::table('staff')->get(['staff_id', 'first_name', 'last_name', 'employee_id'])->keyBy('staff_id');
        $staffName = fn ($id) => isset($staff[$id]) ? mb_strtolower(trim(trim((string) $staff[$id]->first_name).' '.trim((string) $staff[$id]->last_name))) : null;
        $drivers = DB::table('driver')->pluck('name', 'driver_id');
        $conductors = DB::table('conductor')->pluck('conductor_name', 'conductor_id');
        $results = [];
        $academyRows = [[], collect()];

        // Vehicle log, each type CI3 offers: same rows; for drivers and conductors, the same person.
        foreach ([1, 2, 3, 4, 5, 6] as $type) {
            $legacy = DB::select('SELECT * FROM vehicle_academy WHERE 1=1 AND logtype = ? ORDER BY added_date DESC', [$type]);
            $list = $this->logs->vehicleLog(null, $type)->get()->map(fn ($r) => LogQuery::shapeVehicle($r));
            $ours = $list->keyBy('id');
            $same = self::sameRows($legacy, $list, 'vehicle_academy_id', 'added_date');
            if ($same && in_array($type, [2, 3], true)) {
                foreach ($legacy as $row) {
                    $id = $type === 2 ? $row->driver_id : $row->conductor_id;
                    $ci3 = (int) $row->vehicle_type === 1 ? $staffName($id) : mb_strtolower(trim((string) ($type === 2 ? ($drivers[$id] ?? '') : ($conductors[$id] ?? ''))));
                    $mine = $ours[$row->vehicle_academy_id]->value;
                    // Laravel appends " (<employee id>)" to staff names; take exactly that off (contract names may hold brackets).
                    $emp = (int) $row->vehicle_type === 1 && isset($staff[$id]) ? trim((string) $staff[$id]->employee_id) : '';
                    if ($mine !== null && $emp !== '' && str_ends_with($mine, ' ('.$emp.')')) {
                        $mine = substr($mine, 0, -strlen(' ('.$emp.')'));
                    }
                    // Spacing and capitals are display only (Laravel collapses spaces and title-cases names).
                    $norm = fn (?string $n) => $n === null || trim($n) === '' ? null : mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $n)));
                    if ($norm($ci3) !== $norm($mine)) {
                        $same = false;
                        break;
                    }
                }
            }
            $results[] = ['case' => 'vehicle log: '.LogQuery::VEHICLE_TYPES[$type], 'legacy' => count($legacy), 'laravel' => $list->count(), 'match' => $same];
            if ($type === 1) {
                $academyRows = [$legacy, $ours];
            }
        }

        foreach (array_keys(LogQuery::STAFF_TYPES) as $type) {
            $legacy = DB::select('SELECT * FROM staff_log WHERE 1=1 AND log_type = ? ORDER BY added_date DESC', [$type]);
            $list = $this->logs->staffLog(null, $type)->get();
            $results[] = ['case' => 'staff log: '.LogQuery::STAFF_TYPES[$type], 'legacy' => count($legacy), 'laravel' => $list->count(), 'match' => self::sameRows($legacy, $list, 'staff_log_id', 'added_date')];
        }

        $legacy = DB::select('SELECT * FROM stoppage_log WHERE 1=1 ORDER BY added_date DESC');
        $list = $this->logs->stoppageLog(null)->get();
        $results[] = ['case' => 'stoppage log', 'legacy' => count($legacy), 'laravel' => $list->count(), 'match' => self::sameRows($legacy, $list, 'stoppage_log_id', 'added_date')];

        // Names CI3 looked up per row: the academy of an academy change, and each stoppage.
        $norm = fn (?string $n) => $n === null || trim($n) === '' ? null : mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $n)));
        $academies = DB::table('academy')->orderBy('academy')->get(['academy_id', 'academy'])->unique('academy_id')->pluck('academy', 'academy_id');
        [$aLegacy, $aOurs] = $academyRows;
        $badAcademy = count(array_filter($aLegacy, fn ($r) => $norm($academies[$r->academy_id] ?? null) !== $norm($aOurs[$r->vehicle_academy_id]->value ?? null)));
        $results[] = ['case' => 'vehicle log: academy names', 'legacy' => count($aLegacy), 'laravel' => count($aLegacy) - $badAcademy, 'match' => $badAcademy === 0];
        $stoppages = DB::table('stoppage')->pluck('stoppage_name', 'stoppage_id');
        $oursById = $list->keyBy('id');
        $badStoppage = count(array_filter($legacy, fn ($r) => $norm($stoppages[$r->stoppage_id] ?? null) !== $norm($oursById[$r->stoppage_log_id]->stoppage_name ?? null)));
        $results[] = ['case' => 'stoppage names', 'legacy' => count($legacy), 'laravel' => count($legacy) - $badStoppage, 'match' => $badStoppage === 0];

        $legacy = DB::select("SELECT vd.vehicle_discontinued_id, vd.added_date FROM vehicle_discontinued vd
            LEFT JOIN vehicle v ON v.vehicle_id = vd.vehicle_id
            LEFT JOIN vehicle_unassign_log vul ON vul.vehicle_discontinued_id = vd.vehicle_discontinued_id
            WHERE vd.type = 'discontinue' ORDER BY vd.added_date DESC");
        $ours = $this->logs->discontinuedLog(null)->get();
        $results[] = ['case' => 'discontinued vehicles', 'legacy' => count($legacy), 'laravel' => $ours->count(),
            'match' => array_count_values(array_map(fn ($r) => (int) $r->vehicle_discontinued_id, $legacy)) == array_count_values($ours->pluck('id')->map(fn ($id) => (int) $id)->all())];

        return $results;
    }

    /**
     * The same row ids, each as often (a row listed twice is a difference), and the same order of dates (rows sharing a
     * date may come in any order).
     */
    private static function sameRows(array $legacy, $ours, string $key, string $date): bool
    {
        $a = array_count_values(array_map(fn ($r) => (int) $r->{$key}, $legacy));
        $b = array_count_values($ours->pluck('id')->map(fn ($id) => (int) $id)->all());
        ksort($a);
        ksort($b);
        if ($a !== $b) {
            return false;
        }

        return array_map(fn ($r) => (string) $r->{$date}, $legacy) === $ours->pluck($date)->map(fn ($d) => (string) $d)->all();
    }
}
