<?php

namespace App\Livewire\Gps;

use App\Services\Gps\GpsAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Give a staff member GPS access: every vehicle, or a list (CI3 Gpsaccess::add + save). Opening needs add_gps_access,
 * saving update_gps_access, as in CI3. Saving replaces what they had.
 */
#[Layout('layouts.app')]
class AccessForm extends Component
{
    /** Set when editing one staff member (then the staff member cannot change). */
    #[Locked]
    public ?int $editing = null;

    /** Vehicles the staff member had when the form opened: kept offerable even if they left service since. */
    #[Locked]
    public array $current = [];

    public ?int $staffId = null;

    public bool $full = false;

    /** @var list<int|string> */
    public array $vehicleIds = [];

    public ?int $academy = null;

    public string $search = '';

    public function mount(GpsAccess $access, ?int $staff = null): void
    {
        Gate::authorize('menu', 'add_gps_access');
        if ($staff !== null) {
            DB::table('staff')->where('staff_id', $staff)->exists() || abort(404);
            $had = $access->of($staff);
            [$this->editing, $this->staffId, $this->full, $this->vehicleIds, $this->current] = [$staff, $staff, $had['full'], $had['vehicle_ids'], $had['vehicle_ids']];
        }
    }

    public function save(GpsAccess $access)
    {
        Gate::authorize('menu', 'update_gps_access');
        if ($this->editing !== null) {
            $this->staffId = $this->editing;
        }
        $allowed = array_values(array_unique([...array_map(fn ($v) => (int) $v->vehicle_id, $access->offerable()), ...$this->current]));
        $this->validate([
            // A new grant goes to active staff; one already given can be edited after they leave (review).
            'staffId' => ['required', 'integer', $this->editing !== null ? Rule::exists('staff', 'staff_id') : Rule::exists('staff', 'staff_id')->where('status', 1)],
            'vehicleIds' => [$this->full ? 'array' : 'required', 'array'],
            'vehicleIds.*' => ['integer', Rule::in($allowed)],
        ], [
            'vehicleIds.required' => 'Choose at least one vehicle, or give access to all vehicles.',
            'vehicleIds.*.in' => 'This vehicle is not active, approved and in service.',
        ], ['staffId' => 'staff member']);

        $access->save($this->staffId, $this->full, $this->full ? [] : $this->vehicleIds, (int) auth()->id());

        return redirect()->route('gps.access.index')->with('toast', ['message' => 'GPS access saved.', 'tone' => 'success']);
    }

    public function render(GpsAccess $access)
    {
        Gate::authorize('menu', 'add_gps_access'); // every re-render too: it lists staff and vehicles (review)
        $vehicles = $access->offerable();
        $known = array_map(fn ($v) => (int) $v->vehicle_id, $vehicles);
        foreach (array_diff($this->current, $known) as $gone) { // given before, since out of service: still shown
            $row = DB::table('vehicle as v')->leftJoin('academy as a', 'a.academy_id', '=', 'v.academy_id')->where('v.vehicle_id', $gone)
                ->first(['v.vehicle_id', 'v.rc_number', 'v.academy_id', 'a.academy']);
            if ($row) {
                $row->rc_number .= ' (out of service)';
                $vehicles[] = $row;
            }
        }

        $q = mb_strtolower(trim($this->search));
        $shown = array_values(array_filter($vehicles, fn ($v) => (! $this->academy || (int) $v->academy_id === $this->academy)
            && ($q === '' || str_contains(mb_strtolower((string) $v->rc_number), $q))));
        $selected = array_map('intval', $this->vehicleIds);

        return view('livewire.gps.access-form', [
            'vehicles' => $vehicles,
            'shown' => $shown,
            'selectedRows' => array_values(array_filter($vehicles, fn ($v) => in_array((int) $v->vehicle_id, $selected, true))),
            'staffOptions' => $this->editing ? [] : DB::table('staff')->where('status', 1)->orderBy('first_name')->orderBy('last_name')
                ->get(['staff_id', 'first_name', 'last_name', 'employee_id'])
                ->mapWithKeys(fn ($s) => [$s->staff_id => trim($s->first_name.' '.$s->last_name).($s->employee_id ? ' ('.$s->employee_id.')' : '')])->all(),
            'staffName' => $this->editing ? DB::table('staff')->where('staff_id', $this->editing)->selectRaw("TRIM(CONCAT(first_name, ' ', last_name)) AS n")->value('n') : null,
            'academies' => collect($vehicles)->filter(fn ($v) => $v->academy_id)->mapWithKeys(fn ($v) => [(int) $v->academy_id => trim((string) $v->academy)])->sort()->all(),
        ])->title($this->editing ? 'Edit GPS access' : 'Give GPS access');
    }
}
