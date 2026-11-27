<?php

namespace App\Http\Controllers\Assets;

use App\Livewire\Assets\AssetAccess;
use App\Queries\Assets\AssetQuery;

/** AS4: an academy's stock summary as a print-ready page (the browser saves it as PDF); the user's academies only. */
class PrintSummary
{
    public function __invoke(int $academy, AssetQuery $query)
    {
        AssetAccess::authorize('asset_inventory');
        $name = $query->academyChoices(AssetAccess::academies())[$academy] ?? abort(404);

        return view('assets.summary', ['academy' => $name, 'summary' => $query->summary($academy)]);
    }
}
