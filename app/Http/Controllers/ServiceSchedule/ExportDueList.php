<?php

namespace App\Http\Controllers\ServiceSchedule;

use App\Livewire\ServiceSchedule\DueList;
use App\Livewire\ServiceSchedule\SchedulePage;
use App\Queries\ServiceSchedule\ServiceScheduleQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The due list as CSV with the filters on screen (decision SS6), behind the due list's own permission. */
class ExportDueList
{
    public function __invoke(string $type, Request $request, ServiceScheduleQuery $query)
    {
        abort_unless(isset(ServiceScheduleQuery::TYPES[$type]), 404);
        Gate::authorize('menu', ['due_list/'.$type, SchedulePage::GROUP]);

        $only = $query->academiesOf($request->user());
        $int = fn (string $key) => is_string($request->query($key)) && ctype_digit($request->query($key)) ? (int) $request->query($key) : null;
        $academy = $int('academy');
        $academy = $academy !== null && ($only === null || in_array($academy, $only, true)) ? $academy : null;
        $due = in_array($request->query('due'), DueList::FILTERS, true) ? $request->query('due') : null;
        $search = is_string($request->query('q')) ? $request->query('q') : '';

        $rows = $query->dueRows($type, $academy, $int('category'), $due, $search, $only);
        $academies = $query->academies();
        $inspectors = $query->inspectors(array_values(array_unique(array_filter(array_map(fn ($r) => $r->academy_id, $rows)))));

        return response()->streamDownload(function () use ($rows, $academies, $inspectors) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // Excel reads UTF-8
            fputcsv($out, ['#', 'Academy', 'Inspector', 'RC number', 'Model', 'Last bill date', 'Last bill reading', 'Current reading', 'Interval km', 'Interval days', 'Delay km', 'Delay days', 'Next due km', 'Next due date']);
            foreach (array_values($rows) as $i => $r) {
                // Text a spreadsheet would run as a formula gets an apostrophe; numbers (negative delays too) stay numbers.
                fputcsv($out, [$i + 1, ...array_map(CsvCell::safe(...), [
                    $academies[$r->academy_id] ?? '', $inspectors[$r->academy_id] ?? '', $r->rc_number, $r->maker_model,
                    $r->previous_added_date, $r->previous_meter_reading, $r->latest_meter_reading, $r->km_interval, $r->days_interval,
                    $r->delay_km, $r->delay_days, $r->next_due_km, $r->next_due_date,
                ])]);
            }
            fclose($out);
        }, $type.'-due-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
