<?php

namespace App\Livewire\Assets;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Assets\AssetQuery;
use App\Rules\StorableText;
use App\Services\Assets\Stock;
use App\Services\Assets\StockRefused;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add / edit a stock row (CI3 Inventory::add_asset_inventory + save_ / update_asset_inventory) with add_asset_inventory:
 * one of the user's academies; one row per academy and asset; the quantity only while the row never moved.
 */
#[Layout('layouts.app')]
class StockForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $stockId = null;

    #[Locked]
    public bool $moved = false;

    /** The edited row's type, asset and unit: offered even when inactive. */
    #[Locked]
    public array $current = ['type' => null, 'asset' => null, 'unit' => null];

    public ?int $academyId = null;

    public ?int $typeId = null;

    public ?int $assetId = null;

    public ?int $unitId = null;

    public string $room = '';

    public string $quantity = '';

    public string $cost = '';

    public string $date = '';

    /** add_asset_inventory and, when editing, the row within the user's academies, on every request (S14). */
    protected function authorizeAccess(): void
    {
        AssetAccess::authorize('add_asset_inventory');
        if ($this->stockId !== null) {
            app(AssetQuery::class)->findStock($this->stockId, AssetAccess::academies()) ?? abort(404);
        }
    }

    public function mount(AssetQuery $query, ?int $stock = null): void
    {
        $this->authorizeAccess();
        $id = $stock;
        if ($id === null) {
            return;
        }
        $row = $query->findStock($id, AssetAccess::academies()) ?? abort(404);
        $this->stockId = $id;
        $this->moved = app(Stock::class)->moved($id);
        $this->academyId = (int) $row->academy_id;
        $this->typeId = (int) $row->asset_type_id ?: null;
        $this->assetId = (int) $row->asset_id ?: null;
        $this->unitId = (int) $row->asset_unit_id ?: null;
        $this->current = ['type' => $this->typeId, 'asset' => $this->assetId, 'unit' => $this->unitId];
        $this->room = (string) $row->room;
        $this->quantity = rtrim(rtrim(number_format((float) $row->quantity, 2, '.', ''), '0'), '.');
        $this->cost = (string) $row->cost;
        $this->date = $row->updated_date && ! str_starts_with((string) $row->updated_date, '0000') ? substr((string) $row->updated_date, 0, 10) : '';
    }

    public function updatedTypeId(): void
    {
        $this->assetId = null;
    }

    public function updatedAssetId(): void
    {
        if ($this->assetId) { // the asset's own unit, as CI3's form filled it
            $this->unitId = (int) DB::table('asset')->where('asset_id', $this->assetId)->value('asset_unit_id') ?: $this->unitId;
        }
    }

    /** @return array<string, array<int, string>> */
    private function choices(AssetQuery $query): array
    {
        $keep = function (array $list, ?int $id, string $table, string $key, string $column): array {
            if ($id && ! isset($list[$id])) {
                $list[$id] = (DB::table($table)->where($key, $id)->value($column) ?? 'Missing').' (inactive)';
            }

            return $list;
        };
        $assets = $this->typeId ? $query->assetChoices($this->typeId) : [];

        return [
            'academies' => $query->academyChoices(AssetAccess::academies()),
            'types' => $keep($query->typeChoices(), $this->current['type'], 'asset_type', 'asset_type_id', 'asset_type'),
            // the edited row's asset only under its own type
            'assets' => $this->typeId === $this->current['type'] ? $keep($assets, $this->current['asset'], 'asset', 'asset_id', 'asset_name') : $assets,
            'units' => $keep($query->unitChoices(), $this->current['unit'], 'asset_unit', 'asset_unit_id', 'unit_name'),
        ];
    }

    protected function rules(): array
    {
        $c = $this->choices(app(AssetQuery::class));

        return [
            'academyId' => ['required', 'integer', Rule::in(array_keys($c['academies']))],
            'typeId' => ['required', 'integer', Rule::in(array_keys($c['types']))],
            'assetId' => ['required', 'integer', Rule::in(array_keys($c['assets']))],
            'unitId' => ['nullable', 'integer', Rule::in(array_keys($c['units']))],
            'room' => ['nullable', 'string', 'max:225', new StorableText],
            'quantity' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'max:'.\App\Services\Assets\StockImport::MAX_QUANTITY],
            'cost' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'max:'.\App\Services\Assets\StockImport::MAX_QUANTITY],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    protected function messages(): array
    {
        return ['academyId.in' => 'Choose one of your academies.', 'quantity.regex' => 'Enter a number, up to 2 decimals.', 'cost.regex' => 'Enter the cost as a number.'];
    }

    protected function validationAttributes(): array
    {
        return ['academyId' => 'academy', 'typeId' => 'asset type', 'assetId' => 'asset', 'unitId' => 'unit'];
    }

    public function save(Stock $stock)
    {
        AssetAccess::authorize('add_asset_inventory');
        if ($this->stockId !== null) {
            app(AssetQuery::class)->findStock($this->stockId, AssetAccess::academies()) ?? abort(404);
        }
        $this->validate();
        if ($this->stockId === null && ! Cache::add('stock-form-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('assets.index'); // Save pressed twice: one row
        }
        $fields = ['academy_id' => $this->academyId, 'asset_type_id' => $this->typeId, 'asset_id' => $this->assetId, 'asset_unit_id' => $this->unitId,
            'room' => $this->room, 'quantity' => $this->quantity, 'cost' => $this->cost, 'date' => $this->date ?: null];
        try {
            $this->stockId === null ? $stock->create($fields, (int) auth()->id()) : $stock->update($this->stockId, $fields, (int) auth()->id());
        } catch (StockRefused $e) {
            Cache::forget('stock-form-saved:'.$this->getId());
            $this->addError(str_contains($e->getMessage(), 'quantity') ? 'quantity' : 'assetId', $e->getMessage());

            return null;
        } catch (RecordNotFoundException) {
            abort(404);
        } catch (\Throwable $e) {
            Cache::forget('stock-form-saved:'.$this->getId()); // nothing saved: Save works again

            throw $e;
        }

        return redirect()->route('assets.index')->with('toast', ['message' => $this->stockId === null ? 'Stock added.' : 'Stock saved.', 'tone' => 'success']);
    }

    public function render(AssetQuery $query)
    {
        return view('livewire.assets.stock-form', $this->choices($query))->title($this->stockId ? 'Edit stock' : 'Add stock');
    }
}
