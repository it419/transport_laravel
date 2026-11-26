<?php

namespace App\Livewire\Fuel;

use App\Auth\StaffAcademies;
use App\Queries\Fuel\FuelQuery;
use App\Queries\Maps\RouteQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Litres issued per month by vehicle, generator and department over a financial year (decision FM7, user extra). */
#[Layout('layouts.app')]
#[Title('Fuel consumption')]
class Consumption extends Component
{
    /** The financial year, by the year its April falls in. */
    #[Url]
    public ?int $year = null;

    public function mount(FuelQuery $query): void
    {
        Gate::authorize('menu', 'issue_fuel');
        $years = $query->years(StaffAcademies::of(auth()->user()));
        if ($this->year === null || ! in_array($this->year, $years, true)) {
            $this->year = (int) Carbon::parse(RouteQuery::yearStart())->year;
        }
    }

    public function render(FuelQuery $query)
    {
        Gate::authorize('menu', 'issue_fuel');
        $allowed = StaffAcademies::of(auth()->user());
        $years = $query->years($allowed);
        $year = in_array($this->year, $years, true) ? $this->year : $years[0];

        return view('livewire.fuel.consumption', [
            'report' => $query->consumption($allowed, $year),
            'years' => collect($years)->mapWithKeys(fn ($y) => [$y => 'Apr '.$y.' – Mar '.($y + 1)])->all(),
            'chosen' => $year,
        ]);
    }

    /** "180", "30.5", "" for none. */
    public static function amount(?float $litres): string
    {
        return $litres === null ? '' : rtrim(rtrim(number_format($litres, 2, '.', ''), '0'), '.');
    }
}
