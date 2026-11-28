<?php

namespace App\Http\Controllers\Conductor;

use App\Livewire\Conductor\ConductorAccess;
use App\Queries\Conductor\ConductorQuery;
use App\Services\Continue\ContinueRequests;
use App\Support\CsvCell;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;

/**
 * CI3 download_conductor (its columns, every conductor of the user's academies, the list's academy and approval
 * filters; formula-safe) and a conductor's documents (CI3's conductor/* folders, which CI3 linked as public files),
 * within the user's academies.
 */
class ConductorFiles
{
    public const CSV_HEADERS = ['Sr No', 'Zone Name', 'Academy Name', 'Conductor Adhaar Number', 'Conductor Name', 'Conductor Father Name', 'Conductor Age',
        'Conductor Mobile Number', 'Conductor Address', 'Conductor Approval Status'];

    public function csv(Request $request, ConductorQuery $query)
    {
        ConductorAccess::authorize('download_conductor');
        $academies = ConductorAccess::academies();
        $choices = $query->academyChoices($academies);
        $academy = is_string($request->query('academy')) && ctype_digit($request->query('academy')) && isset($choices[(int) $request->query('academy')])
            ? (int) $request->query('academy') : null;
        $approval = in_array($request->query('approval'), ['0', '1'], true) ? (int) $request->query('approval') : null;
        $rows = $query->csvRows($academies, ['academy' => $academy, 'approval' => $approval]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::CSV_HEADERS);
            foreach ($rows as $i => $row) {
                fputcsv($out, [$i + 1, ...array_map(fn ($cell) => CsvCell::safe($cell), array_values($row))]);
            }
            fclose($out);
        }, 'conductors-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function document(int $conductor, string $kind, ConductorQuery $query, LegacyUploads $uploads)
    {
        ConductorAccess::authorize('view_conductor');
        $doc = ContinueRequests::TYPES['conductor']['documents'][$kind] ?? abort(404);
        $c = $query->find($conductor, ConductorAccess::academies()) ?? abort(404);

        return $uploads->response($doc[1], basename((string) $c->{$kind}), $c->conductor_name.' '.strtolower($doc[0])) ?? abort(404);
    }
}
