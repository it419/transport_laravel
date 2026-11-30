<?php

namespace App\Livewire\Stoppages;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Stoppages\RouteStopsQuery;
use App\Queries\Stoppages\StoppageQuery;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The vehicles of the user's academies with their stops in route order (CI3 Route::assignstoppage + its listing), each opening its route page. */
#[Layout('layouts.app')]
#[Title('Routes')]
class AssignedList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Url]
    public ?int $academy = null;

    #[Url(as: 'q')]
    public string $search = '';

    protected function authorizeAccess(): void
    {
        StoppageAccess::authorize('assignstoppage');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(RouteStopsQuery $query, StoppageQuery $stoppages)
    {
        $academies = $stoppages->academyChoices(StoppageAccess::academies());

        return view('livewire.stoppages.assigned-list', [
            'rows' => $query->vehicles(StoppageAccess::academies(), ['academy' => $this->academy !== null && isset($academies[$this->academy]) ? $this->academy : null,
                'search' => $this->search])->paginate(RouteStopsQuery::PER_PAGE),
            'academies' => $academies,
            'canAssign' => StoppageAccess::allows('assign_stoppage'),
        ]);
    }
}
