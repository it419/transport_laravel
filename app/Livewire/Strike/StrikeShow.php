<?php

namespace App\Livewire\Strike;

use App\Auth\StaffAcademies;
use App\Queries\Strike\StrikeSettlementQuery;
use App\Services\Strike\StrikeSettlements;
use App\Support\LegacyUploads;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One strike in full (decision S9; CI3 only had the table row); only a strike of the staff member's academies (H7). */
#[Layout('layouts.app')]
class StrikeShow extends Component
{
    #[Locked]
    public int $settlementId;

    public function mount(StrikeSettlementQuery $query, int $settlement): void
    {
        Gate::authorize('menu', 'strike_settlement');
        $query->find($settlement, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->settlementId = $settlement;
    }

    public function render(StrikeSettlementQuery $query, LegacyUploads $uploads)
    {
        $row = $query->find($this->settlementId, StaffAcademies::of(auth()->user())) ?? abort(404);

        return view('livewire.strike.strike-show', [
            'r' => $row,
            'documentHere' => $uploads->path(StrikeSettlements::DOCUMENTS, $row->document) !== null,
            'settlementHere' => $uploads->path(StrikeSettlements::SETTLEMENTS, $row->settlement_document) !== null,
            'canManage' => Gate::allows('menu', 'add_strike_settlement'),
        ])->title('Strike at '.($row->academy_name ?: 'academy'));
    }
}
