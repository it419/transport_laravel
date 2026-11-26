<?php

namespace App\Livewire\Logs;

use App\Auth\StaffAcademies;
use App\Queries\Logs\LogQuery;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * One of the four logs (CI3 Log::vehicle_log, staff_log, stoppage_log, vehicle_discontinue_log + their listings).
 * Read-only. Filters are numbers and dates checked here and bound in SQL (decision LG1); every log has a date range and
 * a CSV of what is on screen (LG5); who recorded a change is shown where the old system kept it (LG4). Rows, the
 * recorder lists and the chosen vehicle or staff member are limited to the staff member's academies (H7; the rule per
 * log is in LogQuery).
 */
#[Layout('layouts.app')]
class LogList extends Component
{
    use WithPagination;

    /** CI3's menu group "Log Management". */
    public const GROUP = 44;

    public const PER_PAGE = 25;

    /** kind => CI3 slug, title, what the log is */
    public const KINDS = [
        'vehicles' => ['slug' => 'vehicle_log', 'title' => 'Vehicle log', 'about' => 'Every change of a vehicle\'s academy, driver, conductor or document dates, as recorded when it was made.'],
        'staff' => ['slug' => 'staff_log', 'title' => 'Staff log', 'about' => 'Role, salary, academy and vehicle changes of staff.'],
        'stoppages' => ['slug' => 'stoppage_log', 'title' => 'Stoppage log', 'about' => 'Stoppages given to vehicles.'],
        'discontinued' => ['slug' => 'vehicle_discontinue_log', 'title' => 'Discontinued vehicles', 'about' => 'Vehicles taken off the fleet, with the driver, conductor and vendor unassigned at the time.'],
    ];

    #[Locked]
    public string $kind;

    #[Url]
    public ?int $type = null;

    #[Url(as: 'vehicle')]
    public ?int $vehicleId = null;

    #[Url(as: 'staff')]
    public ?int $staffId = null;

    #[Url(as: 'stoppage')]
    public ?int $stoppageId = null;

    #[Url]
    public ?int $by = null;

    /** discontinued log: discontinue (CI3's list), sold or both (decision LG6) */
    #[Url(as: 'show')]
    public string $show = 'discontinue';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /** Search (I3): RC number; on the staff log a name or employee id; on the stoppage log also the stoppage name. */
    #[Url]
    public string $q = '';

    public function mount(string $kind): void
    {
        abort_unless(isset(self::KINDS[$kind]), 404);
        $this->kind = $kind;
        Gate::authorize('menu', [self::KINDS[$kind]['slug'], self::GROUP]);
        $this->q = self::cleanSearch($this->q);
    }

