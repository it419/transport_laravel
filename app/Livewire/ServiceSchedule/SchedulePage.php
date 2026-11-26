<?php

namespace App\Livewire\ServiceSchedule;

use App\Queries\ServiceSchedule\ServiceScheduleQuery;
use App\Services\ServiceSchedule\ServiceSchedules;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Service, greasing and washing intervals per vehicle, a category at a time (CI3 ServiceSchedule::index + save). Only
 * vehicles of the user's academies are listed and saved (admins: all; H7).
 */
#[Layout('layouts.app')]
#[Title('Service schedule')]
class SchedulePage extends Component
{
    /** CI3's menu group for Service Schedule: its slug "index" is shared with four other modules (decision SS1). */
    public const GROUP = 52;

    #[Url(as: 'category')]
    public ?int $categoryId = null;

    /** @var array<int, array<string, string>> vehicle_id => interval column => the typed value ('' = not set) */
    public array $intervals = [];

    /** @var array<string, string> the "apply to all" row (SS5) */
    public array $fill = [];

    /** True after "apply to all" until Save; the page asks before leaving or switching category with unsaved changes. */
    public bool $unsaved = false;

    public function mount(ServiceScheduleQuery $query): void
    {
        Gate::authorize('menu', ['index', self::GROUP]);
        $this->load($query);
    }

    public function updatedCategoryId(ServiceScheduleQuery $query): void
    {
        $this->resetValidation();
        $this->fill = [];
        $this->load($query);
        $this->dispatch('schedule-clean');
    }

    /** Fills one column for every vehicle listed; nothing is saved until Save (SS5). */
    public function applyToAll(string $column): void
    {
        abort_unless(in_array($column, ServiceScheduleQuery::INTERVALS, true), 404);
        foreach (array_keys($this->intervals) as $vehicleId) {
            $this->intervals[$vehicleId][$column] = (string) ($this->fill[$column] ?? '');
        }
        $this->unsaved = true;
    }

    public function save(ServiceSchedules $schedules, ServiceScheduleQuery $query): void
    {
        Gate::authorize('menu', 'save_service_schedule');
        abort_if($this->categoryId === null, 404);

        $rules = [];
        foreach ($this->intervals as $vehicleId => $values) {
            foreach (ServiceScheduleQuery::INTERVALS as $column) {
                $rules["intervals.{$vehicleId}.{$column}"] = ['nullable', 'integer', 'min:0', 'max:1000000'];
            }
        }
        $this->validate($rules, ['*.integer' => 'Use a whole number.', '*.min' => 'Use 0 or more.', '*.max' => 'Use at most 1,000,000.'], ['intervals.*.*' => 'interval']);

        $rows = array_map(fn (array $values) => array_map(fn ($v) => $v === '' || $v === null ? null : (int) $v, $values), $this->intervals);
        $saved = $schedules->save($this->categoryId, $rows, $query->academiesOf(auth()->user()));
        $this->load($query);
        $this->dispatch('schedule-clean');
        $this->dispatch('toast', message: "Service schedule saved for {$saved} vehicles.", tone: 'success');
    }

    public function render(ServiceScheduleQuery $query)
    {
        $academies = $query->academiesOf(auth()->user());
        $vehicles = $this->categoryId === null ? [] : $query->vehiclesForCategory($this->categoryId, $academies);
        $unset = count(array_filter($vehicles, fn ($v) => collect(ServiceScheduleQuery::INTERVALS)->every(fn ($c) => $v->{$c} === null)));
        // Limited like the due lists the figures link to (SS9).
        $overdue = $this->categoryId === null ? null : $query->overdueCounts($this->categoryId, $academies);

        return view('livewire.service-schedule.schedule-page', [
            'categories' => $query->categories(),
            'vehicles' => $vehicles,
            'unset' => $unset,
            'overdue' => $overdue,
            'canSave' => Gate::allows('menu', 'save_service_schedule'),
            'canSeeDue' => fn (string $type) => Gate::allows('menu', ['due_list/'.$type, self::GROUP]),
        ]);
    }

    private function load(ServiceScheduleQuery $query): void
    {
        $this->intervals = [];
        $this->unsaved = false;
        if ($this->categoryId === null) {
            return;
        }
        foreach ($query->vehiclesForCategory($this->categoryId, $query->academiesOf(auth()->user())) as $vehicle) {
            foreach (ServiceScheduleQuery::INTERVALS as $column) {
                $this->intervals[$vehicle->vehicle_id][$column] = $vehicle->{$column} === null ? '' : (string) $vehicle->{$column};
            }
        }
    }
}
