<?php

namespace App\Livewire\Installments;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Rules\StorableText;
use App\Services\Installments\AdvanceRefused;
use App\Services\Installments\Reasons;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Advance reasons (CI3 Installments::add_reason + save_reason + list_reason + delete_reason): needs `edit_installments` (CI3 checked nothing). */
#[Layout('layouts.app')]
#[Title('Advance reasons')]
class ReasonList extends Component
{
    use ReauthorizesOnUpdate;

    public string $type = '';

    public string $reason = '';

    #[Locked]
    public ?int $pendingId = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        AdvanceAccess::authorize('edit_installments');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function add(Reasons $reasons): void
    {
        AdvanceAccess::authorize('edit_installments');
        $this->validate(['type' => ['required', Rule::in(array_keys(Reasons::TYPES))], 'reason' => ['required', 'string', 'max:255', new StorableText]]);
        $reasons->add($this->type, $this->reason, (int) auth()->id());
        $this->reset('reason');
        $this->dispatch('toast', message: 'Reason added.', tone: 'success');
    }

    public function confirmDelete(int $id): void
    {
        AdvanceAccess::authorize('edit_installments');
        abort_unless(DB::table('installment_reasons')->where('id', $id)->exists(), 404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'reason-delete');
    }

    public function delete(Reasons $reasons): void
    {
        AdvanceAccess::authorize('edit_installments');
        try {
            $reasons->delete($this->pendingId ?? abort(404));
        } catch (AdvanceRefused $e) {
            $this->pendingId = null;
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Reason deleted.', tone: 'success');
    }

    public function render()
    {
        return view('livewire.installments.reason-list', [
            'reasons' => DB::table('installment_reasons as r')->orderBy('r.type')->orderBy('r.reason')
                ->get(['r.*', DB::raw('(SELECT COUNT(*) FROM installments i WHERE i.reason_id = r.id) as uses')]),
            'pending' => $this->pendingId ? DB::table('installment_reasons')->where('id', $this->pendingId)->value('reason') : null,
        ]);
    }
}
