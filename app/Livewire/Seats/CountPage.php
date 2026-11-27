<?php

namespace App\Livewire\Seats;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Seats\SeatQuery;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A kind's counts (CI3 *_seat_control_count + its listing; SC1): every academy of the user with its limit and the
 * real count worked out now, over-limit ones flagged. CI3 showed its stored count table, wrong for most academies.
 */
#[Layout('layouts.app')]
class CountPage extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public string $kind;

    #[Url]
    public ?int $academy = null;

    protected function authorizeAccess(): void
    {
        SeatAccess::authorize($this->kind, 'count');
    }

    public function mount(string $kind): void
    {
        $this->kind = $kind;
        SeatQuery::kind($kind);
        $this->authorizeAccess();
    }

    public function render(SeatQuery $query)
    {
        $k = SeatQuery::kind($this->kind);
        $rows = collect($query->counts($this->kind, SeatAccess::academies()));
        $academies = $rows->pluck('academy', 'academy_id')->all();
        $shown = $this->academy !== null && isset($academies[$this->academy]) ? $rows->where('academy_id', $this->academy)->values() : $rows;

        return view('livewire.seats.count-page', [
            'k' => $k,
            'rows' => $shown,
            'academies' => $academies,
            'over' => $rows->where('over', true)->count(),
            'withLimit' => $rows->whereNotNull('limit')->count(),
        ])->title(ucfirst($k['what']).' counts');
    }
}
