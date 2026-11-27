<?php

namespace App\Livewire\Seats;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Seats\SeatQuery;
use App\Services\Seats\SeatLimits;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * A kind's limits (CI3 *_seat_control + its listing): the user's academies; edit and delete with the edit slug (CI3's
 * delete checked nothing); the approve switch for admins (SC2), each after a confirm dialog.
 */
#[Layout('layouts.app')]
class LimitList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Locked]
    public string $kind;

    #[Url]
    public ?int $academy = null;

    #[Locked]
    public ?int $pendingId = null;

    protected function authorizeAccess(): void
    {
        SeatAccess::authorize($this->kind, 'list');
    }

    public function mount(string $kind): void
    {
        $this->kind = $kind;
        SeatQuery::kind($kind);
        $this->authorizeAccess();
    }

    public function updatedAcademy(): void
    {
        $this->resetPage();
    }

    private function row(int $id): object
    {
        return app(SeatQuery::class)->findLimit($this->kind, $id, SeatAccess::academies()) ?? abort(404);
    }

    public function confirmApprove(int $id): void
    {
        abort_unless(SeatAccess::isAdmin(), 403);
        $this->row($id);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'limit-approve');
    }

    public function toggleApprove(SeatLimits $limits): void
    {
        abort_unless(SeatAccess::isAdmin(), 403);
        $row = $this->row($this->pendingId ?? abort(404));
        $limits->setApproved($this->kind, $this->pendingId, (int) $row->approve !== 1);
        $this->pendingId = null;
        $this->dispatch('toast', message: (int) $row->approve !== 1 ? 'Limit approved.' : 'Approval taken back.', tone: 'success');
    }

    public function confirmDelete(int $id): void
    {
        SeatAccess::authorize($this->kind, 'edit');
        $this->row($id);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'limit-delete');
    }

    public function delete(SeatLimits $limits): void
    {
        SeatAccess::authorize($this->kind, 'edit');
        $this->row($this->pendingId ?? abort(404));
        $limits->delete($this->kind, $this->pendingId);
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Limit deleted.', tone: 'success');
    }

    public function render(SeatQuery $query)
    {
        $k = SeatQuery::kind($this->kind);
        $academies = $query->academyChoices(SeatAccess::academies());
        $rows = $query->limits($this->kind, SeatAccess::academies(), $this->academy !== null && isset($academies[$this->academy]) ? $this->academy : null)->paginate(SeatQuery::PER_PAGE);
        $pending = $this->pendingId !== null ? $query->findLimit($this->kind, $this->pendingId, SeatAccess::academies()) : null;

        return view('livewire.seats.limit-list', [
            'k' => $k,
            'rows' => $rows,
            'about' => $query->describe($rows->items(), $this->kind),
            'academies' => $academies,
            'canAdd' => SeatAccess::allows($this->kind, 'add'),
            'canEdit' => SeatAccess::allows($this->kind, 'edit'),
            'canCount' => SeatAccess::allows($this->kind, 'count'),
            'canMaximums' => $this->kind === 'vehicle' && SeatAccess::allows('vehicle', 'add'),
            'isAdmin' => SeatAccess::isAdmin(),
            'pending' => $pending,
            'pendingName' => $pending ? $query->describe([$pending], $this->kind)[(int) $pending->{$k['key']}]['academy'] : null,
        ])->title($k['plural']);
    }
}
