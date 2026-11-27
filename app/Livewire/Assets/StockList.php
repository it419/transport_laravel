<?php

namespace App\Livewire\Assets;

use App\Queries\Assets\AssetQuery;
use App\Services\Assets\Stock;
use App\Services\Assets\StockRefused;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The stock list (CI3 Inventory::asset_inventory + asset_inventory_listing): each academy's assets with quantity, cost
 * and last action, limited to the staff member's academies (CI3 limited only the dropdown); filters academy, type,
 * asset, keyword (room or quantity); delete only a row that never moved (AS3); CI3's stock and history CSVs.
 */
#[Layout('layouts.app')]
#[Title('Asset stock')]
class StockList extends Component
{
    use WithPagination;

    #[Url]
    public ?int $academy = null;

    #[Url]
    public ?int $type = null;

    #[Url]
    public ?int $asset = null;

    #[Url(as: 'q')]
    public string $keyword = '';

    #[Locked]
    public ?int $pendingId = null;

    public function mount(): void
    {
        AssetAccess::authorize('asset_inventory');
    }

    public function updated(string $property): void
    {
        if ($property === 'type') {
            $this->asset = null;
        }
        $this->resetPage();
    }

    public function confirmDelete(AssetQuery $query, int $id): void
    {
        AssetAccess::authorize('delete_asset_inventory');
        $query->findStock($id, AssetAccess::academies()) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'stock-delete');
    }

    public function delete(AssetQuery $query, Stock $stock): void
    {
        AssetAccess::authorize('delete_asset_inventory');
        $query->findStock($this->pendingId ?? abort(404), AssetAccess::academies()) ?? abort(404);
        try {
            $stock->delete($this->pendingId);
        } catch (StockRefused $e) {
            $this->pendingId = null;
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Stock row deleted.', tone: 'success');
    }

    public function render(AssetQuery $query)
    {
        AssetAccess::authorize('asset_inventory');
        $academies = AssetAccess::academies();
        $choices = $query->academyChoices($academies);
        $academy = $this->academy !== null && isset($choices[$this->academy]) ? $this->academy : null;
        $rows = $query->stock($academies, $academy, $this->type, $this->asset, mb_substr($this->keyword, 0, 100))->paginate(AssetQuery::PER_PAGE);
        $filters = array_filter(['academy' => $academy, 'type' => $this->type, 'asset' => $this->asset]);
        $pending = $this->pendingId !== null ? $query->findStock($this->pendingId, $academies) : null;

        return view('livewire.assets.stock-list', [
            'rows' => $rows,
            'about' => $query->describe($rows->items()),
            'academies' => $choices,
            'types' => $query->typeChoices(),
            'assets' => $this->type ? $query->assetChoices($this->type) : [],
            'canAdd' => AssetAccess::allows('add_asset_inventory'),
            'canDelete' => AssetAccess::allows('delete_asset_inventory'),
            'canReceive' => AssetAccess::allows('receive_asset'),
            'canExport' => AssetAccess::mayExport('asset_inventory'),
            'stockCsv' => route('assets.export', array_intersect_key($filters, ['academy' => 1, 'type' => 1])),
            'historyCsv' => route('assets.history.export', $filters),
            'pending' => $pending ? $query->describe([$pending])[(int) $pending->asset_inventory_id] : null,
        ]);
    }
}
