<?php

namespace App\Livewire\Battery;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Battery\BatteryQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Battery\Batteries;
use App\Services\Battery\BatteryRefused;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Add / edit a battery (CI3 add_battery + savebattery / updatebattery): a vehicle of the user's academies with no
 * active battery (BT1), every field required as CI3's form, the document required on add and kept on edit unless
 * replaced; edit only while the battery is active and not approved.
 */
#[Layout('layouts.app')]
class BatteryForm extends Component
{
    use ReauthorizesOnUpdate;
    use WithFileUploads;

    public const FOLDER = 'battery/battery_document';

    #[Locked]
    public ?int $batteryId = null;

    /** @var array{vehicle: ?int, model: ?int, make: ?int, document: ?string} the edited battery's own choices, offered even when no longer active */
    #[Locked]
    public array $current = ['vehicle' => null, 'model' => null, 'make' => null, 'document' => null];

    public ?int $vehicleId = null;

    public ?int $modelId = null;

    public ?int $makeId = null;

    public string $odoMeter = '';

    public string $purchaseDate = '';

    public string $serial = '';

    /** @var TemporaryUploadedFile|null */
    public $document = null;

    protected function authorizeAccess(): void
    {
        if ($this->batteryId === null) {
            BatteryAccess::authorize('add_battery');

            return;
        }
        BatteryAccess::authorizeEdit();
        app(BatteryQuery::class)->find($this->batteryId, BatteryAccess::academies()) ?? abort(404);
    }

    public function mount(BatteryQuery $query, ?int $battery = null): void
    {
        $this->batteryId = $battery;
        $this->authorizeAccess();
        if ($battery === null) {
            return;
        }
        $b = $query->find($battery, BatteryAccess::academies());
        if ((int) $b->status !== 1 || (int) $b->battery_approval_status === 1) {
            session()->flash('toast', ['message' => (int) $b->status !== 1 ? 'Only an active battery can be edited.' : 'An approved battery cannot be edited; use Change battery to replace it.', 'tone' => 'warning']);
            $this->redirectRoute('battery.show', $battery);

            return;
        }
        $this->vehicleId = (int) $b->vehicle_id;
        $this->modelId = (int) $b->battery_model_id ?: null;
        $this->makeId = (int) $b->battery_make_id ?: null;
        $this->odoMeter = (string) $b->odo_meter;
        $this->purchaseDate = (string) $b->purchase_date;
        $this->serial = (string) $b->battery_serial_number;
        $this->current = ['vehicle' => $this->vehicleId, 'model' => $this->modelId, 'make' => $this->makeId,
            'document' => trim((string) $b->battery_document) !== '' ? (string) $b->battery_document : null];
    }

    protected function rules(): array
    {
        $query = app(BatteryQuery::class);

        return [
            'vehicleId' => ['required', 'integer', Rule::in(array_keys($query->vehicleChoices(BatteryAccess::academies(), $this->current['vehicle'])))],
            'modelId' => ['required', 'integer', Rule::in(array_keys($query->modelChoices($this->current['model'])))],
            'makeId' => ['required', 'integer', Rule::in(array_keys($query->makeChoices($this->current['make'])))],
            'odoMeter' => ['required', 'integer', 'min:0', 'max:9999999'],
            'purchaseDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'serial' => ['required', 'string', 'max:100', new StorableText],
            'document' => [$this->batteryId === null ? 'required' : 'nullable', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:pdf,jpg,jpeg,png', new AllowedDocument],
        ];
    }

    protected function messages(): array
    {
        return ['vehicleId.in' => 'Choose one of your academies\' active, approved trust vehicles.', 'odoMeter.integer' => 'The odometer reading is a whole number of kilometres.',
            'purchaseDate.before_or_equal' => 'The purchase date cannot be in the future.'];
    }

    protected function validationAttributes(): array
    {
        return ['vehicleId' => 'vehicle', 'modelId' => 'battery model', 'makeId' => 'battery make', 'odoMeter' => 'odometer reading', 'serial' => 'serial number'];
    }

    public function save(Batteries $batteries, LegacyUploads $uploads)
    {
        $this->authorizeAccess();
        $this->validate();
        $guard = 'battery-form-saved:'.$this->getId();
        if ($this->batteryId === null && ! Cache::add($guard, true, 300)) {
            return redirect()->route('battery.index'); // Save pressed twice: one battery
        }
        $stored = null;
        try {
            $stored = $this->document ? $uploads->store($this->document, self::FOLDER) : null;
            $f = ['vehicle_id' => $this->vehicleId, 'battery_model_id' => $this->modelId, 'battery_make_id' => $this->makeId, 'odo_meter' => $this->odoMeter,
                'purchase_date' => $this->purchaseDate, 'battery_serial_number' => $this->serial, 'battery_document' => $stored];
            $this->batteryId === null ? $batteries->add($f, (int) auth()->id()) : $batteries->update($this->batteryId, $f);
        } catch (Throwable $e) {
            if ($stored !== null) {
                $uploads->delete(self::FOLDER, $stored);
            }
            Cache::forget($guard);
            if ($e instanceof BatteryRefused) {
                $this->addError(str_contains($e->getMessage(), 'serial') ? 'serial' : 'vehicleId', $e->getMessage());

                return null;
            }
            if ($e instanceof RecordNotFoundException) {
                abort(404);
            }

            throw $e;
        }

        return $this->batteryId === null
            ? redirect()->route('battery.index')->with('toast', ['message' => 'Battery added.', 'tone' => 'success'])
            : redirect()->route('battery.show', $this->batteryId)->with('toast', ['message' => 'Battery saved.', 'tone' => 'success']);
    }

    public function render(BatteryQuery $query)
    {
        $academies = BatteryAccess::academies();
        $vehicles = $query->vehicleChoices($academies, $this->current['vehicle']);
        // BT1: the chosen vehicle's active battery (another than this one), with a way to change it instead
        $occupied = $this->vehicleId !== null && isset($vehicles[$this->vehicleId]) ? $query->activeOn($this->vehicleId, $this->batteryId) : null;

        return view('livewire.battery.battery-form', [
            'vehicles' => $vehicles,
            'models' => $query->modelChoices($this->current['model']),
            'makes' => $query->makeChoices($this->current['make']),
            'occupied' => $occupied !== null ? $query->find($occupied, $academies) : null,
            'canChange' => BatteryAccess::canEdit(),
        ])->title($this->batteryId ? 'Edit battery' : 'Add battery');
    }
}
