<?php

namespace App\Livewire\Battery;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Battery\BatteryQuery;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Battery verification from the mobile app (CI3 battery_verification + its listing), with the match to the registered
 * battery (BT3). Admins only: CI3's slug was never in its menu table.
 */
#[Layout('layouts.app')]
#[Title('Battery verification')]
class VerificationList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Url]
    public ?int $academy = null;

    #[Url]
    public ?int $vehicle = null;

    #[Url]
    public string $verdict = '';

    protected function authorizeAccess(): void
    {
        BatteryAccess::authorize('battery');
        BatteryAccess::authorizeAdmin();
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
        $f = ['academy' => $this->academy, 'vehicle' => $this->vehicle, 'verdict' => $this->verdict ?: null];

        return view('livewire.battery.verification-list', [
            'rows' => $query->verifications(null, $f)->paginate(BatteryQuery::PER_PAGE),
            'counts' => $query->verdictCounts(null),
            'academies' => $query->academyChoices(null),
        ]);
    }
}
