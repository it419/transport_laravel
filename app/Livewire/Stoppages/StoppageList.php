<?php

namespace App\Livewire\Stoppages;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Stoppages\PlaceQuery;
use App\Queries\Stoppages\StoppageQuery;
use App\Services\Stoppages\StoppageRefused;
use App\Services\Stoppages\Stoppages;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The stoppages of the user's academies (CI3 Route::stoppage + stoppage_listing): academy, state → district → block →
 * village and a name; the CSV with the same filters; edit and switching a stoppage off or on need `updatestoppage`.
 */
#[Layout('layouts.app')]
#[Title('Stoppages')]
class StoppageList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Url]
    public ?int $academy = null;

    #[Url(as: 'state')]
    public ?int $stateId = null;

    #[Url(as: 'district')]
    public ?int $districtId = null;

    #[Url(as: 'block')]
    public ?int $blockId = null;

    #[Url(as: 'village')]
    public ?int $villageId = null;

    #[Url(as: 'q')]
    public string $search = '';

    protected function authorizeAccess(): void
    {
        StoppageAccess::authorize('stoppage');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updated(string $property): void
    {
        match ($property) {
            'stateId' => [$this->districtId, $this->blockId, $this->villageId] = [null, null, null],
            'districtId' => [$this->blockId, $this->villageId] = [null, null],
            'blockId' => $this->villageId = null,
            default => null,
        };
        $this->resetPage();
    }

    public function toggle(Stoppages $stoppages, int $id): void
    {
        StoppageAccess::authorize('updatestoppage');
        $row = app(StoppageQuery::class)->find($id, StoppageAccess::academies()) ?? abort(404);
        $on = (int) $row->status !== 1;
        try {
            $stoppages->setActive($id, $on, (int) auth()->id());
        } catch (StoppageRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->dispatch('toast', message: $row->stoppage_name.' switched '.($on ? 'on' : 'off').'.', tone: 'success');
    }

    /** @return array<string, int|string|null> */
    private function filters(array $academies): array
    {
        return ['academy' => $this->academy !== null && isset($academies[$this->academy]) ? $this->academy : null, 'state' => $this->stateId,
            'district' => $this->districtId, 'block' => $this->blockId, 'village' => $this->villageId, 'search' => $this->search];
    }

    public function render(StoppageQuery $query, PlaceQuery $places)
    {
        $academies = $query->academyChoices(StoppageAccess::academies());
        $f = $this->filters($academies);

        return view('livewire.stoppages.stoppage-list', [
            'rows' => $query->list(StoppageAccess::academies(), $f)->paginate(StoppageQuery::PER_PAGE),
            'academies' => $academies,
            'states' => $places->choices('state'),
            'districts' => $places->choices('district', $this->stateId),
            'blocks' => $places->choices('block', $this->districtId),
            'villages' => $places->choices('village', $this->blockId),
            'exportQuery' => array_filter($f, fn ($v) => $v !== null && $v !== ''),
            'canAdd' => StoppageAccess::allows('add_stoppage'),
            'canEdit' => StoppageAccess::allows('updatestoppage'),
            'canAssign' => StoppageAccess::allows('assign_stoppage'),
            'canAssigned' => StoppageAccess::allows('assignstoppage'),
        ]);
    }
}
