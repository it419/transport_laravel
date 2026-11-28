<?php

namespace App\Http\Controllers\Driver;

use App\Livewire\Driver\DriverAccess;
use App\Queries\Driver\DriverQuery;
use App\Services\Continue\ContinueRequests;
use App\Support\CsvCell;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;

/**
 * CI3 download_driver (its columns, every driver of the user's academies, the list's academy and approval filters;
 * formula-safe), a driver's documents (CI3's driver/* folders, which CI3 linked as public files) and the licence
 * record's photo (base64 in the row, which CI3 put inline in every list row), within the user's academies.
 */
class DriverFiles
{
    public const CSV_HEADERS = ['Sr No', 'Zone Name', 'Academy Name', 'Adhaar Number', 'Driver Name', 'License Number', 'Father Name', 'DOB', 'Contact Number',
        'Address', 'Transport DOE', 'Vehicle Classes', 'Assigned Vehicle', 'Status'];

    public const PHOTO_TYPES = ['image/jpeg', 'image/png'];

    public function csv(Request $request, DriverQuery $query)
    {
        DriverAccess::authorize('download_driver');
        $academies = DriverAccess::academies();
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
        }, 'drivers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function document(int $driver, string $kind, DriverQuery $query, LegacyUploads $uploads)
    {
        DriverAccess::authorize('view_driver');
        $doc = ContinueRequests::TYPES['driver']['documents'][$kind] ?? abort(404);
        $d = $query->find($driver, DriverAccess::academies()) ?? abort(404);

        return $uploads->response($doc[1], basename((string) $d->{$kind}), $d->name.' '.strtolower($doc[0])) ?? abort(404);
    }

    /** The licence record's photo: served only when the bytes really are a JPEG or PNG. */
    public function photo(int $driver, DriverQuery $query)
    {
        DriverAccess::authorize('view_driver');
        $query->find($driver, DriverAccess::academies()) ?? abort(404);
        $bytes = base64_decode((string) $query->photo($driver), true);
        abort_if($bytes === false || $bytes === '', 404);
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        abort_unless(in_array($type, self::PHOTO_TYPES, true), 404);

        return response($bytes, 200, ['Content-Type' => $type, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }
}
