<?php

namespace App\Livewire\Parking;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Parking\ParkingLocationQuery;
use App\Rules\StorableText;
use App\Services\Parking\ParkingLocations;
use App\Support\Geo;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add or edit a parking location (CI3 Parkinglocation::add/save/edit/update). The point can be picked on the map,
 * typed, or pasted as "lat, lng"; locations within 100 m are listed beside it (decision VP12). A place that vehicles
 * of academies other than the staff member's use is changed only by an admin (H7, ParkingScope).
 */
#[Layout('layouts.app')]
class LocationForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $locationId = null;

    public string $name = '';

    public string $latitude = '';

    public string $longitude = '';

    public string $type = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', ['parking_location', LocationList::GROUP]);
    }

    public function mount(ParkingLocationQuery $query, ?int $location = null): void
    {
        $this->authorizeAccess();
        if ($location === null) {
            return;
        }
        $row = $query->find($location) ?? abort(404);
        self::authorizeChange($query, $row->id);
        $this->locationId = $row->id;
        $this->name = $row->location_name;
        $this->latitude = trim((string) $row->latitude);
        $this->longitude = trim((string) $row->longitude);
        // CI3's one "School" row is shown (and saved) as its form's value "Achool" (VP5).
        $type = trim((string) $row->type);
        $this->type = $type === 'School' ? 'Achool' : $type;
    }

    /** "30.70, 76.70" pasted into the latitude box fills both boxes. */
    public function updatedLatitude(string $value): void
    {
        if (preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*[,;\s]\s*(-?\d+(?:\.\d+)?)\s*$/', $value, $m) === 1) {
            [$this->latitude, $this->longitude] = [$m[1], $m[2]];
        }
    }

    public function save(ParkingLocations $locations, ParkingLocationQuery $query)
    {
        Gate::authorize('menu', ['parking_location', LocationList::GROUP]);
        if ($this->locationId !== null) {
            self::authorizeChange($query, $this->locationId);
        }
        $this->latitude = trim($this->latitude);
        $this->longitude = trim($this->longitude);
        $this->validate([
            'name' => ['required', 'string', 'max:255', new StorableText],
            'latitude' => ['required', 'numeric', 'between:-90,90', self::notZero()],
            'longitude' => ['required', 'numeric', 'between:-180,180', self::notZero()],
            'type' => ['required', Rule::in(array_keys(ParkingLocationQuery::TYPES))],
        ], [], ['name' => 'location name']);

        try {
            if ($this->locationId === null) {
                $locations->create($this->name, $this->latitude, $this->longitude, $this->type);
            } else {
                $locations->update($this->locationId, $this->name, $this->latitude, $this->longitude, $this->type);
            }
        } catch (RecordNotFoundException) {
            return redirect()->route('parking.locations.index')->with('toast', ['message' => 'This location was deleted meanwhile.', 'tone' => 'info']);
        }

        return redirect()->route('parking.locations.index')
            ->with('toast', ['message' => $this->locationId === null ? 'Parking location added.' : 'Parking location updated.', 'tone' => 'success']);
    }

    private static function authorizeChange(ParkingLocationQuery $query, int $id): void
    {
        abort_if($query->usedByOthers($id, StaffAcademies::of(auth()->user())), 403, 'Vehicles of other academies use this parking location; an admin can change it.');
    }

    /** 0 in any spelling (0.0, -0) is not a place: CI3's status page treats a 0 coordinate as no position at all. */
    private static function notZero(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (is_numeric($value) && (float) $value == 0.0) {
                $fail('Pick the place on the map or type its '.$attribute.'.');
            }
        };
    }

    public function render(ParkingLocationQuery $query)
    {
        $point = Geo::point($this->latitude, $this->longitude);
        $near = $point ? $query->near($point[0], $point[1], ParkingLocationQuery::NEAR_METRES, $this->locationId) : [];
        $nearby = $point ? $query->near($point[0], $point[1], 1000, $this->locationId) : [];
        $points = array_map(fn ($r) => ['lat' => $r->point[0], 'lng' => $r->point[1], 'label' => $r->location_name, 'kind' => $r->metres <= ParkingLocationQuery::NEAR_METRES ? 'near' : 'place'], $nearby);
        if ($point) {
            $points[] = ['lat' => $point[0], 'lng' => $point[1], 'label' => $this->name !== '' ? $this->name : 'This location', 'kind' => 'pick'];
        }

        return view('livewire.parking.location-form', [
            'point' => $point,
            'near' => $near,
            'nearbyCount' => count($nearby),
            'points' => $points,
            'types' => ParkingLocationQuery::TYPES,
        ])->title($this->locationId === null ? 'Add parking location' : 'Edit parking location');
    }
}
