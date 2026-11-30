<?php

namespace App\Livewire\Stoppages;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Stoppages\PlaceQuery;
use App\Rules\StorableText;
use App\Services\Stoppages\Places;
use App\Services\Stoppages\StoppageRefused;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add / edit a place (CI3 Route::add_* + save* / update*): the parent chosen level by level (a block needs its state
 * and district), a name and a code; one place once in its parent (RM5).
 */
#[Layout('layouts.app')]
class PlaceForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public string $kind = 'state';

    #[Locked]
    public ?int $placeId = null;

    /** @var array{state: ?int, district: ?int, block: ?int} the parents the edited place had (R4: only these may be inactive) */
    #[Locked]
    public array $original = ['state' => null, 'district' => null, 'block' => null];

    public ?int $stateId = null;

    public ?int $districtId = null;

    public ?int $blockId = null;

    public string $name = '';

    public string $code = '';

    protected function authorizeAccess(): void
    {
        $k = Places::kind($this->kind);
        StoppageAccess::authorize($this->placeId === null ? $k['add'] : $k['edit']);
    }

    public function mount(PlaceQuery $query, string $kind, ?int $id = null): void
    {
        $this->kind = array_key_exists($kind, Places::KINDS) ? $kind : abort(404);
        $this->placeId = $id;
        $this->authorizeAccess();
        if ($id === null) {
            return;
        }
        $k = Places::kind($kind);
        $row = $query->find($kind, $id) ?? abort(404);
        $this->name = (string) $row->{$k['name']};
        $this->code = trim((string) $row->{$k['code']});
        ['state' => $this->stateId, 'district' => $this->districtId, 'block' => $this->blockId] = $this->original = $query->chainOf($kind, $id);
    }

    public function updatedStateId(): void
    {
        [$this->districtId, $this->blockId] = [null, null];
    }

    public function updatedDistrictId(): void
    {
        $this->blockId = null;
    }

    /** The parent this kind is saved under. */
    private function parentId(): ?int
    {
        return match ($this->kind) {
            'district' => $this->stateId,
            'block' => $this->districtId,
            'village' => $this->blockId,
            default => null,
        };
    }

    protected function rules(): array
    {
        $query = app(PlaceQuery::class);
        $k = Places::kind($this->kind);
        $rules = ['name' => ['required', 'string', 'max:255', new StorableText], 'code' => [$k['parent'] === null ? 'nullable' : 'required', 'string', 'max:50', new StorableText]];
        $levels = $k['chain'];
        if (in_array('state_id', $levels, true)) {
            $rules['stateId'] = ['required', 'integer', Rule::in(array_keys($query->choices('state', null, $this->original['state'])))];
        }
        if (in_array('district_id', $levels, true)) {
            $rules['districtId'] = ['required', 'integer', Rule::in(array_keys($query->choices('district', $this->stateId, $this->original['district'])))];
        }
        if (in_array('block_id', $levels, true)) {
            $rules['blockId'] = ['required', 'integer', Rule::in(array_keys($query->choices('block', $this->districtId, $this->original['block'])))];
        }

        return $rules;
    }

    protected function validationAttributes(): array
    {
        return ['stateId' => 'state', 'districtId' => 'district', 'blockId' => 'block'];
    }

    public function save(Places $places)
    {
        $this->authorizeAccess();
        $this->validate();
        $f = ['name' => $this->name, 'code' => $this->code, 'parent' => $this->parentId()];
        $guard = 'place-form-saved:'.$this->getId();
        if ($this->placeId === null && ! Cache::add($guard, true, 120)) {
            return redirect()->route('places.index', $this->kind); // Save pressed twice: one place
        }
        try {
            $this->placeId === null ? $places->add($this->kind, $f, (int) auth()->id()) : $places->update($this->kind, $this->placeId, $f, (int) auth()->id());
        } catch (StoppageRefused $e) {
            Cache::forget($guard);
            $this->addError('name', $e->getMessage());

            return null;
        } catch (RecordNotFoundException) {
            abort(404);
        } catch (\RuntimeException $e) {
            // LegacyIds' lock is held by a long import: say so instead of failing
            throw_unless(str_starts_with($e->getMessage(), 'Could not get the id lock'), $e);
            Cache::forget($guard);
            $this->addError('name', 'Places are being imported right now; try again in a minute.');

            return null;
        }

        return redirect()->route('places.index', $this->kind)
            ->with('toast', ['message' => Places::kind($this->kind)['label'].($this->placeId === null ? ' added.' : ' saved.'), 'tone' => 'success']);
    }

    public function render(PlaceQuery $query)
    {
        $k = Places::kind($this->kind);

        return view('livewire.stoppages.place-form', [
            'k' => $k,
            'levels' => $k['chain'],
            'states' => $query->choices('state', null, $this->original['state']),
            'districts' => $query->choices('district', $this->stateId, $this->original['district']),
            'blocks' => $query->choices('block', $this->districtId, $this->original['block']),
        ])->title(($this->placeId ? 'Edit ' : 'Add ').strtolower($k['label']));
    }
}
