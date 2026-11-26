<?php

namespace App\Livewire\Software;

use App\Queries\Software\SoftwareQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Roles listing (CI3 Software::roles + roles_listing). */
#[Layout('layouts.app')]
#[Title('Roles')]
class RoleList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('menu', 'roles');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(SoftwareQuery $query)
    {
        return view('livewire.software.role-list', [
            'rows' => $query->roles($this->search)->paginate(SoftwareQuery::PER_PAGE),
            'canAdd' => Gate::allows('menu', 'add_role'),
            'canEdit' => Gate::allows('menu', 'update_role'),
        ]);
    }
}
