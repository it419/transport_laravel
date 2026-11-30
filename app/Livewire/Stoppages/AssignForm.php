<?php

namespace App\Livewire\Stoppages;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Stoppages\RouteStopsQuery;
use App\Queries\Stoppages\StoppageQuery;
use App\Services\Stoppages\Assignments;
use App\Services\Stoppages\StoppageRefused;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Assign a stoppage to a vehicle (CI3 Route::assign_stoppage + saveassignstoppage; RM2, as CI3): an academy of the
 * user's, an active, approved vehicle not on hold of it, and a stop of the user's academies, found by name (CI3 listed
 * every one in a select of thousands). The same active pair is refused; a pair unassigned before is taken again.
 */
#[Layout('layouts.app')]
#[Title('Assign a stoppage')]
class AssignForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Url(as: 'academy')]
    public ?int $academyId = null;

    #[Url(as: 'vehicle')]
    public ?int $vehicleId = null;

    public string $search = '';

    public ?int $stoppageId = null;

    protected function authorizeAccess(): void
    {
        StoppageAccess::authorize('assign_stoppage');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedAcademyId(): void
    {
        $this->vehicleId = null;
    }

    public function save(StoppageQuery $stoppages, RouteStopsQuery $routes, Assignments $assignments)
    {
        $this->authorizeAccess();
        $academies = StoppageAccess::academies();
        $this->validate([
            'academyId' => ['required', 'integer', Rule::in(array_keys($stoppages->academyChoices($academies)))],
            'vehicleId' => ['required', 'integer', Rule::in(array_keys($routes->vehicleChoices($academies, $this->academyId)))],
            'stoppageId' => ['required', 'integer'],
        ], ['academyId.in' => 'Choose one of your academies.', 'vehicleId.in' => 'Choose an active, approved vehicle of this academy that is not on hold.',
            'stoppageId.required' => 'Find the stoppage by name and choose it.'], ['academyId' => 'academy', 'vehicleId' => 'vehicle', 'stoppageId' => 'stoppage']);
        if ($stoppages->find($this->stoppageId, $academies) === null) {
            $this->addError('stoppageId', 'Choose a stoppage of your academies.');

            return null;
        }
        try {
            $assignments->assign($this->academyId, $this->vehicleId, $this->stoppageId, (int) auth()->id());
        } catch (StoppageRefused $e) {
            $this->addError('stoppageId', $e->getMessage());

            return null;
        }

        $toast = ['message' => 'Stoppage assigned.', 'tone' => 'success'];

        return StoppageAccess::allows('assignstoppage')
            ? redirect()->route('stoppages.route', $this->vehicleId)->with('toast', $toast)
            : redirect()->route('stoppages.assign', ['academy' => $this->academyId, 'vehicle' => $this->vehicleId])->with('toast', $toast);
    }

    public function render(StoppageQuery $stoppages, RouteStopsQuery $routes)
    {
        $academies = StoppageAccess::academies();
        $found = $stoppages->search($academies, $this->search);
        if ($this->stoppageId !== null && ! isset($found[$this->stoppageId]) && ($chosen = $stoppages->find($this->stoppageId, $academies))) {
            $found = [$this->stoppageId => $chosen->stoppage_name.' · '.($chosen->district_name ?? 'NA').' · '.($chosen->academy ?? 'NA')] + $found;
        }

        return view('livewire.stoppages.assign-form', [
            'academies' => $stoppages->academyChoices($academies),
            'vehicles' => $routes->vehicleChoices($academies, $this->academyId),
            'found' => $found,
        ]);
    }
}
