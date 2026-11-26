<?php

namespace App\Migration\Parity;

use App\Queries\Software\SoftwareQuery;
use App\Services\Software\AcademyDevices;
use App\Services\Software\ShiftTimingStore;
use Illuminate\Support\Facades\DB;

/**
 * CI3 Software::roles_listing / banks_listing / broker_listing vs SoftwareQuery (same rows, same order; ties grouped),
 * CI3 get_shift_timings vs ShiftTimingStore::times for each role that has timings (same academies, same times), and
 * the academies whose devices are set here (academy_code) vs AcademyDevices.
 */
final class SoftwareComparison implements Comparison
{
    public function __construct(
        private readonly SoftwareQuery $query,
        private readonly ShiftTimingStore $shifts,
        private readonly AcademyDevices $devices,
    ) {
    }

    public function name(): string
    {
        return 'software';
    }

    public function notes(): array
    {
        return [
            'Known difference: CI3 get_shift_timings joins academy, so an academy with two rows comes back twice; Laravel lists it once (compared as a set).',
            'Known difference: CI3 Academy Devices lists each duplicate academy row; Laravel lists each academy once.',
        ];
    }

    public function run(): array
    {
        $cases = [];

        // The CI3 listing SQL exactly, without the search.
        $legacy = array_map(fn ($r) => [(int) $r->id, (string) $r->added_date], DB::select('SELECT id, added_date FROM roles WHERE status=1 ORDER BY added_date DESC'));
        $laravel = $this->query->roles()->get()->map(fn ($r) => [(int) $r->id, (string) $r->added_date])->all();
        $cases[] = ['case' => 'roles', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => DayOrder::same($legacy, $laravel)];

        $legacy = array_map(fn ($r) => [(int) $r->id, (string) $r->bank_name], DB::select('SELECT id, bank_name FROM banks WHERE 1=1 ORDER BY bank_name ASC'));
        $laravel = $this->query->banks()->get()->map(fn ($r) => [(int) $r->id, (string) $r->bank_name])->all();
        $cases[] = ['case' => 'banks', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => DayOrder::same($legacy, $laravel)];

        $legacy = array_map(fn ($r) => [(int) $r->broker_id, (string) $r->added_date], DB::select('SELECT broker_id, added_date FROM brokers WHERE status=1 ORDER BY added_date DESC'));
        $laravel = $this->query->brokers()->get()->map(fn ($r) => [(int) $r->broker_id, (string) $r->added_date])->all();
        $cases[] = ['case' => 'brokers', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => DayOrder::same($legacy, $laravel)];

        $academies = array_flip(DB::table('academy')->distinct()->pluck('academy_id')->map(fn ($id) => (int) $id)->all());
        foreach (DB::table('shift_timing')->where('status', 1)->distinct()->orderBy('role_id')->pluck('role_id') as $roleId) {
            $legacy = [];
            foreach (DB::select('SELECT st.*, a.academy FROM shift_timing st JOIN academy a ON st.academy_id = a.academy_id WHERE st.role_id = ? AND st.status = 1', [(int) $roleId]) as $row) {
                $legacy[(int) $row->academy_id] ??= [substr((string) $row->in_time, 0, 5), substr((string) $row->out_time, 0, 5)];
            }
            // the page lists only academies that exist, as CI3's join does
            $laravel = array_map(fn (array $t) => [$t['in'], $t['out']], array_intersect_key($this->shifts->times((int) $roleId), $academies));
            ksort($legacy);
            ksort($laravel);
            $cases[] = ['case' => 'shift timings of role '.$roleId, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];
        }

        $legacy = array_map('intval', DB::table('academy')->where('status', 1)->whereNotNull('academy_code')->where('academy_code', '<>', '')
            ->distinct()->orderBy('academy_id')->pluck('academy_id')->all());
        $legacy = array_values(array_filter($legacy, fn (int $id) => $this->devices->parseIds(DB::table('academy')->where('academy_id', $id)->where('status', 1)->orderBy('id')->value('academy_code')) !== []));
        $laravel = array_column(array_filter($this->devices->academies(), fn (array $a) => $a['source'] === 'code'), 'id');
        sort($laravel);
        $cases[] = ['case' => 'academies with devices set here', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
