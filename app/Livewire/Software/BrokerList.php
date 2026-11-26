<?php

namespace App\Livewire\Software;

use App\Queries\Software\SoftwareQuery;
use App\Services\Software\BrokerCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Brokers listing (CI3 Software::brokers + broker_listing), with deactivate (CI3 change_status, slug delete_broker). */
#[Layout('layouts.app')]
#[Title('Brokers')]
class BrokerList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    /** The broker the confirm dialog acts on; set only by confirmDeactivate() after its checks. */
    #[Locked]
    public ?int $pendingId = null;

    public function mount(): void
    {
        Gate::authorize('menu', 'brokers');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function confirmDeactivate(int $id): void
    {
        Gate::authorize('menu', 'delete_broker');
        $this->active($id) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'broker-deactivate');
    }

    public function deactivate(BrokerCatalog $brokers): void
    {
        Gate::authorize('menu', 'delete_broker');
        $this->active($this->pendingId ?? abort(404)) ?? abort(404);
        $brokers->deactivate($this->pendingId);
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Broker deactivated.', tone: 'success');
    }

    public function render(SoftwareQuery $query)
    {
        return view('livewire.software.broker-list', [
            'rows' => $query->brokers($this->search)->paginate(SoftwareQuery::PER_PAGE),
            'canAdd' => Gate::allows('menu', 'add_broker'),
            'canEdit' => Gate::allows('menu', 'update_broker'),
            'canDeactivate' => Gate::allows('menu', 'delete_broker'),
            'pending' => $this->pendingId !== null ? $this->active($this->pendingId) : null,
        ]);
    }

    private function active(int $id): ?object
    {
        return DB::table('brokers')->where('broker_id', $id)->where('status', 1)->first();
    }
}
