<?php

namespace App\Livewire\Material;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Material\MaterialQuery;
use App\Services\Material\InUseException;
use App\Services\Material\MaterialCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** One of the three material lists (CI3 Material::material_type / material_unit / material + their listings). */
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

    /** The row a confirm dialog acts on; set only by confirmToggle()/confirmDelete() after their checks. */
    #[Locked]
    public ?int $pendingId = null;

    #[Locked]
    public ?string $blockedReason = null;

    /** What the toggle dialog promised: true = activate, false = deactivate. */
    #[Locked]
    public ?bool $pendingActivate = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', Kinds::get($this->kind)['list']);
    }

    public function mount(string $kind): void
    {
        $this->kind = $kind;
        $this->authorizeAccess();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'typeId', 'unitId'], true)) {
            $this->resetPage();
        }
    }

    public function confirmToggle(int $id): void
    {
        $this->authorizeManage();
        $row = $this->row($id) ?? abort(404);
        $this->pendingId = $id;
        $this->pendingActivate = (int) $row->status !== 1;
        $this->dispatch('open-modal', 'catalog-toggle');
    }

    public function toggle(MaterialCatalog $catalog): void
    {
        $this->authorizeManage();
        $this->row($this->pendingId ?? abort(404)) ?? abort(404);
        $activate = $this->pendingActivate ?? abort(404); // what the user confirmed, even if the row changed meanwhile

        $catalog->setActive($this->kind, $this->pendingId, $activate);
        $this->pendingId = $this->pendingActivate = null;
        $this->dispatch('toast', message: Kinds::get($this->kind)['label'].($activate ? ' activated.' : ' deactivated.'), tone: 'success');
    }

    public function confirmDelete(MaterialCatalog $catalog, int $id): void
    {
        $this->authorizeManage();
        $this->row($id) ?? abort(404);

        $this->blockedReason = $catalog->inUseReason($this->kind, $id);
        $this->pendingId = $this->blockedReason === null ? $id : null;
        $this->dispatch('open-modal', 'catalog-delete');
    }

    public function delete(MaterialCatalog $catalog): void
    {
        $this->authorizeManage();
        try {
            $catalog->delete($this->kind, $this->pendingId ?? abort(404));
        } catch (InUseException $e) {
            // Put to use after the dialog opened: explain in the same dialog instead of failing.
            $this->blockedReason = $e->getMessage();
            $this->pendingId = null;
            $this->dispatch('open-modal', 'catalog-delete');

            return;
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: Kinds::get($this->kind)['label'].' deleted.', tone: 'success');
    }

    public function render(MaterialQuery $query)
    {
        $kind = Kinds::get($this->kind);
        $rows = match ($this->kind) {
            'type' => $query->types($this->search),
            'unit' => $query->units($this->search),
            'material' => $query->materials($this->typeId, $this->unitId, $this->search),
        };
        $pending = $this->pendingId !== null ? $this->row($this->pendingId) : null;

        return view('livewire.material.catalog-list', [
            'meta' => $kind,
            'key' => MaterialCatalog::KINDS[$this->kind]['key'],
            'nameColumn' => MaterialCatalog::KINDS[$this->kind]['name'],
            'rows' => $rows->paginate(MaterialQuery::PER_PAGE),
            'types' => $this->kind === 'material' ? DB::table('material_type')->orderBy('material_type')->pluck('material_type', 'material_type_id')->all() : [],
            'units' => $this->kind === 'material' ? DB::table('material_unit')->orderBy('material_unit')->pluck('material_unit', 'material_unit_id')->all() : [],
            'canManage' => Kinds::canManage($this->kind),
            'pending' => $pending,
        ])->title($kind['plural']);
    }

    private function authorizeManage(): void
    {
        Gate::authorize('menu', Kinds::get($this->kind)['add']);
    }

    private function row(int $id): ?object
    {
        $k = MaterialCatalog::KINDS[$this->kind];

        return DB::table($k['table'])->where($k['key'], $id)->first();
    }
}