    /**
     * Search text as the database can take it: the legacy columns are utf8 (3-byte), so invalid bytes and emoji make a
     * LIKE fail (and Livewire cannot keep invalid UTF-8 in the page state); they are dropped, and the text capped at 100.
     */
    public static function cleanSearch(string $q): string
    {
        return mb_substr(trim((string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', mb_scrub($q, 'UTF-8'))), 0, 100);
    }

    public function updatedQ(): void
    {
        $this->q = self::cleanSearch($this->q);
    }

    /** Every follow-up request is checked again: a page left open stops answering once the permission is removed. */
    public function hydrate(): void
    {
        Gate::authorize('menu', [self::KINDS[$this->kind]['slug'], self::GROUP]);
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('type', 'vehicleId', 'staffId', 'stoppageId', 'by', 'from', 'to', 'q');
        $this->show = 'discontinue';
        $this->resetPage();
    }

    /** @return array<string, mixed> the filters as LogQuery takes them; dates only when real (Y-m-d) */
    public function filters(): array
    {
        $date = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)) ? $d : null;

        return [
            'type' => $this->type, 'vehicle' => $this->vehicleId, 'staff' => $this->staffId, 'stoppage' => $this->stoppageId,
            'by' => $this->by, 'show' => in_array($this->show, ['discontinue', 'sold', 'both'], true) ? $this->show : 'discontinue',
            'from' => $date($this->from), 'to' => $date($this->to), 'q' => trim($this->q),
        ];
    }

    /**
     * The log's query with the filters, newest first, and the function that shapes a row (shared with the CSV).
     *
     * @param  list<int>|null  $allowed  the staff member's academies, StaffAcademies::of (null = all)
     */
    public static function query(string $kind, array $f, LogQuery $logs, ?array $allowed): array
    {
        $q = self::cleanSearch((string) ($f['q'] ?? ''));
        $like = '%'.addcslashes($q, '%_\\').'%';
        $search = fn ($builder, array $columns) => $q === '' ? $builder
            : $builder->where(fn ($w) => array_map(fn ($c) => $w->orWhere($c, 'like', $like), $columns));

        return match ($kind) {
            'vehicles' => [$search($logs->vehicleLog($allowed, isset(LogQuery::VEHICLE_TYPES[$f['type'] ?? 0]) ? $f['type'] : null, $f['vehicle'], $f['from'], $f['to'], $f['by']), ['v.rc_number']), LogQuery::shapeVehicle(...)],
            'staff' => [$search($logs->staffLog($allowed, isset(LogQuery::STAFF_TYPES[$f['type'] ?? 0]) ? $f['type'] : null, $f['staff'], $f['from'], $f['to']), ['s.first_name', 's.last_name', 's.employee_id', DB::raw("CONCAT(s.first_name, ' ', s.last_name)")]), LogQuery::shapeStaff(...)],
            'stoppages' => [$search($logs->stoppageLog($allowed, $f['vehicle'], $f['stoppage'], $f['from'], $f['to']), ['v.rc_number', 's.stoppage_name']), fn ($r) => $r],
            // Real dates are read in PHP (I1), so this log is a list of shaped rows rather than a query.
            'discontinued' => [collect($logs->discontinuedRows($allowed, $f['vehicle'], $f['show'], $f['from'], $f['to'], $f['by']))
                ->filter(fn ($r) => $q === '' || str_contains(mb_strtolower((string) $r->rc_number), mb_strtolower($q)))->values(), fn ($r) => $r],
        };
    }

    public function render(LogQuery $logs)
    {
        $f = $this->filters();
        $allowed = StaffAcademies::of(auth()->user());
        [$query, $shape] = self::query($this->kind, $f, $logs, $allowed);
        if ($query instanceof Collection) {
            $page = max(1, $this->getPage());
            $rows = new LengthAwarePaginator($query->forPage($page, self::PER_PAGE)->values(), $query->count(), self::PER_PAGE, $page, ['path' => route('logs.index', $this->kind)]);
        } else {
            $rows = $query->paginate(self::PER_PAGE);
            $rows->setCollection($rows->getCollection()->map($shape));
        }

        return view('livewire.logs.log-list', [
            'meta' => self::KINDS[$this->kind],
            'rows' => $rows,
            'types' => match ($this->kind) {
                'vehicles' => LogQuery::VEHICLE_TYPES, 'staff' => LogQuery::STAFF_TYPES, default => []
            },
            'chosen' => array_filter([
                'vehicleId' => $this->vehicleId ? 'Vehicle '.($logs->vehicleRc($this->vehicleId, $allowed) ?? '#'.$this->vehicleId) : null,
                'staffId' => $this->staffId ? 'Staff '.($logs->staffName($this->staffId, $allowed) ?? '#'.$this->staffId) : null,
                'stoppageId' => $this->stoppageId ? 'Stoppage '.(DB::table('stoppage')->where('stoppage_id', $this->stoppageId)->value('stoppage_name') ?? '#'.$this->stoppageId) : null,
            ]),
            'recorders' => match ($this->kind) {
                'vehicles' => $logs->vehicleLogRecorders($allowed),
                'discontinued' => $logs->discontinuedRecorders($allowed),
                default => [],
            },
            'filtered' => array_filter([$this->type, $this->vehicleId, $this->staffId, $this->stoppageId, $this->by, $f['from'], $f['to'], $f['q']]) !== [] || $this->show !== 'discontinue',
            'exportUrl' => route('logs.export', ['kind' => $this->kind] + array_filter([
                'type' => $this->type, 'vehicle' => $this->vehicleId, 'staff' => $this->staffId, 'stoppage' => $this->stoppageId,
                'by' => $this->by, 'show' => $this->show !== 'discontinue' ? $this->show : null, 'from' => $f['from'], 'to' => $f['to'], 'q' => $f['q'] ?: null,
            ])),
            'canTimeline' => Gate::allows('menu', ['vehicle_log', self::GROUP]),
            'logs' => array_filter(self::KINDS, fn ($k) => Gate::allows('menu', [$k['slug'], self::GROUP])),
        ])->title(self::KINDS[$this->kind]['title']);
    }
}
