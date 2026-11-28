<?php

namespace App\Livewire\Driver;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Driver\DriverQuery;
use App\Services\Driver\DriverRefused;
use App\Services\Driver\RecordFixes;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * DR3, admins only (CI3 Driver::unassign_driver_conductor, an unlinked page that checked nothing): the active drivers
 * and conductors marked assigned while no contract vehicle has them; clearing a flag after a confirm, recorded in
 * lv_record_changes. Someone really on a vehicle is refused (take him off the vehicle instead, so it is freed and logged).
 */
#[Layout('layouts.app')]
#[Title('Assigned flags')]
class FixFlags extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?string $pendingType = null;

    #[Locked]
    public ?int $pendingId = null;

    protected function authorizeAccess(): void
    {
        DriverAccess::authorize('driver');
        abort_unless(DriverAccess::isAdmin(), 403);
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function confirmClear(string $type, int $id): void
    {
        abort_unless(isset(RecordFixes::PEOPLE[$type]), 404);
        [$this->pendingType, $this->pendingId] = [$type, $id];
        $this->dispatch('open-modal', 'flag-clear');
    }

    public function clear(RecordFixes $fixes): void
    {
        $type = $this->pendingType ?? abort(404);
        try {
            $fixes->clearAssignFlag($type, $this->pendingId ?? abort(404), (int) auth()->id());
        } catch (DriverRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        } finally {
            $this->pendingType = $this->pendingId = null;
            $this->dispatch('close-modal', 'flag-clear');
        }
        $this->dispatch('toast', message: 'Assigned flag cleared and recorded.', tone: 'success');
    }

    public function render(DriverQuery $query)
    {
        $people = $query->staleFlags();

        return view('livewire.driver.fix-flags', [
            'people' => $people,
            'pending' => $this->pendingType !== null ? collect($people)->first(fn ($p) => $p->type === $this->pendingType && (int) $p->id === $this->pendingId) : null,
            'fixes' => RecordChanges::latest(['driver', 'conductor'], RecordChanges::FIX),
        ]);
    }
}
