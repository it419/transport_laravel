<?php

namespace App\Livewire\Driver;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Driver\DriverQuery;
use App\Rules\StorableText;
use App\Services\Driver\DriverRefused;
use App\Services\Driver\Drivers;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The driver lists (CI3 driver + driver_listing, discontinued_driver + its listing): the user's academies; filters
 * academy, approval, on a vehicle (the vehicle table's truth), transport licence expired / ending soon (DR4) and a
 * keyword; discontinue with a reason (never inspectors); delete an unapproved driver with a remark; Continue on the
 * discontinued list by CI3's continue_count rule.
 */
#[Layout('layouts.app')]
class DriverList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    public const LICENCE_FILTERS = ['expired' => 'Licence expired', 'soon' => 'Licence ends within 30 days'];

    /** 'active' or 'discontinued' (the route's). */
    #[Locked]
    public string $status = 'active';

    #[Url]
    public ?int $academy = null;

    #[Url]
    public string $approval = '';

    #[Url]
    public string $assigned = '';

    #[Url]
    public string $licence = '';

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
        DriverAccess::authorize($this->status === 'active' ? 'driver' : 'discontinued_driver');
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
        return app(DriverQuery::class)->find($id, DriverAccess::academies()) ?? abort(404);
    }

    public function confirmDiscontinue(int $id): void
    {
        abort_unless($this->status === 'active' && DriverAccess::canDiscontinue(), 403);
        $row = $this->row($id);
        abort_unless((int) $row->status === 1, 404);
        [$this->pendingId, $this->pendingAction, $this->reason] = [$id, 'discontinue', ''];
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'driver-discontinue');
    }

    public function discontinue(Drivers $drivers): void
    {
        abort_unless($this->status === 'active' && DriverAccess::canDiscontinue() && $this->pendingAction === 'discontinue', 403);
        $this->row($this->pendingId ?? abort(404));
        $this->validate(['reason' => ['required', 'string', 'max:100', new StorableText]], ['reason.required' => 'Say why the driver is discontinued.']);
        $this->finish(fn () => $drivers->discontinue($this->pendingId, $this->reason, (int) auth()->id()), 'driver-discontinue', 'Driver discontinued.');
    }

    public function confirmDelete(int $id): void
    {
        DriverAccess::authorize('delete_driver');
        $row = $this->row($id);
        abort_if((int) $row->driver_approval_status === 1 || (int) $row->is_deleted === 1, 404);
        [$this->pendingId, $this->pendingAction, $this->remark] = [$id, 'delete', ''];
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'driver-delete');
    }

    public function delete(Drivers $drivers): void
    {
        DriverAccess::authorize('delete_driver');
        abort_unless($this->pendingAction === 'delete', 403);
        $this->row($this->pendingId ?? abort(404));
        $this->validate(['remark' => ['required', 'string', 'max:255', new StorableText]], ['remark.required' => 'Say why the driver is deleted.']);
        $this->finish(fn () => $drivers->delete($this->pendingId, $this->remark, (int) auth()->id(), DriverAccess::canDiscontinue()), 'driver-delete', 'Driver deleted.');
    }

    private function finish(callable $work, string $modal, string $done): void
    {
        try {
            $work();
        } catch (DriverRefused $e) {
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

    public function render(DriverQuery $query)
    {
        $academies = DriverAccess::academies();
        $choices = $query->academyChoices($academies);
        $active = $this->status === 'active';
        $f = ['status' => $active ? 1 : 0, 'academy' => $this->academy !== null && isset($choices[$this->academy]) ? $this->academy : null,
            'approval' => in_array($this->approval, ['0', '1'], true) ? (int) $this->approval : null,
            'assigned' => $active && in_array($this->assigned, ['yes', 'no'], true) ? $this->assigned : null,
            'licence' => isset(self::LICENCE_FILTERS[$this->licence]) ? $this->licence : null, 'search' => $this->search];

        return view('livewire.driver.driver-list', [
            'rows' => $query->list($academies, $f)->paginate(DriverQuery::PER_PAGE),
            'academies' => $choices,
            'exportQuery' => array_filter(['academy' => $f['academy'], 'approval' => $f['approval']], fn ($v) => $v !== null),
            'canAdd' => DriverAccess::allows('add_driver'),
            'canEdit' => DriverAccess::allows('edit_driver'),
            'canView' => DriverAccess::allows('view_driver'),
            'canCsv' => DriverAccess::allows('download_driver'),
            'canDiscontinue' => DriverAccess::canDiscontinue(),
            'canDelete' => DriverAccess::allows('delete_driver'),
            'canAssign' => DriverAccess::allows('assign_driver'),
            'canTrust' => DriverAccess::allows('assign_trust_driver'),
            'isAdmin' => DriverAccess::isAdmin(),
            'pending' => $this->pendingId !== null ? $query->find($this->pendingId, $academies) : null,
        ])->title($active ? 'Drivers' : 'Discontinued drivers');
    }
}
