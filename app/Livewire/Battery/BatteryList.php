<?php

namespace App\Livewire\Battery;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Battery\BatteryQuery;
use App\Services\Battery\Batteries;
use App\Services\Battery\BatteryRefused;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The battery list (CI3 battery + battery_listing): active batteries of the user's academies; filters academy,
 * vehicle, model, make, keyword and "two active batteries" (BT1); approve / unapprove while not approved, after a
 * confirm dialog.
 */
#[Layout('layouts.app')]
#[Title('Batteries')]
class BatteryList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Url]
    public ?int $academy = null;

    #[Url]
    public ?int $vehicle = null;

    #[Url]
    public ?int $model = null;

    #[Url]
    public ?int $make = null;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public bool $doubles = false;

    #[Locked]
    public ?int $pendingId = null;

    #[Locked]
    public ?int $pendingStatus = null;

    protected function authorizeAccess(): void
    {
        BatteryAccess::authorize('battery');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /**
     * The list's filters from a request's query (the CSV and the print page use the list's own): an academy only when
     * it is one of the user's; the query limits everything else to the user's academies.
     *
     * @return array{academy: ?int, vehicle: ?int, model: ?int, make: ?int, search: ?string, doubles: bool}
     */
    public static function filters(array $input, array $academyChoices): array
    {
        $int = fn (string $key) => is_scalar($input[$key] ?? null) && ctype_digit((string) $input[$key]) ? (int) $input[$key] : null;
        $academy = $int('academy');

        return [
            'academy' => $academy !== null && isset($academyChoices[$academy]) ? $academy : null,
            'vehicle' => $int('vehicle'), 'model' => $int('model'), 'make' => $int('make'),
            'search' => is_string($input['q'] ?? null) ? mb_substr(trim($input['q']), 0, 100) : null,
            'doubles' => filter_var($input['doubles'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public function confirmApproval(BatteryQuery $query, int $id, int $status): void
    {
        BatteryAccess::authorize('approve_battery');
        abort_unless(in_array($status, [1, 2], true), 404);
        $row = $query->find($id, BatteryAccess::academies()) ?? abort(404);
        abort_if((int) $row->battery_approval_status === 1 || (int) $row->status !== 1, 404);
        [$this->pendingId, $this->pendingStatus] = [$id, $status];
        $this->dispatch('open-modal', 'battery-approval');
    }

    public function approve(BatteryQuery $query, Batteries $batteries): void
    {
        BatteryAccess::authorize('approve_battery');
        $query->find($this->pendingId ?? abort(404), BatteryAccess::academies()) ?? abort(404);
        try {
            $batteries->setApproval($this->pendingId, $this->pendingStatus ?? abort(404));
        } catch (BatteryRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'warning');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        } finally {
            $status = $this->pendingStatus;
            $this->pendingId = $this->pendingStatus = null;
        }
        $this->dispatch('toast', message: $status === 1 ? 'Battery approved.' : 'Battery unapproved.', tone: 'success');
    }

    public function render(BatteryQuery $query)
    {
        $academies = BatteryAccess::academies();
        $academyChoices = $query->academyChoices($academies);
        $f = ['academy' => $this->academy !== null && isset($academyChoices[$this->academy]) ? $this->academy : null,
            'vehicle' => $this->vehicle, 'model' => $this->model, 'make' => $this->make, 'search' => $this->search, 'doubles' => $this->doubles];

        return view('livewire.battery.battery-list', [
            'rows' => $query->list($academies, $f)->paginate(BatteryQuery::PER_PAGE),
            'academies' => $academyChoices,
            'vehicles' => $query->batteryVehicleChoices($academies),
            'models' => $query->modelChoices(),
            'makes' => $query->makeChoices(),
            'exportQuery' => array_filter(['academy' => $f['academy'], 'vehicle' => $this->vehicle, 'model' => $this->model, 'make' => $this->make,
                'q' => trim($this->search) ?: null, 'doubles' => $this->doubles ? 1 : null]),
            'canAdd' => BatteryAccess::allows('add_battery'),
            'canEdit' => BatteryAccess::canEdit(),
            'canApprove' => BatteryAccess::allows('approve_battery'),
            'canCsv' => BatteryAccess::allows('battery_csv_download'),
            'isAdmin' => BatteryAccess::isAdmin(),
            'pending' => $this->pendingId !== null ? $query->find($this->pendingId, $academies) : null,
        ]);
    }
}
