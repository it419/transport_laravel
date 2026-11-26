<?php

namespace App\Livewire\Software;

use App\Queries\Software\SoftwareQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Banks listing (CI3 Software::banks + banks_listing). */
#[Layout('layouts.app')]
#[Title('Banks')]
class BankList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('menu', 'banks');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(SoftwareQuery $query)
    {
        return view('livewire.software.bank-list', [
            'rows' => $query->banks($this->search)->paginate(SoftwareQuery::PER_PAGE),
            'canAdd' => Gate::allows('menu', 'add_bank'),
            'canEdit' => Gate::allows('menu', 'update_bank'),
        ]);
    }
}
