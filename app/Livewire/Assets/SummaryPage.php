<?php

namespace App\Livewire\Assets;

use App\Queries\Assets\AssetQuery;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** AS4: one academy's stock by asset type (quantity, room, cost as recorded), with asset_inventory, the user's academies only; printable. */
#[Layout('layouts.app')]
#[Title('Stock summary')]
class SummaryPage extends Component
{
    #[Url]
    public ?int $academy = null;

    public function mount(): void
    {
        AssetAccess::authorize('asset_inventory');
    }

    public function render(AssetQuery $query)
    {
        AssetAccess::authorize('asset_inventory');
        $choices = $query->academyChoices(AssetAccess::academies());
        $academy = $this->academy !== null && isset($choices[$this->academy]) ? $this->academy : null;
        $summary = $academy !== null ? $query->summary($academy) : [];

        return view('livewire.assets.summary-page', [
            'academies' => $choices,
            'chosen' => $academy,
            'summary' => $summary,
            'assetCount' => array_sum(array_map(fn ($g) => count($g['rows']), $summary)),
        ]);
    }
}
