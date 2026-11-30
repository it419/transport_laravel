<?php

namespace App\Http\Controllers\Stoppages;

use App\Livewire\Stoppages\StoppageAccess;
use App\Queries\Stoppages\RouteStopsQuery;
use App\Queries\Stoppages\StoppageQuery;
use App\Services\Stoppages\RouteLine;
use App\Support\CsvCell;
use Illuminate\Http\Request;

/**
 * CI3 Route::csv_download (the stoppage list's columns and filters, the user's academies, formula-safe) and a vehicle's
 * route as CI3's stoppage_pdf listed it, as a print-ready page (RM3: no PDF library is installed) and a CSV.
 */
class StoppageFiles
{
    public const CSV_HEADERS = ['SRNO', 'Academy', 'State', 'District', 'Block', 'Village', 'Stoppage', 'Lat/Lang', 'Distance from Academy', 'Added Date'];

    public const ROUTE_HEADERS = ['SRNO', 'Academy', 'Vehicle', 'State', 'District', 'Block', 'Village', 'Stoppage', 'Latitude', 'Longitude', 'Distance from Academy'];

    public function csv(Request $request, StoppageQuery $query)
    {
        StoppageAccess::authorize('stoppage');
        $academies = StoppageAccess::academies();
        $int = fn (string $key) => is_string($request->query($key)) && ctype_digit($request->query($key)) ? (int) $request->query($key) : null;
        $academy = $int('academy');
        $f = ['academy' => $academy !== null && isset($query->academyChoices($academies)[$academy]) ? $academy : null, 'state' => $int('state'),
            'district' => $int('district'), 'block' => $int('block'), 'village' => $int('village'),
            'search' => is_string($request->query('search')) ? mb_substr($request->query('search'), 0, 100) : ''];

        return $this->download('stoppages', self::CSV_HEADERS, array_map('array_values', $query->csvRows($academies, $f)));
    }

    public function printRoute(int $vehicle, RouteStopsQuery $query, StoppageQuery $stoppages, RouteLine $line)
    {
        [$v, $stops] = $this->route($vehicle, $query);

        return view('stoppages.print-route', ['vehicle' => $v, 'stops' => $stops,
            'route' => $line->build($stoppages->academyPoint((int) $v->academy_id), $stops, maxFetch: 0)]); // R1: no Google call from a GET
    }

    public function routeCsv(int $vehicle, RouteStopsQuery $query)
    {
        [$v, $stops] = $this->route($vehicle, $query);

        return $this->download('route-'.preg_replace('/[^A-Za-z0-9-]/', '', (string) $v->rc_number), self::ROUTE_HEADERS, array_map(fn ($s) => [
            $s->academy ?? 'NA', $v->rc_number, $s->state_name ?? '', $s->district_name ?? '', $s->block_name ?? '', $s->village_name ?? '', $s->stoppage_name,
            $s->latitude, $s->longitude, $s->distance_from_academy,
        ], $stops));
    }

    /** @return array{0: object, 1: list<object>} */
    private function route(int $vehicle, RouteStopsQuery $query): array
    {
        StoppageAccess::authorize('assignstoppage');
        $v = $query->vehicle($vehicle, StoppageAccess::academies()) ?? abort(404);

        return [$v, $query->stops($vehicle)];
    }

    /** @param list<list<mixed>> $rows */
    private function download(string $name, array $headers, array $rows)
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, $headers);
            foreach ($rows as $i => $row) {
                fputcsv($out, [$i + 1, ...array_map(fn ($cell) => CsvCell::safe((string) $cell), $row)]);
            }
            fclose($out);
        }, $name.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
