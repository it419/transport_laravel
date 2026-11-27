<?php

namespace App\Migration\Parity;

use App\Queries\Seats\SeatQuery;
use App\Services\Seats\VehicleMaximums;
use Illuminate\Support\Facades\DB;

/**
 * Seat Control (CI3 Vehicleseatcontrol::*_seat_control_listing, Ajax getVehicleDetails) against SeatQuery and
 * VehicleMaximums, CI3's SQL run as written (values bound), as an admin sees it: the limit lists of the three kinds, per
 * academy, and the per-vehicle maximum drivers / conductors. The count pages are not compared: they show real counts
 * by design (SC1), where CI3 showed its stored count tables.
 */
final class SeatsComparison implements Comparison
{
    public function __construct(private readonly SeatQuery $query, private readonly VehicleMaximums $maximums) {}

    public function name(): string
    {
        return 'seats';
    }

    public function notes(): array
    {
        return [
            'Lists are compared as sets of rows with their limits: CI3 orders by the added time only.',
            'Count pages are not compared: they show real counts (SC1); CI3 showed its stored count tables.',
        ];
    }

    public function run(): array
    {
        $cases = [];
        foreach (SeatQuery::KINDS as $kind => $k) {
            $shape = function ($r) use ($k) {
                $cells = [(int) $r->{$k['key']}, (int) $r->zone_id, (int) $r->academy_id];
                foreach (array_keys($k['fields']) as $field) {
                    $cells[] = (int) $r->{$field};
                }

                return implode('|', $cells);
            };
            // safe-sql: the table name is one of SeatQuery::KINDS' fixed names, never input
            $legacy = collect(DB::select('SELECT * FROM '.$k['table'].' WHERE 1=1 '))->map($shape)->sort()->values()->all();
            $laravel = $this->query->limits($kind, null)->get()->map($shape)->sort()->values()->all();
            $cases[] = ['case' => $kind.' limits', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];
        }

        $vehicles = DB::table('vehicle_driver_max_count')->orderByDesc('id')->limit(150)->pluck('vehicle_id')
            ->merge(DB::table('vehicle_conductor_max_count')->orderByDesc('id')->limit(150)->pluck('vehicle_id'))
            ->merge(DB::table('vehicle')->where('status', 1)->orderByDesc('vehicle_id')->limit(50)->pluck('vehicle_id'))->map(fn ($v) => (int) $v)->unique()->values();
        $legacy = $vehicles->map(function ($v) {
            $d = DB::select('SELECT max_driver_allowed FROM vehicle_driver_max_count WHERE vehicle_id = ?', [$v]);
            $c = DB::select('SELECT max_conductor_allowed FROM vehicle_conductor_max_count WHERE vehicle_id = ?', [$v]);
            if ($d === [] && $c === []) {
                return $v.'|4|4';
            }

            return $v.'|'.(($d[0]->max_driver_allowed ?? null) ?: 4).'|'.(($c[0]->max_conductor_allowed ?? null) ?: 4);
        })->all();
        $laravel = $vehicles->map(fn ($v) => $v.'|'.implode('|', $this->maximums->of($v)))->all();
        $cases[] = ['case' => 'per-vehicle maximums ('.$vehicles->count().' vehicles)', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
