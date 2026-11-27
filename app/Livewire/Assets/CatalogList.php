<?php

namespace App\Livewire\Assets;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Assets\AssetQuery;
use App\Services\Assets\Catalog;
use App\Services\Assets\StockRefused;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * One of the three asset lists (CI3 Inventory::asset_type / unit / asset + their listings, change_status, delete_row):
 * edit and (de)activate need the list's add slug, delete its delete slug (CI3's change_status and delete_row checked
 * nothing); delete only what nothing uses (AS3).
 */
#[Layout('layouts.app')]
class CatalogList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Locked]
    public string $kind;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'type')]
    public ?int $typeId = null;

    #[Url(as: 'unit')]
    public ?int $unitId = null;

    #[Locked]
    public ?int $pendingId = null;

    #[Locked]
    public ?bool $pendingActivate = null;

    #[Locked]
    public ?string $blockedReason = null;

    public function mount(string $kind): void
    {
        $this->kind = $kind;
        $this->authorizeAccess();
    }

    /** The list's slug, on every request (S14). */
    protected function authorizeAccess(): void
    {
        AssetAccess::authorize(Kinds::get($this->kind)['list']);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'typeId', 'unitId'], true)) {
            $this->resetPage();
        }
    }

    public function confirmToggle(int $id): void
    {
        AssetAccess::authorize(Kinds::get($this->kind)['add']);
        $row = $this->row($id) ?? abort(404);
        $this->pendingId = $id;
        $this->pendingActivate = (int) $row->status !== 1;
        $this->dispatch('open-modal', 'catalog-toggle');
    }

    public function toggle(Catalog $catalog): void
    {
        AssetAccess::authorize(Kinds::get($this->kind)['add']);
        $this->row($this->pendingId ?? abort(404)) ?? abort(404);
        $activate = $this->pendingActivate ?? abort(404);
        $catalog->setActive($this->kind, $this->pendingId, $activate);
        $this->pendingId = $this->pendingActivate = null;
        $this->dispatch('toast', message: Kinds::get($this->kind)['label'].($activate ? ' activated.' : ' deactivated.'), tone: 'success');
    }

    public function confirmDelete(Catalog $catalog, int $id): void
    {
        AssetAccess::authorize(Kinds::get($this->kind)['delete']);
        $this->row($id) ?? abort(404);
        $this->blockedReason = $catalog->inUse($this->kind, $id)
            ? 'It is in use '.($this->kind === 'asset' ? 'in an academy\'s stock' : 'by assets or stock').', so it is kept with its history. Deactivate it to stop offering it.'
            : null;
        $this->pendingId = $this->blockedReason === null ? $id : null;
        $this->dispatch('open-modal', 'catalog-delete');
    }

    public function delete(Catalog $catalog): void
    {
        AssetAccess::authorize(Kinds::get($this->kind)['delete']);
        try {
            $catalog->delete($this->kind, $this->pendingId ?? abort(404));
        } catch (StockRefused $e) {
            $this->blockedReason = $e->getMessage();
            $this->pendingId = null;
            $this->dispatch('open-modal', 'catalog-delete');

            return;
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: Kinds::get($this->kind)['label'].' deleted.', tone: 'success');
    }

    public function render(AssetQuery $query)
    {
        $meta = Kinds::get($this->kind);
        [, $key, $column] = Catalog::KINDS[$this->kind];
        $rows = (match ($this->kind) {
            'type' => $query->types($this->search),
            'unit' => $query->units($this->search),
            'asset' => $query->assets($this->typeId, $this->unitId, $this->search),
        })->paginate(AssetQuery::PER_PAGE);
        $types = DB::table('asset_type')->orderBy('asset_type')->pluck('asset_type', 'asset_type_id')->all();
        $units = DB::table('asset_unit')->orderBy('unit_name')->pluck('unit_name', 'asset_unit_id')->all();

        return view('livewire.assets.catalog-list', [
            'meta' => $meta, 'key' => $key, 'nameColumn' => $column, 'rows' => $rows,
            'types' => $types, 'units' => $units,
            'canEdit' => AssetAccess::allows($meta['add']),
            'canDelete' => AssetAccess::allows($meta['delete']),
            'canExport' => $this->kind === 'asset' && AssetAccess::mayExport('asset'),
            'export' => $this->kind === 'asset' ? route('assets.items.export', array_filter(['type' => $this->typeId, 'unit' => $this->unitId])) : null,
            'pending' => $this->pendingId !== null ? $this->row($this->pendingId) : null,
        ])->title($meta['plural']);
    }

    private function row(int $id): ?object
    {
        [$table, $key] = Catalog::KINDS[$this->kind];

        return DB::table($table)->where($key, $id)->first();
    }
}
