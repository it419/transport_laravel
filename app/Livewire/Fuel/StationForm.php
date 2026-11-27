<?php

namespace App\Livewire\Fuel;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Fuel\FuelQuery;
use App\Rules\StorableText;
use App\Services\Fuel\Stations;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add / edit a fuel station (CI3 Petrolstation::add_petrol_station + save / update_petrol_station; decision FM1). */
#[Layout('layouts.app')]
class StationForm extends Component
{
    use ReauthorizesOnUpdate;

    public const NUMBER = '/^\d{1,9}(\.\d{1,3})?$/';

    #[Locked]
    public ?int $stationId = null;

    public ?int $zoneId = null;

    public ?int $academyId = null;

    public string $station = '';

    public string $contactNo = '';

    public string $capacity = '';

    public string $openingBal = '';

    public string $openingMeter = '';

    public string $latitude = '';

    public string $longitude = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', $this->stationId === null ? 'add_petrol_station' : 'update_petrol_station');
    }

    public function mount(FuelQuery $query, ?int $station = null): void
    {
        $this->stationId = $station;
        $this->authorizeAccess();
        if ($station === null) {
            return;
        }
        $row = $query->findStation($station, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->zoneId = (int) $row->zone_id ?: null;
        $this->academyId = (int) $row->academy_id ?: null;
        foreach (['station' => 'station', 'contactNo' => 'contact_no', 'capacity' => 'capacity', 'openingBal' => 'opening_bal', 'openingMeter' => 'opening_meter',
            'latitude' => 'latitude', 'longitude' => 'longitude'] as $property => $column) {
            $this->{$property} = trim((string) $row->{$column});
        }
    }

    protected function rules(): array
    {
        $query = app(FuelQuery::class);
        $allowed = StaffAcademies::of(auth()->user());
        $capacity = FuelQuery::number($this->capacity);

        return [
            'zoneId' => ['required', 'integer', Rule::in(array_keys($query->zoneOptions($allowed)))],
            'academyId' => ['required', 'integer', Rule::in(array_keys($query->academyOptions($allowed)))],
            'station' => ['required', 'string', 'max:111', new StorableText],
            'contactNo' => ['required', 'regex:/^\d{10}$/'],
            'capacity' => ['required', 'regex:'.self::NUMBER, 'not_regex:/^0+(\.0+)?$/'],
            'openingBal' => ['required', 'regex:'.self::NUMBER, function ($attribute, $value, $fail) use ($capacity) {
                if ($capacity !== null && (float) $value > $capacity) {
                    $fail('The opening balance cannot be more than the tank holds ('.number_format($capacity).' L).');
                }
            }],
            'openingMeter' => ['required', 'regex:'.self::NUMBER],
            'latitude' => ['required', 'numeric', 'between:6,38'],
            'longitude' => ['required', 'numeric', 'between:67,98'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['zoneId' => 'zone', 'academyId' => 'academy', 'contactNo' => 'contact number', 'openingBal' => 'opening balance', 'openingMeter' => 'opening meter'];
    }

    protected function messages(): array
    {
        return [
            'contactNo.regex' => 'Enter the 10-digit mobile, digits only.',
            'capacity.regex' => 'Enter the litres as a number (up to 3 decimals).',
            'openingBal.regex' => 'Enter the litres as a number (up to 3 decimals).',
            'openingMeter.regex' => 'Enter the meter reading as a number.',
            'capacity.not_regex' => 'The tank must hold more than 0 litres.',
            'latitude.between' => 'The latitude must be in India (6 to 38).',
            'longitude.between' => 'The longitude must be in India (67 to 98).',
            'academyId.in' => 'Choose one of your academies.',
        ];
    }

    public function save(Stations $stations)
    {
        Gate::authorize('menu', $this->stationId === null ? 'add_petrol_station' : 'update_petrol_station');
        $this->validate();
        $fields = ['zone_id' => $this->zoneId, 'academy_id' => $this->academyId, 'station' => $this->station, 'contact_no' => $this->contactNo, 'capacity' => $this->capacity,
            'opening_bal' => $this->openingBal, 'opening_meter' => $this->openingMeter, 'latitude' => $this->latitude, 'longitude' => $this->longitude];

        if ($this->stationId === null) {
            $stations->create($fields, (int) auth()->id());
        } else {
            app(FuelQuery::class)->findStation($this->stationId, StaffAcademies::of(auth()->user())) ?? abort(404);
            $stations->update($this->stationId, $fields);
        }

        return redirect()->route('fuel.stations.index')->with('toast', ['message' => $this->stationId ? 'Station updated.' : 'Station added.', 'tone' => 'success']);
    }

    public function render(FuelQuery $query)
    {
        $allowed = StaffAcademies::of(auth()->user());

        return view('livewire.fuel.station-form', ['zones' => $query->zoneOptions($allowed), 'academies' => $query->academyOptions($allowed)])
            ->title($this->stationId ? 'Edit station' : 'Add fuel station');
    }
}
