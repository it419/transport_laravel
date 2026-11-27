<?php

namespace App\Livewire\Gps;

use App\Services\Gps\GpsAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** GPS Access Control: staff who see all vehicles or a list (CI3 Gpsaccess::gps_access, remove). */
#[Layout('layouts.app')]
#[Title('GPS access')]
class AccessList extends Component
{
    /** The staff member the confirm dialog acts on; set only by confirmRemove() after its checks. */
    #[Locked]
    public ?int $pendingId = null;

    public function mount(): void
    {
        Gate::authorize('menu', 'gps_access');
    }

    public function confirmRemove(int $staffId): void
    {
        Gate::authorize('menu', 'deactivate_gps_access');
        DB::table('staff')->where('staff_id', $staffId)->exists() || abort(404);
        $this->pendingId = $staffId;
        $this->dispatch('open-modal', 'gps-access-remove');
    }

    public function remove(GpsAccess $access): void
    {
        Gate::authorize('menu', 'deactivate_gps_access');
        $access->remove($this->pendingId ?? abort(404));
        $this->pendingId = null;
        $this->dispatch('toast', message: 'GPS access removed.', tone: 'success');
    }

    public function render(GpsAccess $access)
    {
        $pending = $this->pendingId ? DB::table('staff')->where('staff_id', $this->pendingId)->first(['first_name', 'last_name']) : null;

        return view('livewire.gps.access-list', [
            'rows' => $access->holders(),
            'canAdd' => Gate::allows('menu', 'add_gps_access'),
            'canEdit' => Gate::allows('menu', 'update_gps_access'),
            'canRemove' => Gate::allows('menu', 'deactivate_gps_access'),
            'pending' => $pending,
        ]);
    }
}
