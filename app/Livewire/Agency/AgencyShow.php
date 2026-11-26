<?php

namespace App\Livewire\Agency;

use App\Queries\Agency\AgencyQuery;
use App\Services\Agency\Agencies;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** An agency's page (CI3 Agency::view_agency + verify_agency): its details and where it is used; Approve / Unapprove after a confirm dialog (AG1). */
#[Layout('layouts.app')]
class AgencyShow extends Component
{
    #[Locked]
    public int $agencyId;

    /** The approval the open dialog sets; set only by confirmApproval() after its check. */
    #[Locked]
    public bool $pendingApproved = true;

    public function mount(int $agency, AgencyQuery $query): void
    {
        Gate::authorize('menu', ['view_agency', AgencyList::GROUP]);
        $query->find($agency) ?? abort(404);
        $this->agencyId = $agency;
    }

    public function confirmApproval(bool $approved): void
    {
        Gate::authorize('menu', ['verify_agency', AgencyList::GROUP]);
        $this->pendingApproved = $approved;
        $this->dispatch('open-modal', 'agency-approval');
    }

    public function setApproval(Agencies $agencies): void
    {
        Gate::authorize('menu', ['verify_agency', AgencyList::GROUP]);
        try {
            $agencies->setApproval($this->agencyId, $this->pendingApproved);
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->dispatch('toast', message: $this->pendingApproved ? 'Agency approved.' : 'Agency unapproved.', tone: 'success');
    }

    public function render(AgencyQuery $query)
    {
        Gate::authorize('menu', ['view_agency', AgencyList::GROUP]);
        $agency = $query->find($this->agencyId) ?? abort(404);

        return view('livewire.agency.agency-show', [
            'agency' => $agency,
            'bankName' => $query->bankChoices()[$agency->bank_name] ?? $agency->bank_name,
            'uses' => $query->uses($this->agencyId),
            'canEdit' => AgencyList::allows('add_agency') || AgencyList::allows('edit_agency'),
            'canApprove' => AgencyList::allows('verify_agency'),
        ])->title($agency->agency_name);
    }
}
