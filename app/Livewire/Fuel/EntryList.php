<?php

namespace App\Livewire\Fuel;

use App\Auth\StaffAcademies;
use App\Queries\Fuel\FuelQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Fuel entries (CI3 Petrolstation::issue_fuel + issue_fuel_listing; decision FM2). */
#[Layout('layouts.app')]
#[Title('Fuel entries')]
class EntryList extends Component
{
    use WithPagination;

    /** '' all, '1' receive, '2' issue (CI3's filter) */
    #[Url]
    public string $type = '';

    #[Url]
    public ?int $station = null;

    #[Url]
    public ?int $year = null;

    #[Url]
    public ?int $month = null;

    #[Url(as: 'to')]
    public string $issueTo = '';

    public function mount(): void
    {
        Gate::authorize('menu', 'issue_fuel');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(FuelQuery $query)
    {
        Gate::authorize('menu', 'issue_fuel');
        $allowed = StaffAcademies::of(auth()->user());
        $stations = $query->stationOptions($allowed);
        $years = array_combine($y = range((int) now()->year, 2024, -1), $y);

        return view('livewire.fuel.entry-list', [
            'rows' => $query->entries($allowed, $this->type, $this->station !== null && isset($stations[$this->station]) ? $this->station : null,
                $this->year !== null && isset($years[$this->year]) ? $this->year : null, $this->month !== null && $this->month >= 1 && $this->month <= 12 ? $this->month : null,
                $this->issueTo)->paginate(FuelQuery::PER_PAGE),
            'stations' => $stations,
            'years' => $years,
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => now()->startOfYear()->month($m)->format('F')])->all(),
            'canAdd' => Gate::allows('menu', 'add_issue_fuel'),
            'canEdit' => Gate::allows('menu', 'update_issue_fuel'),
        ]);
    }

    /** Litres as stored, grouped when they are a plain number ("12,000", "27.5"); anything else as typed. */
    public static function litres(?string $stored): string
    {
        $n = FuelQuery::number($stored);

        return $n === null ? trim((string) $stored) : rtrim(rtrim(number_format($n, 3), '0'), '.');
    }
}
