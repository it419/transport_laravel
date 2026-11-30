<?php

namespace App\Livewire\Stoppages;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Stoppages\PlaceQuery;
use App\Services\Stoppages\Places;
use App\Services\Stoppages\StoppageRefused;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * One list per kind of place (CI3 Route::state … village and their listings): parents' names, filters level by level
 * and a name or code; the village list waits for a block or a keyword (68,000 rows, no index). Switching a place off or
 * on (CI3 change_status) needs the kind's update slug and a confirm.
 */
#[Layout('layouts.app')]
class PlaceList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Locked]
    public string $kind = 'state';

    #[Url(as: 'state')]
    public ?int $stateId = null;

    #[Url(as: 'district')]
    public ?int $districtId = null;

    #[Url(as: 'block')]
    public ?int $blockId = null;

    #[Url(as: 'q')]
    public string $search = '';

    #[Locked]
    public ?int $pendingId = null;

    protected function authorizeAccess(): void
    {
        StoppageAccess::authorize(Places::kind($this->kind)['list']);
    }

    public function mount(string $kind): void
    {
        $this->kind = array_key_exists($kind, Places::KINDS) ? $kind : abort(404);
        $this->authorizeAccess();
    }

    public function updated(string $property): void
    {
        match ($property) {
            'stateId' => [$this->districtId, $this->blockId] = [null, null],
            'districtId' => $this->blockId = null,
            default => null,
        };
        $this->resetPage();
    }

    public function confirmToggle(int $id): void
    {
        StoppageAccess::authorize(Places::kind($this->kind)['edit']);
        app(PlaceQuery::class)->find($this->kind, $id) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'place-toggle');
    }

    public function toggle(Places $places): void
    {
        StoppageAccess::authorize(Places::kind($this->kind)['edit']);
        $row = app(PlaceQuery::class)->find($this->kind, $this->pendingId ?? abort(404)) ?? abort(404);
        $on = (int) $row->status !== 1;
        try {
            $places->setActive($this->kind, $this->pendingId, $on, (int) auth()->id());
        } catch (StoppageRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        } finally {
            $this->pendingId = null;
            $this->dispatch('close-modal', 'place-toggle');
        }
        $this->dispatch('toast', message: Places::kind($this->kind)['label'].' switched '.($on ? 'on' : 'off').'.', tone: 'success');
    }

    public function render(PlaceQuery $query)
    {
        $k = Places::kind($this->kind);
        $levels = $k['chain'];
        $waits = $this->kind === 'village' && ! $this->blockId && trim($this->search) === '';
        $f = ['state' => $this->stateId, 'district' => $this->districtId, 'block' => $this->blockId, 'search' => $this->search];

        return view('livewire.stoppages.place-list', [
            'k' => $k,
            'levels' => $levels,
            'states' => in_array('state_id', $levels, true) ? $query->choices('state') : [],
            'districts' => in_array('district_id', $levels, true) ? $query->choices('district', $this->stateId) : [],
            'blocks' => in_array('block_id', $levels, true) ? $query->choices('block', $this->districtId) : [],
            'rows' => $waits ? null : $query->list($this->kind, $f)->paginate(PlaceQuery::PER_PAGE),
            'canAdd' => StoppageAccess::allows($k['add']),
            'canEdit' => StoppageAccess::allows($k['edit']),
            'canImport' => StoppageAccess::isAdmin(),
            'pending' => $this->pendingId ? $query->find($this->kind, $this->pendingId) : null,
        ])->title($k['plural']);
    }
}
