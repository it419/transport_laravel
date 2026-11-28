<?php

namespace App\Livewire\Conductor;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Conductor\ConductorQuery;
use App\Services\Conductor\ConductorApprovals;
use App\Services\Conductor\ConductorAssignments;
use App\Services\Conductor\ConductorRefused;
use App\Services\Continue\ContinueRefused;
use App\Services\Continue\ContinueRequests;
use App\Support\LegacyUploads;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One conductor (CI3 view_conductor + verify_conductor + delete_assign_conductor + the continue request panel): details,
 * documents, the contract vehicle he is on, the app replacement he came from, a pending continue request (CN1, an admin
 * may cancel it); approve / unapprove for CI3's roles after a confirm dialog; taking him off his vehicle.
 */
#[Layout('layouts.app')]
class ConductorShow extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public int $conductorId;

    #[Locked]
    public ?string $pending = null;

    #[Locked]
    public bool $pendingApprove = true;

    protected function authorizeAccess(): void
    {
        ConductorAccess::authorize('view_conductor');
        $this->conductor();
    }

    public function mount(int $id): void
    {
        $this->conductorId = $id;
        $this->authorizeAccess();
    }

    private function conductor(): object
    {
        return app(ConductorQuery::class)->find($this->conductorId, ConductorAccess::academies()) ?? abort(404);
    }

    public function confirmApproval(bool $approve): void
    {
        abort_unless(ConductorAccess::canApprove(), 403);
        $c = $this->conductor();
        abort_unless((int) $c->status === 1 && (int) $c->is_deleted !== 1 && ((int) $c->conductor_approval_status === 1) !== $approve, 404);
        [$this->pending, $this->pendingApprove] = ['approval', $approve];
        $this->dispatch('open-modal', 'conductor-decision');
    }

    public function confirmUnassign(): void
    {
        ConductorAccess::authorize('delete_assign_conductor');
        abort_if($this->conductor()->vehicle_id === null, 404);
        $this->pending = 'unassign';
        $this->dispatch('open-modal', 'conductor-decision');
    }

    public function confirmCancelRequest(): void
    {
        abort_unless(ConductorAccess::isAdmin(), 403);
        $this->conductor();
        abort_if(app(ContinueRequests::class)->pending('conductor', $this->conductorId) === null, 404);
        $this->pending = 'cancel-request';
        $this->dispatch('open-modal', 'conductor-decision');
    }

    public function decide(ConductorApprovals $approvals, ConductorAssignments $assignments, ContinueRequests $continue): void
    {
        $c = $this->conductor();
        $by = (int) auth()->id();
        $done = match ($this->pending) {
            'approval' => function () use ($approvals, $by) {
                abort_unless(ConductorAccess::canApprove(), 403);
                $this->pendingApprove ? $approvals->approve($this->conductorId, $by) : $approvals->unapprove($this->conductorId, $by);

                return $this->pendingApprove ? 'Conductor approved.' : 'Approval taken back.';
            },
            'unassign' => function () use ($assignments, $c, $by) {
                ConductorAccess::authorize('delete_assign_conductor');
                $assignments->unassignContract((int) ($c->vehicle_id ?? abort(404)), $by, $this->conductorId);

                return 'Conductor taken off '.$c->rc_number.'.';
            },
            'cancel-request' => function () use ($continue, $by) {
                abort_unless(ConductorAccess::isAdmin(), 403);
                $req = $continue->pending('conductor', $this->conductorId) ?? abort(404);
                if (! $continue->cancel((int) $req->id, $by)) {
                    throw new ConductorRefused('The continue request is no longer pending; nothing was cancelled.');
                }

                return 'Continue request cancelled; the conductor can be approved without it.';
            },
            default => abort(403),
        };
        try {
            $message = $done();
        } catch (ConductorRefused|ContinueRefused $e) {
            $this->pending = null;
            $this->dispatch('close-modal', 'conductor-decision');
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pending = null;
        $this->dispatch('close-modal', 'conductor-decision');
        $this->dispatch('toast', message: $message, tone: 'success');
    }

    public function render(LegacyUploads $uploads, ContinueRequests $continue)
    {
        $c = $this->conductor();
        $docs = ContinueRequests::TYPES['conductor']['documents'];
        $latest = $continue->latest('conductor', $this->conductorId);
        // a pending request whose conductor was discontinued again no longer applies; showing the page writes nothing
        $stale = $latest !== null && (int) $latest->status === ContinueRequests::PENDING && $continue->pending('conductor', $this->conductorId, cancelStale: false) === null;

        return view('livewire.conductor.conductor-show', [
            'c' => $c,
            'docs' => collect($docs)->map(fn ($d, $column) => ['label' => $d[0], 'stored' => $uploads->isStored($d[1], basename((string) $c->{$column}))])->all(),
            'prevVehicle' => $c->prev_vehicle_id ? DB::table('vehicle')->where('vehicle_id', $c->prev_vehicle_id)->value('rc_number') : null,
            'prevConductor' => $c->prev_conductor_id ? DB::table('conductor')->where('conductor_id', $c->prev_conductor_id)->value('conductor_name') : null,
            'request' => $latest,
            'requestStale' => $stale,
            'requestLines' => $latest !== null ? $continue->describe($latest) : [],
            'raisedByMe' => $latest !== null && (int) $latest->status === ContinueRequests::PENDING && (int) $latest->requested_by === (int) auth()->id(),
            'changes' => RecordChanges::forRecord('conductor', $this->conductorId),
            'canEdit' => ConductorAccess::allows('edit_conductor') && (int) $c->is_deleted !== 1,
            'canApprove' => ConductorAccess::canApprove() && (int) $c->status === 1 && (int) $c->is_deleted !== 1,
            'canUnassign' => ConductorAccess::allows('delete_assign_conductor'),
            'canContinue' => ConductorAccess::canContinue() && ContinueRequests::isDiscontinued($c),
            'isAdmin' => ConductorAccess::isAdmin(),
        ])->title($c->conductor_name ?: 'Conductor');
    }
}
