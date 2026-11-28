<?php

namespace App\Livewire\Conductor;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Conductor\ConductorQuery;
use App\Rules\StorableText;
use App\Services\Conductor\ConductorRefused;
use App\Services\Conductor\Conductors;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The conductor lists (CI3 conductor + conductor_listing, discontinued_conductor + its listing): the user's academies;
 * filters academy, approval, on a vehicle (active list; the vehicle table's truth, CN2) and a keyword; discontinue with a
 * reason; delete an unapproved conductor with a remark (CN4); Continue on the discontinued list (CN1).
 */
#[Layout('layouts.app')]
class ConductorList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    /** 'active' or 'discontinued' (the route's). */
    #[Locked]
    public string $status = 'active';

    #[Url]
    public ?int $academy = null;

    #[Url]
    public string $approval = '';

    #[Url]
    public string $assigned = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Locked]
    public ?int $pendingId = null;

    #[Locked]
    public ?string $pendingAction = null;

    public string $reason = '';

    public string $remark = '';

    protected function authorizeAccess(): void
    {
        ConductorAccess::authorize($this->status === 'active' ? 'conductor' : 'discontinued_conductor');
    }

    public function mount(string $status = 'active'): void
    {
        abort_unless(in_array($status, ['active', 'discontinued'], true), 404);
        $this->status = $status;
        $this->authorizeAccess();
    }

    public function updated(string $property): void
    {
        if (! in_array($property, ['reason', 'remark'], true)) {
            $this->resetPage();
        }
    }

    private function row(int $id): object
    {
        return app(ConductorQuery::class)->find($id, ConductorAccess::academies()) ?? abort(404);
    }

    public function confirmDiscontinue(int $id): void
    {
        abort_unless($this->status === 'active' && ConductorAccess::canDiscontinue(), 403);
        $row = $this->row($id);
        abort_unless((int) $row->status === 1, 404);
        [$this->pendingId, $this->pendingAction, $this->reason] = [$id, 'discontinue', ''];
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'conductor-discontinue');
    }

    public function discontinue(Conductors $conductors): void
    {
        abort_unless($this->status === 'active' && ConductorAccess::canDiscontinue() && $this->pendingAction === 'discontinue', 403);
        $this->row($this->pendingId ?? abort(404));
        $this->validate(['reason' => ['required', 'string', 'max:100', new StorableText]], ['reason.required' => 'Say why the conductor is discontinued.']);
        $this->finish(fn () => $conductors->discontinue($this->pendingId, $this->reason, (int) auth()->id()), 'conductor-discontinue', 'Conductor discontinued.');
    }

    public function confirmDelete(int $id): void
    {
        ConductorAccess::authorize('delete_conductor');
        $row = $this->row($id);
        abort_if((int) $row->conductor_approval_status === 1 || (int) $row->is_deleted === 1, 404);
        [$this->pendingId, $this->pendingAction, $this->remark] = [$id, 'delete', ''];
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'conductor-delete');
    }

    public function delete(Conductors $conductors): void
    {
        ConductorAccess::authorize('delete_conductor');
        abort_unless($this->pendingAction === 'delete', 403);
        $this->row($this->pendingId ?? abort(404));
        $this->validate(['remark' => ['required', 'string', 'max:255', new StorableText]], ['remark.required' => 'Say why the conductor is deleted.']);
        $this->finish(fn () => $conductors->delete($this->pendingId, $this->remark, (int) auth()->id(), ConductorAccess::canDiscontinue()), 'conductor-delete', 'Conductor deleted.');
    }

    private function finish(callable $work, string $modal, string $done): void
    {
        try {
            $work();
        } catch (ConductorRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        } finally {
            $this->dispatch('close-modal', $modal);
        }
        $this->pendingId = $this->pendingAction = null;
        $this->dispatch('toast', message: $done, tone: 'success');
    }

    public function render(ConductorQuery $query)
    {
        $academies = ConductorAccess::academies();
        $choices = $query->academyChoices($academies);
        $f = ['status' => $this->status === 'active' ? 1 : 0, 'academy' => $this->academy !== null && isset($choices[$this->academy]) ? $this->academy : null,
            'approval' => in_array($this->approval, ['0', '1'], true) ? (int) $this->approval : null,
            'assigned' => $this->status === 'active' && in_array($this->assigned, ['yes', 'no'], true) ? $this->assigned : null, 'search' => $this->search];

        return view('livewire.conductor.conductor-list', [
            'rows' => $query->list($academies, $f)->paginate(ConductorQuery::PER_PAGE),
            'academies' => $choices,
            'exportQuery' => array_filter(['academy' => $f['academy'], 'approval' => $f['approval']], fn ($v) => $v !== null),
            'canAdd' => ConductorAccess::allows('add_conductor'),
            'canEdit' => ConductorAccess::allows('edit_conductor'),
            'canView' => ConductorAccess::allows('view_conductor'),
            'canCsv' => ConductorAccess::allows('download_conductor'),
            'canDiscontinue' => ConductorAccess::canDiscontinue(),
            'canDelete' => ConductorAccess::allows('delete_conductor'),
            'canContinue' => ConductorAccess::canContinue(),
            'canAssign' => ConductorAccess::allows('assign_conductor'),
            'pending' => $this->pendingId !== null ? $query->find($this->pendingId, $academies) : null,
        ])->title($this->status === 'active' ? 'Conductors' : 'Discontinued conductors');
    }
}
