<?php

namespace App\Livewire\Fuel;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Fuel\FuelQuery;
use App\Rules\StorableText;
use App\Services\Fuel\FuelEntries;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Record / edit a fuel receipt or issue (CI3 Petrolstation::add_issue_fuel + save / update_issue_fuel) with the strict
 * checks the user chose (decision FM3): numbers only, a vehicle fill 0–400 L, anything else up to the tank, the
 * odometer and the pump meter never going back, the amount filled in from quantity × rate.
 */
#[Layout('layouts.app')]
class EntryForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $entryId = null;

    /** The edited entry's target: still accepted if it was deactivated since. */
    #[Locked]
    public ?int $currentTarget = null;

    /** When the edited entry was made: its readings are checked against the entries around it (review C1). */
    #[Locked]
    public ?string $addedAt = null;

    public ?int $stationId = null;

    public string $issueType = '';

    public string $fuelType = '2';

    public string $issueTo = '';

    public ?int $targetId = null;

    public string $quantity = '';

    public string $rate = '';

    public string $amount = '';

    public string $meter = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', $this->entryId === null ? 'add_issue_fuel' : 'update_issue_fuel');
    }

    public function mount(FuelQuery $query, ?int $entry = null): void
    {
        if ($entry === null) {
            $this->authorizeAccess();
            $stations = $query->stationOptions(StaffAcademies::of(auth()->user()));
            $this->stationId = count($stations) === 1 ? (int) array_key_first($stations) : null;

            return;
        }

        $this->entryId = $entry;
        $this->authorizeAccess();
        $row = $query->findEntry($entry, StaffAcademies::of(auth()->user())) ?? abort(404);
        $receive = (string) $row->issue_type === '1';
        $this->addedAt = $row->added_date ? (string) $row->added_date : null;
        $this->stationId = (int) $row->station_id;
        $this->issueType = (string) $row->issue_type;
        $this->fuelType = (string) $row->fuel_type;
        $this->quantity = trim((string) ($receive ? $row->qty_receive : $row->qty_issue));
        $this->rate = trim((string) $row->rate);
        $this->amount = trim((string) $row->amount);
        $this->meter = trim((string) $row->odo_meter_reading);
        if (! $receive) {
            [$this->issueTo, $target] = match (true) {
                (int) $row->vehicle_id > 0 => ['Vehicles', (int) $row->vehicle_id],
                (int) $row->generator_id > 0 => ['Generators', (int) $row->generator_id],
                (int) $row->att_type_id > 0 => ['Others', (int) $row->att_type_id],
                default => [(string) $row->issue_to, null],
            };
            $this->targetId = $target;
            $this->currentTarget = $target;
        }
    }

    public function updatedIssueTo(): void
    {
        $this->targetId = null;
        $this->currentTarget = null;
        $this->meter = ''; // an odometer means nothing as a reference, and the other way round (review M4)
    }

    public function updatedQuantity(): void
    {
        $this->fillAmount();
    }

    public function updatedRate(): void
    {
        $this->fillAmount();
    }

    /** The amount is quantity × rate, rounded to the rupee; it stays editable (real bills differ by a few rupees). */
    private function fillAmount(): void
    {
        $quantity = FuelQuery::number($this->quantity);
        $rate = FuelQuery::number($this->rate);
        if ($this->issueType === '1' && $quantity !== null && $rate !== null) {
            $this->amount = (string) round($quantity * $rate);
        }
    }

    protected function rules(): array
    {
        $query = app(FuelQuery::class);
        $stations = $query->stationOptions(StaffAcademies::of(auth()->user()));
        $receive = $this->issueType === '1';
        $number = ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'];

        $rules = [
            'stationId' => ['required', 'integer', Rule::in(array_keys($stations))],
            'issueType' => ['required', Rule::in(array_keys(FuelQuery::TYPES))],
            'fuelType' => ['required', Rule::in(array_keys(FuelQuery::FUELS))],
            'quantity' => [...$number, 'not_regex:/^0+(\.0+)?$/', fn ($a, $v, $fail) => $this->quantityLimit($v, $fail)],
        ];
        if ($receive) {
            return $rules + [
                'rate' => [...$number, 'not_regex:/^0+(\.0+)?$/', fn ($a, $v, $fail) => FuelQuery::number((string) $v) > 1000 ? $fail('A rate above ₹1,000 a litre is not possible; check the decimal point.') : null],
                'amount' => $number,
                // checked only against a station the person may use: its message names the reading (stationId fails otherwise)
                'meter' => [...$number, fn ($a, $v, $fail) => ! isset($stations[(int) $this->stationId]) ? null : $this->inOrder($query->lastPumpMeter((int) $this->stationId, $this->entryId, $this->addedAt),
                    $this->entryId && $this->addedAt ? $query->nextPumpMeter((int) $this->stationId, $this->entryId, $this->addedAt) : null, $v, 'pump meter of this station', $fail)],
            ];
        }

        $targets = array_keys($this->targetOptions($query));
        if ($this->currentTarget !== null) {
            $targets[] = $this->currentTarget;
        }

        return $rules + [
            'issueTo' => ['required', Rule::in(array_keys(FuelQuery::ISSUE_TO))],
            'targetId' => ['required', 'integer', Rule::in($targets)],
            'meter' => $this->issueTo === 'Vehicles'
                // checked only against a vehicle the person may choose: its message names the reading (targetId fails otherwise)
                ? [...$number, fn ($a, $v, $fail) => $this->targetId && in_array($this->targetId, $targets, true) ? $this->inOrder($query->lastOdometer($this->targetId, $this->entryId, $this->addedAt),
                    $this->entryId && $this->addedAt ? $query->nextOdometer($this->targetId, $this->entryId, $this->addedAt) : null, $v, 'odometer of this vehicle', $fail) : null]
                : ['nullable', 'string', 'max:111', new StorableText],
        ];
    }

    private function quantityLimit(mixed $value, \Closure $fail): void
    {
        $litres = FuelQuery::number((string) $value);
        if ($litres === null) {
            return;
        }
        if ($this->issueType === '2' && $this->issueTo === 'Vehicles' && $litres > FuelQuery::VEHICLE_MAX) {
            $fail('A vehicle fill is at most '.FuelQuery::VEHICLE_MAX.' litres. Check that the odometer was not typed here.');

            return;
        }
        $capacity = FuelQuery::number(app(FuelQuery::class)->findStation((int) $this->stationId, StaffAcademies::of(auth()->user()))?->capacity);
        if ($capacity !== null && $litres > $capacity) {
            $fail('More than the station\'s tank holds ('.number_format($capacity).' L).');
        }
    }

    /**
     * A reading never goes back: not below the one before this entry, and (when an older entry is edited) not above the
     * one after it (review C1).
     *
     * @param  array{reading: float, date: string, issue_id: int}|null  $before
     * @param  array{reading: float, date: string, issue_id: int}|null  $after
     */
    private function inOrder(?array $before, ?array $after, mixed $value, string $what, \Closure $fail): void
    {
        $reading = FuelQuery::number((string) $value);
        $say = fn (array $r) => number_format($r['reading'], fmod($r['reading'], 1.0) ? 1 : 0).' on '.Carbon::parse($r['date'])->format('d M Y').' (entry '.$r['issue_id'].')';
        if ($reading !== null && $before !== null && $reading < $before['reading']) {
            $fail('The last '.$what.' is '.$say($before).'. Check this reading, or correct that entry.');
        } elseif ($reading !== null && $after !== null && $reading > $after['reading']) {
            $fail('The next '.$what.' is '.$say($after).'; this one cannot be higher. Check this reading, or correct that entry.');
        }
    }

    protected function validationAttributes(): array
    {
        return ['stationId' => 'station', 'issueType' => 'entry type', 'fuelType' => 'fuel', 'issueTo' => 'issue to', 'targetId' => 'vehicle, generator or department',
            'meter' => $this->issueType === '1' ? 'pump meter' : ($this->issueTo === 'Vehicles' ? 'odometer' : 'reference')];
    }

    protected function messages(): array
    {
        return [
            'quantity.regex' => 'Enter the litres as a number, without sums or words (up to 3 decimals).',
            'quantity.not_regex' => 'The litres must be more than 0.',
            'rate.regex' => 'Enter the rate per litre as a number.',
            'rate.not_regex' => 'The rate must be more than 0.',
            'amount.regex' => 'Enter the amount as a number.',
            'meter.regex' => 'Enter the reading as a number, without words.',
            'stationId.in' => 'Choose one of your stations.',
        ];
    }

    public function save(FuelEntries $entries)
    {
        Gate::authorize('menu', $this->entryId === null ? 'add_issue_fuel' : 'update_issue_fuel');
        $this->validate();
        $fields = ['station_id' => $this->stationId, 'issue_type' => $this->issueType, 'fuel_type' => $this->fuelType, 'quantity' => $this->quantity, 'rate' => $this->rate,
            'amount' => $this->amount, 'meter' => $this->meter, 'issue_to' => $this->issueTo, 'target_id' => $this->targetId];

        if ($this->entryId !== null) {
            app(FuelQuery::class)->findEntry($this->entryId, StaffAcademies::of(auth()->user())) ?? abort(404);
            $entries->update($this->entryId, $fields);

            return redirect()->route('fuel.entries.index')->with('toast', ['message' => 'Entry updated.', 'tone' => 'success']);
        }

        // Save pressed twice: the entry once per form.
        if (! Cache::add('fuel-form-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('fuel.entries.index');
        }
        try {
            $entries->create($fields, (int) auth()->id());
        } catch (\Throwable $e) {
            Cache::forget('fuel-form-saved:'.$this->getId());

            throw $e;
        }

        return redirect()->route('fuel.entries.index')->with('toast', ['message' => $this->issueType === '1' ? 'Receipt recorded.' : 'Fuel issue recorded.', 'tone' => 'success']);
    }

    /** @return array<int, string> what this entry can be issued to: the user's academies' vehicles or generators (plus the edited entry's own), or a department */
    private function targetOptions(FuelQuery $query): array
    {
        $allowed = StaffAcademies::of(auth()->user());

        return match ($this->issueTo) {
            'Vehicles' => $query->vehicleOptions($allowed, $this->currentTarget),
            'Generators' => $query->generatorOptions($allowed, $this->currentTarget),
            'Others' => $query->departmentOptions(),
            default => [],
        };
    }

    public function render(FuelQuery $query)
    {
        $allowed = StaffAcademies::of(auth()->user());
        $targets = $this->targetOptions($query);
        $choosable = $this->targetId !== null && (isset($targets[$this->targetId]) || $this->targetId === $this->currentTarget);
        if ($this->currentTarget !== null && ! isset($targets[$this->currentTarget])) {
            $targets[$this->currentTarget] = 'No. '.$this->currentTarget.' (inactive)';
        }
        $station = $this->stationId ? $query->findStation($this->stationId, $allowed) : null;

        return view('livewire.fuel.entry-form', [
            'stations' => $query->stationOptions($allowed),
            'targets' => $targets,
            'station' => $station,
            // only for a vehicle the person may choose (security review S10)
            'lastOdometer' => $this->issueType === '2' && $this->issueTo === 'Vehicles' && $choosable ? $query->lastOdometer($this->targetId, $this->entryId, $this->addedAt) : null,
            // only for a station of the person's academies ($station is null for any other id the page is sent)
            'lastPump' => $this->issueType === '1' && $station ? $query->lastPumpMeter((int) $this->stationId, $this->entryId, $this->addedAt) : null,
        ])->title($this->entryId ? 'Edit fuel entry' : 'Record fuel');
    }
}
