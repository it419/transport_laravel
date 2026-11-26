<?php

namespace App\Livewire\StaffVan;

use App\Auth\StaffAcademies;
use App\Queries\StaffVan\StaffVanQuery;
use App\Rules\StorableText;
use App\Services\StaffVan\StaffVans;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add / edit a staff member who travels in a van (CI3 Staffvan::add_staffvan + save_staffvan + update_staffvan): the
 * same fields and choices as CI3 (SV1). Adding needs `add_staffvan` (CI3's save checked nothing), editing
 * `update_staffvan`, both only inside the user's academies (SV2).
 */
#[Layout('layouts.app')]
class StaffVanForm extends Component
{
    #[Locked]
    public ?int $entryId = null;

    /** The edited entry's own vehicle and stoppage, accepted even when no longer offered. */
    #[Locked]
    public ?int $currentVehicle = null;

    #[Locked]
    public ?int $currentStoppage = null;

    public ?int $academyId = null;

    public string $staffType = '';

    public string $employeeId = '';

    public string $empName = '';

    public ?int $vehicleId = null;

    public ?int $stoppageId = null;

    public function mount(StaffVanQuery $query, ?int $entry = null): void
    {
        if ($entry === null) {
            Gate::authorize('menu', 'add_staffvan');

            return;
        }
        Gate::authorize('menu', 'update_staffvan');
        $row = $query->find($entry, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->entryId = $entry;
        $this->academyId = (int) $row->academy_id;
        $this->staffType = (string) $row->staff_type;
        $this->employeeId = (string) $row->employee_id;
        $this->empName = (string) $row->emp_name;
        $this->vehicleId = $this->currentVehicle = (int) $row->vehicle_id ?: null;
        $this->stoppageId = $this->currentStoppage = (int) $row->stoppage_id ?: null;
    }

    /** @return array{academies: array<int, string>, vehicles: array<int, string>, stoppages: array<int, string>} */
    private function choices(StaffVanQuery $query): array
    {
        $allowed = StaffAcademies::of(auth()->user());
        $vehicles = $query->vehicleChoices($allowed);
        $stoppages = $query->stoppageChoices($allowed);
        if ($this->currentVehicle !== null && ! isset($vehicles[$this->currentVehicle])) {
            $vehicles[$this->currentVehicle] = trim((string) DB::table('vehicle')->where('vehicle_id', $this->currentVehicle)->value('rc_number')).' (no longer offered)';
        }
        if ($this->currentStoppage !== null && ! isset($stoppages[$this->currentStoppage])) {
            $stoppages[$this->currentStoppage] = trim((string) DB::table('stoppage')->where('stoppage_id', $this->currentStoppage)->value('stoppage_name')).' (no longer offered)';
        }

        return ['academies' => $query->academyChoices($allowed), 'vehicles' => $vehicles, 'stoppages' => $stoppages];
    }

    protected function rules(): array
    {
        $c = $this->choices(app(StaffVanQuery::class));

        return [
            'academyId' => ['required', 'integer', Rule::in(array_keys($c['academies']))],
            'staffType' => ['required', Rule::in(array_keys(StaffVanQuery::TYPES))],
            'employeeId' => ['required', 'string', 'max:100', new StorableText],
            'empName' => ['required', 'string', 'max:200', new StorableText],
            'vehicleId' => ['required', 'integer', Rule::in(array_keys($c['vehicles']))],
            'stoppageId' => ['required', 'integer', Rule::in(array_keys($c['stoppages']))],
        ];
    }

    protected function messages(): array
    {
        return ['academyId.in' => 'Choose one of your academies.', 'vehicleId.in' => 'Choose a vehicle of your academies.', 'stoppageId.in' => 'Choose a stoppage of your academies.'];
    }

    protected function validationAttributes(): array
    {
        return ['academyId' => 'academy', 'staffType' => 'staff type', 'employeeId' => 'employee ID', 'empName' => 'staff name', 'vehicleId' => 'vehicle', 'stoppageId' => 'stoppage'];
    }

    public function save(StaffVans $entries)
    {
        Gate::authorize('menu', $this->entryId === null ? 'add_staffvan' : 'update_staffvan');
        $this->validate();
        $fields = ['academy_id' => (int) $this->academyId, 'staff_type' => $this->staffType, 'employee_id' => trim($this->employeeId),
            'emp_name' => trim($this->empName), 'vehicle_id' => (int) $this->vehicleId, 'stoppage_id' => (int) $this->stoppageId];

        if ($this->entryId !== null) {
            app(StaffVanQuery::class)->find($this->entryId, StaffAcademies::of(auth()->user())) ?? abort(404);
            try {
                $entries->update($this->entryId, $fields);
            } catch (RecordNotFoundException) {
                abort(404);
            }

            return redirect()->route('staffvan.index')->with('toast', ['message' => 'Entry updated.', 'tone' => 'success']);
        }

        // Save pressed twice: one entry per form.
        if (! Cache::add('staffvan-form-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('staffvan.index');
        }
        try {
            $entries->create($fields, (int) auth()->id());
        } catch (\Throwable $e) {
            Cache::forget('staffvan-form-saved:'.$this->getId()); // the next press may try again

            throw $e;
        }

        return redirect()->route('staffvan.index')->with('toast', ['message' => 'Entry saved.', 'tone' => 'success']);
    }

    public function render(StaffVanQuery $query)
    {
        return view('livewire.staff-van.staff-van-form', $this->choices($query))
            ->title($this->entryId ? 'Edit staff in van' : 'Add staff in van');
    }
}
