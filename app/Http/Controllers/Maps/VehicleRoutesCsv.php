<?php

namespace App\Http\Controllers\Maps;

use App\Livewire\Maps\VehicleMap;
use App\Services\Maps\StopDistances;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * All Vehicle Map as CSV (CI3 built it in the browser): CI3's columns, one row per student (a stop with none gets one
 * row without a student), the filters on screen, saved distances only (blank = not measured yet), formula-safe.
 */
class VehicleRoutesCsv
{
    public const HEADERS = ['Academy', 'Vehicle', 'Stop Name', 'Latitude', 'Longitude', 'Distance from Academy (KM)', 'Student Name', 'Admission No', 'ERP Distance'];

    public function __invoke(Request $request, StopDistances $distances)
    {
        Gate::authorize('menu', VehicleMap::SLUG);
        $int = fn (string $key) => is_string($request->query($key)) && ctype_digit($request->query($key)) ? (int) $request->query($key) : null;
        $distance = is_string($request->query('distance')) ? $request->query('distance') : '';
        $routes = VehicleMap::routes($int('academy'), $int('vehicle'), $distances, maxCalls: 0);

        return response()->streamDownload(function () use ($routes, $distance) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::HEADERS);
            foreach ($routes as $route) {
                foreach ($route['stops'] as $stop) {
                    if (! VehicleMap::inRange($stop['km'], $distance)) {
                        continue;
                    }
                    foreach ($stop['students'] ?: [null] as $student) {
                        fputcsv($out, array_map(CsvCell::safe(...), [
                            $route['academy'], $route['rc_number'], $stop['name'], $stop['lat'], $stop['lng'], $stop['km'],
                            $student['name'] ?? '', $student['admission_no'] ?? '', $student['distance'] ?? '',
                        ]));
                    }
                }
            }
            fclose($out);
        }, 'vehicle-routes-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
