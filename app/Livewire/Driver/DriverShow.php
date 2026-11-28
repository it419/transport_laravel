<?php

namespace App\Livewire\Driver;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Driver\DriverQuery;
use App\Services\Continue\ContinueRefused;
use App\Services\Continue\ContinueRequests;
use App\Services\Driver\DriverApprovals;
use App\Services\Driver\DriverAssignments;
use App\Services\Driver\DriverMessages;
use App\Services\Driver\DriverRefused;
use App\Services\Driver\Drivers;
use App\Services\Driver\LicenceLookups;
use App\Support\LegacyUploads;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One driver (CI3 view_driver + verify_driver + delete_assign_driver + updateDriverDetail + the continue request panel):
 * the licence record and its photo, the transport licence's validity (DR4), documents, the contract vehicle he is on,
 * the principal's WhatsApp about his assignments with "Send now" / "Send again" (DR2), a pending continue request (an
 * admin may cancel it); approve / unapprove for CI3's roles after a confirm dialog; taking him off his vehicle; "Fetch"
 * looks the licence up again (DR1).
 */
#[Layout('layouts.app')]
class DriverShow extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public int $driverId;

    #[Locked]
    public ?string $pending = null;

    #[Locked]
    public bool $pendingApprove = true;

    protected function authorizeAccess(): void
    {
        DriverAccess::authorize('view_driver');
        $this->driver();
    }

    public function mount(int $id): void
    {
        $this->driverId = $id;
        $this->authorizeAccess();
    }

    private function driver(): object
    {
        return app(DriverQuery::class)->find($this->driverId, DriverAccess::academies()) ?? abort(404);
    }

    public function confirmApproval(bool $approve): void
    {
        abort_unless(DriverAccess::canApprove(), 403);
        $d = $this->driver();
        abort_unless((int) $d->status === 1 && (int) $d->is_deleted !== 1 && ((int) $d->driver_approval_status === 1) !== $approve, 404);
        [$this->pending, $this->pendingApprove] = ['approval', $approve];
        $this->dispatch('open-modal', 'driver-decision');
    }

    public function confirmUnassign(): void
    {
        DriverAccess::authorize('delete_assign_driver');
        abort_if($this->driver()->vehicle_id === null, 404);
        $this->pending = 'unassign';
        $this->dispatch('open-modal', 'driver-decision');
    }

    public function confirmCancelRequest(): void
    {
        abort_unless(DriverAccess::isAdmin(), 403);
        $this->driver();
        abort_if(app(ContinueRequests::class)->pending('driver', $this->driverId) === null, 404);
        $this->pending = 'cancel-request';
        $this->dispatch('open-modal', 'driver-decision');
    }

    public function decide(DriverApprovals $approvals, DriverAssignments $assignments, ContinueRequests $continue): void
    {
        $d = $this->driver();
        $by = (int) auth()->id();
        $done = match ($this->pending) {
            'approval' => function () use ($approvals, $by) {
                abort_unless(DriverAccess::canApprove(), 403);
                $this->pendingApprove ? $approvals->approve($this->driverId, $by) : $approvals->unapprove($this->driverId, $by);

                return $this->pendingApprove ? 'Driver approved.' : 'Approval taken back.';
            },
            'unassign' => function () use ($assignments, $d, $by) {
                DriverAccess::authorize('delete_assign_driver');
                $assignments->unassignContract((int) ($d->vehicle_id ?? abort(404)), $by, $this->driverId);

                return 'Driver taken off '.$d->rc_number.'.';
            },
            'cancel-request' => function () use ($continue, $by) {
                abort_unless(DriverAccess::isAdmin(), 403);
                $req = $continue->pending('driver', $this->driverId) ?? abort(404);
                if (! $continue->cancel((int) $req->id, $by)) {
                    throw new DriverRefused('The continue request is no longer pending; nothing was cancelled.');
                }

                return 'Continue request cancelled; the driver can be approved without it.';
            },
            default => abort(403),
        };
        try {
            $message = $done();
        } catch (DriverRefused|ContinueRefused $e) {
            $this->pending = null;
            $this->dispatch('close-modal', 'driver-decision');
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pending = null;
        $this->dispatch('close-modal', 'driver-decision');
        $this->dispatch('toast', message: $message, tone: 'success');
    }

    /** CI3 "Fetch API": the licence record looked up again with the saved licence number and date of birth. */
    public function fetchLicence(LicenceLookups $lookups, Drivers $drivers): void
    {
        DriverAccess::authorize('fetch_api');
        $d = $this->driver();
        abort_if((int) $d->is_deleted === 1, 404);
        if (trim((string) $d->license_number) === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $d->dob)) !== 1) {
            $this->dispatch('toast', message: 'The saved licence number or date of birth is missing; nothing to look up.', tone: 'danger');

            return;
        }
        $result = $lookups->lookUp((string) $d->license_number, trim((string) $d->dob), (int) auth()->id());
        if (! $result->found) {
            $this->dispatch('toast', message: $result->message, tone: 'danger');

            return;
        }
        try {
            $drivers->refresh($this->driverId, $result->columns, (int) auth()->id());
        } catch (DriverRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->dispatch('toast', message: 'Licence details brought up to date.', tone: 'success');
    }

    /** "Send now" (waiting) / "Send again" (failed): this driver's messages, at once. */
    public function resend(DriverMessages $messages, int $messageId): void
    {
        DriverAccess::authorize('assign_driver');
        $this->driver();
        $row = DB::table(DriverMessages::TABLE)->where('id', $messageId)->where('driver_id', $this->driverId)->first(['status']) ?? abort(404);
        if ((int) $row->status !== DriverMessages::WAITING && ! $messages->retry($messageId, $this->driverId)) {
            $this->dispatch('toast', message: 'This message is not waiting or failed.', tone: 'danger');

            return;
        }
        $result = $messages->sendWaiting(10, $this->driverId);
        $this->dispatch('toast', ...match (true) {
            $result['busy'] => ['message' => 'Messages are being sent right now; this one goes within a minute.', 'tone' => 'info'],
            $result['sent'] > 0 && $result['failed'] === 0 => ['message' => 'Message sent.', 'tone' => 'success'],
            default => ['message' => 'Not sent; see the note.', 'tone' => 'danger'],
        });
    }

    public function render(LegacyUploads $uploads, ContinueRequests $continue, DriverQuery $query, DriverMessages $messages)
    {
        $d = $this->driver();
        $docs = ContinueRequests::TYPES['driver']['documents'];
        $latest = $continue->latest('driver', $this->driverId);
        // a pending request whose driver was discontinued again no longer applies; showing the page writes nothing
        $stale = $latest !== null && (int) $latest->status === ContinueRequests::PENDING && $continue->pending('driver', $this->driverId, cancelStale: false) === null;

        return view('livewire.driver.driver-show', [
            'd' => $d,
            'licenceState' => DriverQuery::licenceState($d->transport_doe),
            'hasPhoto' => $query->photo($this->driverId) !== null,
            'docs' => collect($docs)->map(fn ($doc, $column) => ['label' => $doc[0], 'stored' => $uploads->isStored($doc[1], basename((string) $d->{$column}))])->all(),
            'prevVehicle' => $d->prev_vehicle_id ? DB::table('vehicle')->where('vehicle_id', $d->prev_vehicle_id)->value('rc_number') : null,
            'prevDriver' => $d->prev_driver_id ? DB::table('driver')->where('driver_id', $d->prev_driver_id)->value('name') : null,
            'messages' => $messages->forDriver($this->driverId),
            'request' => $latest,
            'requestStale' => $stale,
            'requestLines' => $latest !== null ? $continue->describe($latest) : [],
            'raisedByMe' => $latest !== null && (int) $latest->status === ContinueRequests::PENDING && (int) $latest->requested_by === (int) auth()->id(),
            'changes' => RecordChanges::forRecord('driver', $this->driverId),
            'canEdit' => DriverAccess::allows('edit_driver') && (int) $d->is_deleted !== 1,
            'canFetch' => DriverAccess::allows('fetch_api') && (int) $d->is_deleted !== 1,
            'canApprove' => DriverAccess::canApprove() && (int) $d->status === 1 && (int) $d->is_deleted !== 1,
            'canUnassign' => DriverAccess::allows('delete_assign_driver'),
            'canResend' => DriverAccess::allows('assign_driver'),
            'canContinue' => ContinueRequests::isDiscontinued($d) && DriverAccess::canContinueDriver($d),
            'isAdmin' => DriverAccess::isAdmin(),
        ])->title($d->name ?: 'Driver');
    }
}
