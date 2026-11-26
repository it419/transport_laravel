<?php

namespace App\Livewire\Tour;

use App\Auth\StaffAcademies;
use App\Queries\Tour\TourQuery;
use App\Services\Tour\Tours;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Tour Listing (CI3 Specialtour::tour + tour_listing + change_status; decisions ST1, ST5, ST8). */
#[Layout('layouts.app')]
#[Title('Special tours')]
class TourList extends Component
{
    use WithPagination;

    public const APPROVAL = ['waiting' => 'Waiting for approval', 'approved' => 'Approved'];

    #[Url]
    public ?int $academy = null;

    #[Url]
    public ?int $year = null;

    #[Url]
    public ?int $month = null;

    #[Url]
    public string $approval = '';

    /** Set only by confirmRemove() after its checks. */
    #[Locked]
    public ?int $removingId = null;

    public function mount(): void
    {
        Gate::authorize('menu', 'tour');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['academy', 'year', 'month', 'approval'], true)) {
            $this->resetPage();
        }
    }

    public function confirmRemove(int $id, TourQuery $query): void
    {
        Gate::authorize('menu', 'delete_tour');
        $tour = $query->find($id, $this->allowed()) ?? abort(404);
        if ((int) $tour->approved === 1) {
            $this->dispatch('toast', message: 'Approved tours cannot be removed.', tone: 'info');

            return;
        }

        $this->removingId = $id;
        $this->dispatch('open-modal', 'remove-tour');
    }

    public function remove(Tours $tours, TourQuery $query): void
    {
        Gate::authorize('menu', 'delete_tour');
        abort_if($this->removingId === null, 404);
        $query->find($this->removingId, $this->allowed()) ?? abort(404);

        try {
            $tours->remove($this->removingId);
            $this->dispatch('toast', message: 'Tour removed.', tone: 'success');
        } catch (RecordNotFoundException) {
            $this->dispatch('toast', message: 'This tour was approved or removed meanwhile.', tone: 'info');
        }
        $this->removingId = null;
    }

    /** @return array{academy: ?int, year: ?int, month: ?int, approval: string} the filters after dropping values the user cannot use */
    public static function filters(?array $allowed, array $academies, ?int $academy, ?int $year, ?int $month, string $approval, array $years): array
    {
        return [
            'academy' => $academy !== null && isset($academies[$academy]) ? $academy : null,
            'year' => $year !== null && isset($years[$year]) ? $year : null,
            'month' => $month !== null && $month >= 1 && $month <= 12 ? $month : null,
            'approval' => isset(self::APPROVAL[$approval]) ? $approval : '',
        ];
    }

    public function render(TourQuery $query)
    {
        $allowed = $this->allowed();
        $academies = $query->academyOptions($allowed);
        $years = $query->yearOptions();
        $filters = self::filters($allowed, $academies, $this->academy, $this->year, $this->month, $this->approval, $years);
        $exportFilters = array_filter(['academy' => $filters['academy'], 'year' => $filters['year'], 'month' => $filters['month'], 'approval' => $filters['approval']]);

        return view('livewire.tour.tour-list', [
            'rows' => $query->listing($allowed, $filters['academy'], $filters['year'], $filters['month'], $filters['approval'])->paginate(TourQuery::PER_PAGE),
            'academies' => $academies,
            'years' => $years,
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => now()->startOfYear()->month($m)->format('F')])->all(),
            'approvals' => self::APPROVAL,
            'exportFilters' => $exportFilters,
            'canAdd' => Gate::allows('menu', 'add_tour'),
            'canView' => Gate::allows('menu', 'view_tour'),
            'canEdit' => Gate::allows('menu', 'update_tour'),
            'canRemove' => Gate::allows('menu', 'delete_tour'),
        ]);
    }

    /** @return list<int>|null */
    private function allowed(): ?array
    {
        return StaffAcademies::of(auth()->user());
    }
}
