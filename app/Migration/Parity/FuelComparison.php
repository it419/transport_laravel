<?php

namespace App\Migration\Parity;

use App\Queries\Fuel\FuelQuery;
use Illuminate\Support\Facades\DB;

/**
 * Fuel Management against CI3's own SQL (as an admin, so without the staff limit): Petrolstation::petrolstation_listing
 * and issue_fuel_listing (all, receive, issue). Entries of a station that no longer exists are not compared: Laravel
 * lists entries through their station (FM2).
 */
final class FuelComparison implements Comparison
{
    public function __construct(private readonly FuelQuery $query) {}

    public function name(): string
    {
        return 'fuel';
    }

    public function notes(): array
    {
        return ['Known difference: rows entered at the same moment are listed newest id first in Laravel; CI3 leaves their order to MySQL (compared by day).'];
    }

    public function run(): array
    {
        $pairs = fn (iterable $rows, string $id) => collect($rows)->map(fn ($r) => [(int) $r->{$id}, substr((string) $r->added_date, 0, 10)])->all();

        $legacy = $pairs(DB::select('SELECT station_id, added_date FROM petrol_station WHERE status=1 ORDER BY added_date DESC'), 'station_id');
        $laravel = $pairs($this->query->stations(null, null)->get(), 'station_id');
        $cases = [['case' => 'stations', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => DayOrder::same($legacy, $laravel)]];

        foreach (['entries: all' => '', 'entries: receive' => '1', 'entries: issue' => '2'] as $label => $type) {
            // safe-sql: the variable only adds the fixed "AND f.issue_type = ?"; the value is bound.
            $legacy = $pairs(DB::select('SELECT f.issue_id, f.added_date FROM issue_fuel f JOIN petrol_station ps ON ps.station_id = f.station_id WHERE f.status=1'
                .($type !== '' ? ' AND f.issue_type = ?' : '').' ORDER BY f.added_date DESC', $type !== '' ? [$type] : []), 'issue_id');
            $laravel = $pairs($this->query->entries(null, $type, null, null, null, '')->get(), 'issue_id');
            $cases[] = ['case' => $label, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => DayOrder::same($legacy, $laravel)];
        }

        return $cases;
    }
}
