<?php

namespace App\Livewire\Strike;

use App\Auth\StaffAcademies;
use App\Queries\Strike\StrikeSettlementQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Strike\StrikeSettlements;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Strikes and their settlement (CI3 Strikesettlement::strike_settlement + listing + resolve). Only strikes of the staff
 * member's academies are listed, filtered and resolved (H7; admins: all); resolve checks the strike again on save.
 */
#[Layout('layouts.app')]
#[Title('Strikes and settlements')]
class StrikeList extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'zone')]
    public ?int $zoneId = null;

    #[Url(as: 'academy')]
    public ?int $academyId = null;

    /** '' (all), 'pending' or 'resolved' */
    #[Url]
    public string $status = '';

    /** Set only by confirmResolve() after its checks. */
    #[Locked]
    public ?int $resolvingId = null;

    public string $resolveRemarks = '';

    /** @var TemporaryUploadedFile|null */
    public $settlementDocument = null;

    public function mount(): void
    {
        Gate::authorize('menu', 'strike_settlement');
    }

    public function updated(string $property): void
    {
        if ($property === 'zoneId') {
            $this->academyId = null; // academies belong to a zone
        }
        if (in_array($property, ['zoneId', 'academyId', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function confirmResolve(StrikeSettlementQuery $query, int $id): void
    {
        Gate::authorize('menu', 'add_strike_settlement');
        $row = $query->find($id, StaffAcademies::of(auth()->user())) ?? abort(404);
        if ((int) $row->resolved_status !== 0) {
            $this->dispatch('toast', message: 'This strike is already resolved.', tone: 'info');

            return;
        }

        $this->reset('resolveRemarks', 'settlementDocument');
        $this->resetValidation();
        $this->resolvingId = $id;
        $this->dispatch('open-modal', 'resolve-strike');
    }

    public function saveResolve(StrikeSettlements $strikes, StrikeSettlementQuery $query): void
    {
        Gate::authorize('menu', 'add_strike_settlement');
        abort_if($this->resolvingId === null, 404);
        $query->find($this->resolvingId, StaffAcademies::of(auth()->user())) ?? abort(404); // still one of theirs
        $this->validate([
            'resolveRemarks' => ['required', 'string', 'max:5000', new StorableText],
            'settlementDocument' => ['required', 'file', 'max:'.LegacyUploads::MAX_KB, new AllowedDocument],
        ], [], ['resolveRemarks' => 'remarks', 'settlementDocument' => 'settlement document']);

        try {
            $strikes->resolve($this->resolvingId, $this->resolveRemarks, $this->settlementDocument, (int) auth()->id());
            $message = ['message' => 'Marked as resolved successfully', 'tone' => 'success'];
        } catch (RecordNotFoundException) {
            $message = ['message' => 'This strike was resolved by someone else meanwhile.', 'tone' => 'info'];
        }

        $this->resolvingId = null;
        $this->reset('resolveRemarks', 'settlementDocument');
        $this->dispatch('close-modal', 'resolve-strike');
        $this->dispatch('toast', ...$message);
    }

    public function render(StrikeSettlementQuery $query)
    {
        $resolved = match ($this->status) {
            'pending' => false,
            'resolved' => true,
            default => null,
        };

        $allowed = StaffAcademies::of(auth()->user());

        return view('livewire.strike.strike-list', [
            'rows' => $query->listing($allowed, $this->zoneId, $this->academyId, $resolved)->paginate(StrikeSettlementQuery::PER_PAGE),
            'zones' => $query->zoneOptions($allowed),
            'academies' => $query->academyOptions($allowed, $this->zoneId),
            'canManage' => Gate::allows('menu', 'add_strike_settlement'),
            'today' => now()->startOfDay(),
        ]);
    }
}
