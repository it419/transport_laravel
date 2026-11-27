<?php

namespace App\Livewire\Battery;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Battery\BatteryQuery;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Every battery change of the user's academies (CI3 battery_change_performa + its listing), each with its voucher (BT2). */
#[Layout('layouts.app')]
#[Title('Battery changes')]
class ChangeList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Url]
    public ?int $vehicle = null;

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

    public function render(BatteryQuery $query)
    {
        $academies = BatteryAccess::academies();

        return view('livewire.battery.change-list', [
            'rows' => $query->changes($academies, $this->vehicle)->paginate(BatteryQuery::PER_PAGE),
            'vehicles' => $query->changedVehicleChoices($academies),
        ]);
    }
}
