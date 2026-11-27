<?php

namespace App\Livewire\Battery;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Battery\BatteryQuery;
use App\Services\Battery\Batteries;
use App\Support\LegacyUploads;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One battery with its change history (CI3 view_battery + the log popup view_log_by_battery_id): CI3's history
 * popup showed to anyone with the list, so the page needs `battery`; limited to the user's academies.
 */
#[Layout('layouts.app')]
class BatteryShow extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public int $batteryId;

    protected function authorizeAccess(): void
    {
        BatteryAccess::authorize('battery');
        app(BatteryQuery::class)->find($this->batteryId, BatteryAccess::academies()) ?? abort(404);
    }

    public function mount(int $battery): void
    {
        $this->batteryId = $battery;
        $this->authorizeAccess();
    }

    public function render(BatteryQuery $query, LegacyUploads $uploads)
    {
        $b = $query->find($this->batteryId, BatteryAccess::academies()) ?? abort(404);
        $history = $query->history($this->batteryId);
        // the vehicle's other active batteries (BT1: 80 vehicles have two or more today)
        $others = (int) $b->status === 1 ? $query->list(BatteryAccess::academies(), ['vehicle' => (int) $b->vehicle_id])->where('b.battery_id', '!=', $this->batteryId)->get() : collect();
        $staff = $query->staffNames(collect([$b->created_by])->merge($history->pluck('created_by')));

        return view('livewire.battery.battery-show', [
            'b' => $b,
            'history' => $history,
            'others' => $others,
            'staff' => $staff,
            'hasDocument' => $uploads->isStored(BatteryForm::FOLDER, $b->battery_document),
            'logDocuments' => $history->mapWithKeys(fn ($l) => [$l->id => $uploads->isStored(BatteryForm::FOLDER, $l->battery_document)])->all(),
            'needsReason' => Batteries::needsReason((string) $b->purchase_date),
            'canEdit' => BatteryAccess::canEdit(),
        ])->title('Battery · '.$b->rc_number);
    }
}
