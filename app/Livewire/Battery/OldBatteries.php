<?php

namespace App\Livewire\Battery;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Battery\BatteryQuery;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Old batteries (BT4; replaces CI3's dead "Last three year battery" link): active batteries of the user's academies
 * 1.5 years old or more, three years or more, or with no purchase date.
 */
#[Layout('layouts.app')]
#[Title('Old batteries')]
class OldBatteries extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    public const BANDS = ['18m' => '1.5 years or more', '3y' => 'Three years or more', 'undated' => 'No purchase date'];

    #[Url]
    public string $band = '18m';

    #[Url]
    public ?int $academy = null;

    protected function authorizeAccess(): void
    {
        BatteryAccess::authorize('battery');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
        if (! isset(self::BANDS[$this->band])) {
            $this->band = '18m';
        }
    }

    public function updated(): void
    {
        if (! isset(self::BANDS[$this->band])) {
            $this->band = '18m';
        }
        $this->resetPage();
    }

    public function render(BatteryQuery $query)
    {
        $academies = BatteryAccess::academies();
        $choices = $query->academyChoices($academies);
        $academy = $this->academy !== null && isset($choices[$this->academy]) ? $this->academy : null;

        return view('livewire.battery.old-batteries', [
            'rows' => $query->oldBatteries($academies, $this->band, $academy)->paginate(BatteryQuery::PER_PAGE),
            'counts' => $query->oldCounts($academies, $academy),
            'academies' => $choices,
            'exportQuery' => array_filter(['band' => $this->band, 'academy' => $academy]),
        ]);
    }
}
