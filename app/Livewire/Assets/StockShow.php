<?php

namespace App\Livewire\Assets;

use App\Queries\Assets\AssetQuery;
use App\Rules\StorableText;
use App\Services\Assets\Stock;
use App\Services\Assets\StockRefused;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A stock row (CI3 Inventory's "history" and "manage inventory" pop-ups: get_asset_inventory_history,
 * add_asset_inventory_history, save_inventory_history): its details and history, and with add_asset_inventory a
 * movement: receive more, scrap (at most what is in stock, AS2) or shift to another academy (a real transfer, AS1).
 */
#[Layout('layouts.app')]
class StockShow extends Component
{
    #[Locked]
    public int $stockId;

    public string $action = 'receive';

    public string $quantity = '';

    public string $cost = '';

    public string $date = '';

    public string $remarks = '';

    public ?int $toAcademy = null;

    public function mount(int $stock, AssetQuery $query): void
    {
        AssetAccess::authorize('asset_inventory');
        $row = $query->findStock($stock, AssetAccess::academies()) ?? abort(404);
        $this->stockId = $stock;
        $this->cost = (string) $row->cost;
        $this->date = now()->toDateString();
    }

    private function row(): object
    {
        return app(AssetQuery::class)->findStock($this->stockId, AssetAccess::academies()) ?? abort(404);
    }

    protected function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['receive', 'scrap', 'shift'])],
            'quantity' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'gt:0', 'max:'.\App\Services\Assets\StockImport::MAX_QUANTITY],
            'cost' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'max:'.\App\Services\Assets\StockImport::MAX_QUANTITY],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:111', new StorableText],
            'toAcademy' => [Rule::requiredIf($this->action === 'shift'), 'nullable', 'integer', Rule::in(array_keys($this->destinations()))],
        ];
    }

    protected function messages(): array
    {
        return ['quantity.regex' => 'Enter a number above zero, up to 2 decimals.', 'quantity.not_in' => 'Enter a number above zero.',
            'cost.regex' => 'Enter the cost as a number.', 'toAcademy.required' => 'Choose the academy it goes to.'];
    }

    protected function validationAttributes(): array
    {
        return ['toAcademy' => 'academy'];
    }

    /** @return array<int, string> any active academy but this row's (a shift may leave the user's academies) */
    private function destinations(): array
    {
        $choices = app(AssetQuery::class)->academyChoices(null);
        unset($choices[(int) $this->row()->academy_id]);

        return $choices;
    }

    public function move(Stock $stock): void
    {
        AssetAccess::authorize('add_asset_inventory');
        $this->row();
        $this->validate();
        try {
            $stock->move($this->stockId, $this->action, $this->quantity, $this->cost, $this->date ?: null, $this->remarks,
                $this->action === 'shift' ? $this->toAcademy : null, (int) auth()->id());
        } catch (StockRefused $e) {
            $this->addError(str_contains($e->getMessage(), 'academy') ? 'toAcademy' : 'quantity', $e->getMessage());

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->reset('quantity', 'remarks', 'toAcademy');
        $this->dispatch('toast', message: match ($this->action) {
            'scrap' => 'Scrap recorded.', 'shift' => 'Shifted to the other academy.', default => 'Received stock recorded.',
        }, tone: 'success');
    }

    public function render(AssetQuery $query)
    {
        AssetAccess::authorize('asset_inventory');
        $row = $this->row();
        $about = $query->describe([$row])[$this->stockId];
        $canMove = AssetAccess::allows('add_asset_inventory');

        return view('livewire.assets.stock-show', [
            'row' => $row,
            'about' => $about,
            'history' => $query->history($this->stockId),
            'canMove' => $canMove,
            'canEdit' => $canMove,
            'destinations' => $canMove && $this->action === 'shift' ? $this->destinations() : [],
        ])->title($about['asset'].' · '.$about['academy']);
    }
}
