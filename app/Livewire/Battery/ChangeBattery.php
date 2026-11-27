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
 * Change a battery (CI3 change_battery + changebattery): the active battery of a vehicle of the user's academies is
 * logged and replaced; a reason is required when it is less than 1.5 years old; the new document is optional.
 */
#[Layout('layouts.app')]
class ChangeBattery extends Component
{
    use ReauthorizesOnUpdate;
    use WithFileUploads;

    #[Locked]
    public int $batteryId;

    public ?int $modelId = null;

    public ?int $makeId = null;

    public string $odoMeter = '';

    public string $purchaseDate = '';

    public string $serial = '';

    public string $reason = '';

    /** @var TemporaryUploadedFile|null */
    public $document = null;

    protected function authorizeAccess(): void
    {
        BatteryAccess::authorizeEdit();
        $b = app(BatteryQuery::class)->find($this->batteryId, BatteryAccess::academies()) ?? abort(404);
        abort_if((int) $b->status !== 1, 404); // only an active battery is changed
    }

    public function mount(int $battery): void
    {
        $this->batteryId = $battery;
        $this->authorizeAccess();
    }

    private function old(): object
    {
        return app(BatteryQuery::class)->find($this->batteryId, BatteryAccess::academies()) ?? abort(404);
    }

    protected function rules(): array
    {
        $query = app(BatteryQuery::class);
        $needsReason = Batteries::needsReason((string) $this->old()->purchase_date);

        return [
            'modelId' => ['required', 'integer', Rule::in(array_keys($query->modelChoices()))],
            'makeId' => ['required', 'integer', Rule::in(array_keys($query->makeChoices()))],
            'odoMeter' => ['required', 'integer', 'min:0', 'max:9999999'],
            'purchaseDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'serial' => ['required', 'string', 'max:100', new StorableText],
            'reason' => [$needsReason ? 'required' : 'nullable', 'string', 'max:1000', new StorableText],
            'document' => ['nullable', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:pdf,jpg,jpeg,png', new AllowedDocument],
        ];
    }

    protected function messages(): array
    {
        return ['reason.required' => 'This battery is less than 1.5 years old: give the reason for changing it.',
            'odoMeter.integer' => 'The odometer reading is a whole number of kilometres.', 'purchaseDate.before_or_equal' => 'The purchase date cannot be in the future.'];
    }

    protected function validationAttributes(): array
    {
        return ['modelId' => 'battery model', 'makeId' => 'battery make', 'odoMeter' => 'odometer reading', 'serial' => 'serial number', 'reason' => 'reason'];
    }

    public function save(Batteries $batteries, LegacyUploads $uploads)
    {
        $this->authorizeAccess();
        $this->validate();
        $guard = 'battery-change-saved:'.$this->getId();
        if (! Cache::add($guard, true, 300)) {
            return redirect()->route('battery.show', $this->batteryId); // Save pressed twice: one change
        }
        $stored = null;
        try {
            $stored = $this->document ? $uploads->store($this->document, BatteryForm::FOLDER) : null;
            $batteries->change($this->batteryId, ['battery_model_id' => $this->modelId, 'battery_make_id' => $this->makeId, 'odo_meter' => $this->odoMeter,
                'purchase_date' => $this->purchaseDate, 'battery_serial_number' => $this->serial, 'battery_document' => $stored, 'reason' => $this->reason], (int) auth()->id());
        } catch (Throwable $e) {
            if ($stored !== null) {
                $uploads->delete(BatteryForm::FOLDER, $stored);
            }
            Cache::forget($guard);
            if ($e instanceof BatteryRefused) {
                $this->addError(match (true) {
                    str_contains($e->getMessage(), 'serial') => 'serial',
                    str_contains($e->getMessage(), 'reason') => 'reason',
                    default => 'serial',
                }, $e->getMessage());

                return null;
            }
            if ($e instanceof RecordNotFoundException) {
                abort(404);
            }

            throw $e;
        }

        return redirect()->route('battery.show', $this->batteryId)->with('toast', ['message' => 'Battery changed; the old one is in its history.', 'tone' => 'success']);
    }

    public function render(BatteryQuery $query)
    {
        $old = $this->old();

        return view('livewire.battery.change-battery', [
            'old' => $old,
            'needsReason' => Batteries::needsReason((string) $old->purchase_date),
            'models' => $query->modelChoices(),
            'makes' => $query->makeChoices(),
        ])->title('Change battery · '.$old->rc_number);
    }
}
