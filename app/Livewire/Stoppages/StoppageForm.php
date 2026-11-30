<?php

namespace App\Livewire\Stoppages;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Stoppages\PlaceQuery;
use App\Queries\Stoppages\StoppageQuery;
use App\Rules\StorableText;
use App\Services\Stoppages\StoppageRefused;
use App\Services\Stoppages\Stoppages;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add / edit a stoppage (CI3 Route::add_stoppage + savestoppage / updatestoppage): an academy of the user's, the place
 * chosen state → district → block → village, a name, the coordinates (numbers in range, shown on the map) and the
 * distance from the academy, which "Calculate" asks for the road distance on the server (RM1).
 */
#[Layout('layouts.app')]
class StoppageForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $stoppageId = null;

    /** @var array{state: ?int, district: ?int, block: ?int, village: ?int} the places the edited stoppage had (R4) */
    #[Locked]
    public array $original = ['state' => null, 'district' => null, 'block' => null, 'village' => null];

    public ?int $academyId = null;

    public ?int $stateId = null;

    public ?int $districtId = null;

    public ?int $blockId = null;

    public ?int $villageId = null;

    public string $name = '';

    public string $latitude = '';

    public string $longitude = '';

    public string $distance = '';

    protected function authorizeAccess(): void
    {
        StoppageAccess::authorize($this->stoppageId === null ? 'add_stoppage' : 'updatestoppage');
        if ($this->stoppageId !== null) {
            app(StoppageQuery::class)->find($this->stoppageId, StoppageAccess::academies()) ?? abort(404);
        }
    }

    public function mount(StoppageQuery $query, ?int $id = null): void
    {
        $this->stoppageId = $id;
        $this->authorizeAccess();
        if ($id === null) {
            return;
        }
        $s = $query->find($id, StoppageAccess::academies());
        [$this->academyId, $this->stateId, $this->districtId, $this->blockId, $this->villageId] = [(int) $s->academy_id ?: null, (int) $s->state_id ?: null,
            (int) $s->district_id ?: null, (int) $s->block_id ?: null, (int) $s->village_id ?: null];
        [$this->name, $this->latitude, $this->longitude, $this->distance] = [(string) $s->stoppage_name, trim((string) $s->latitude), trim((string) $s->longitude),
            trim((string) $s->distance_from_academy)];
        $this->original = ['state' => $this->stateId, 'district' => $this->districtId, 'block' => $this->blockId, 'village' => $this->villageId];
    }

    public function updatedStateId(): void
    {
        [$this->districtId, $this->blockId, $this->villageId] = [null, null, null];
    }

    public function updatedDistrictId(): void
    {
        [$this->blockId, $this->villageId] = [null, null];
    }

    public function updatedBlockId(): void
    {
        $this->villageId = null;
    }

    private function coordinateRules(): array
    {
        return ['latitude' => ['required', 'numeric', 'between:-90,90'], 'longitude' => ['required', 'numeric', 'between:-180,180']];
    }

    protected function rules(): array
    {
        $places = app(PlaceQuery::class);

        return $this->coordinateRules() + [
            'academyId' => ['required', 'integer', Rule::in(array_keys(app(StoppageQuery::class)->academyChoices(StoppageAccess::academies())))],
            'villageId' => ['required', 'integer', Rule::in(array_keys($places->choices('village', $this->blockId, $this->original['village'])))],
            'name' => ['required', 'string', 'max:255', new StorableText],
            'distance' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ];
    }

    protected function messages(): array
    {
        return ['villageId.required' => 'Choose the state, district, block and village.', 'villageId.in' => 'Choose a village of the block chosen.'];
    }

    protected function validationAttributes(): array
    {
        return ['academyId' => 'academy', 'villageId' => 'village', 'distance' => 'distance from academy'];
    }

    /** RM1: the road distance from the academy, asked for on the server. */
    public function calculate(Stoppages $stoppages): void
    {
        $this->authorizeAccess();
        $this->validate($this->coordinateRules() + ['academyId' => ['required', 'integer', Rule::in(array_keys(app(StoppageQuery::class)->academyChoices(StoppageAccess::academies())))]],
            [], ['academyId' => 'academy']);
        try {
            $km = $stoppages->roadDistance($this->academyId, (float) $this->latitude, (float) $this->longitude, (int) auth()->id());
        } catch (StoppageRefused $e) {
            $this->addError('distance', $e->getMessage());

            return;
        }
        if ($km === null) {
            $this->addError('distance', 'Google could not measure a road to this point now; type the distance or try again later.');

            return;
        }
        $this->distance = Stoppages::km($km);
    }

    public function save(Stoppages $stoppages)
    {
        $this->authorizeAccess();
        $this->validate();
        $guard = 'stoppage-form-saved:'.$this->getId();
        if ($this->stoppageId === null && ! Cache::add($guard, true, 120)) {
            return redirect()->route('stoppages.index');
        }
        $f = ['academy_id' => $this->academyId, 'village_id' => $this->villageId, 'stoppage_name' => $this->name, 'latitude' => $this->latitude,
            'longitude' => $this->longitude, 'distance_from_academy' => $this->distance];
        try {
            $this->stoppageId === null ? $stoppages->add($f, (int) auth()->id()) : $stoppages->update($this->stoppageId, $f, (int) auth()->id());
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

        return redirect()->route('stoppages.index')->with('toast', ['message' => $this->stoppageId === null ? 'Stoppage added.' : 'Stoppage saved.', 'tone' => 'success']);
    }

    public function render(StoppageQuery $query, PlaceQuery $places)
    {
        $point = is_numeric($this->latitude) && is_numeric($this->longitude) && abs((float) $this->latitude) <= 90 && abs((float) $this->longitude) <= 180
            ? ['lat' => (float) $this->latitude, 'lng' => (float) $this->longitude] : null;
        $academy = $this->academyId ? $query->academyPoint($this->academyId) : null;
        $points = array_values(array_filter([
            $academy ? ['id' => 'academy', 'lat' => $academy[0], 'lng' => $academy[1], 'title' => 'Academy', 'state' => 'academy', 'label' => 'A'] : null,
            $point ? ['id' => 'stop', 'lat' => $point['lat'], 'lng' => $point['lng'], 'title' => $this->name ?: 'Stoppage', 'state' => 'stop'] : null,
        ]));

        return view('livewire.stoppages.stoppage-form', [
            'academies' => $query->academyChoices(StoppageAccess::academies()),
            'states' => $places->choices('state', null, $this->original['state']),
            'districts' => $places->choices('district', $this->stateId, $this->original['district']),
            'blocks' => $places->choices('block', $this->districtId, $this->original['block']),
            'villages' => $places->choices('village', $this->blockId, $this->original['village']),
            'map' => ['points' => $points, 'fit' => true],
            'hasPoint' => $point !== null,
        ])->title($this->stoppageId ? 'Edit stoppage' : 'Add stoppage');
    }
}
