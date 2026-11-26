<?php

namespace App\Livewire\ServiceSchedule;

use App\Queries\ServiceSchedule\ServiceScheduleQuery;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Vehicles due for service, greasing or washing (CI3 ServiceSchedule::due_list + due_list_listing). */
#[Layout('layouts.app')]
class DueList extends Component
{
    use WithPagination;

    public const PER_PAGE = 25;

    public const FILTERS = ['10', 'expired', 'overdue', 'never', 'none'];

    #[Locked]
    public string $type;

    #[Url(as: 'academy')]
    public ?int $academyId = null;

    #[Url(as: 'category')]
    public ?int $categoryId = null;

    /** '' all; '10' due within 10 days, 'expired' days over (CI3); 'overdue' km or days over (SS4); 'never', 'none' (SS10) */
    #[Url]
    public string $due = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(string $type): void
    {
        abort_unless(isset(ServiceScheduleQuery::TYPES[$type]), 404);
        $this->type = $type;
        Gate::authorize('menu', ['due_list/'.$type, SchedulePage::GROUP]);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['academyId', 'categoryId', 'due', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function render(ServiceScheduleQuery $query)
    {
        $only = $query->academiesOf(auth()->user());
        $filter = in_array($this->due, self::FILTERS, true) ? $this->due : null;
        $academy = $this->academyId !== null && ($only === null || in_array($this->academyId, $only, true)) ? $this->academyId : null;

        // The figures count what the other filters show, so a figure and the list it opens agree.
        $all = $query->dueRows($this->type, $academy, $this->categoryId, null, $this->search, $only);
        $rows = array_values(array_filter($all, fn ($r) => ServiceScheduleQuery::matches($r, $filter)));
        $page = new LengthAwarePaginator(
            array_slice($rows, ($this->getPage() - 1) * self::PER_PAGE, self::PER_PAGE),
            count($rows), self::PER_PAGE, $this->getPage(), ['path' => route('service.due', $this->type)],
        );
        $academyIds = array_values(array_unique(array_filter(array_column(array_map(fn ($r) => (array) $r, $page->items()), 'academy_id'))));
        $label = ucfirst($this->type);

        return view('livewire.service-schedule.due-list', [
            'label' => $label,
            'rows' => $page,
            'academies' => $query->academies($only),
            'inspectors' => $query->inspectors($academyIds),
            'categories' => $query->categories(),
            'summary' => [
                'overdue' => count(array_filter($all, ServiceScheduleQuery::overdue(...))),
                'soon' => count(array_filter($all, ServiceScheduleQuery::dueSoon(...))),
                'never' => count(array_filter($all, ServiceScheduleQuery::neverDone(...))),
                'none' => count(array_filter($all, ServiceScheduleQuery::noInterval(...))),
                'listed' => count($all),
                'unscheduled' => $query->unscheduledCount($academy, $this->categoryId, $only, $this->search),
            ],
            'noAcademies' => $only === [],
            'filtered' => $academy !== null || $this->categoryId !== null || trim($this->search) !== '',
            'types' => array_filter(array_keys(ServiceScheduleQuery::TYPES), fn ($t) => Gate::allows('menu', ['due_list/'.$t, SchedulePage::GROUP])),
            'canSchedule' => Gate::allows('menu', ['index', SchedulePage::GROUP]),
        ])->title($label.' due');
    }
}
