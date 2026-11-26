<?php

namespace App\Livewire\Tour;

use App\Auth\StaffAcademies;
use App\Queries\Tour\TourQuery;
use App\Services\Tour\TourApprovals;
use App\Services\Tour\Tours;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

/** One tour (CI3 Specialtour::view_tour) and its approval with a record (verify_tour; decision ST2). */
#[Layout('layouts.app')]
class TourShow extends Component
{
    #[Locked]
    public int $tourId;

    /** Fingerprint of the details last shown: an approval is of what the approver saw (review M2). */
    #[Locked]
    public string $seen = '';

    public function mount(TourQuery $query, int $tour): void
    {
        Gate::authorize('menu', 'view_tour');
        $query->find($tour, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->tourId = $tour;
    }

    public function approve(TourApprovals $approvals): void
    {
        $this->decide($approvals, true);
    }

    public function undo(TourApprovals $approvals): void
    {
        $this->decide($approvals, false);
    }

    private function decide(TourApprovals $approvals, bool $approve): void
    {
        Gate::authorize('menu', 'verify_tour');
        app(TourQuery::class)->find($this->tourId, StaffAcademies::of(auth()->user())) ?? abort(404);

        try {
            $approvals->set($this->tourId, $approve, (int) auth()->id(), $approve ? $this->seen : null);
            $this->dispatch('toast', message: $approve ? 'Tour approved.' : 'Approval undone; the tour can be edited again.', tone: 'success');
        } catch (RecordNotFoundException) { // before RuntimeException, which it extends
            $this->dispatch('toast', message: $approve ? 'This tour was already approved.' : 'This tour was not approved anymore.', tone: 'info');
        } catch (RuntimeException) {
            $this->dispatch('toast', message: 'This tour was changed after you opened it. Check the new details, then approve.', tone: 'info');
        }
    }

    public function render(TourQuery $query, LegacyUploads $uploads)
    {
        $row = $query->find($this->tourId, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->seen = TourApprovals::fingerprint($row);
        $history = $query->approvals($this->tourId);

        return view('livewire.tour.tour-show', [
            't' => $row,
            'approved' => (int) $row->approved === 1,
            'history' => $history,
            // CI3 can still approve without a record: say so when the state differs from the last recorded action (review M4).
            'changedElsewhere' => $history !== [] && $history[0]['approved'] !== ((int) $row->approved === 1),
            'document' => TourQuery::document($row->tour_document),
            'failedUpload' => trim((string) $row->tour_document) === '0',
            'documentHere' => ($name = TourQuery::document($row->tour_document)) !== null && $uploads->path(Tours::DOCUMENTS, $name) !== null,
            'canApprove' => Gate::allows('menu', 'verify_tour'),
            'canEdit' => Gate::allows('menu', 'update_tour'),
        ])->title('Tour to '.trim((string) $row->to_tour));
    }
}
