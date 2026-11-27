<?php

namespace App\Livewire\Battery;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Services\Battery\BatteryCatalog;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Battery makes or models (CI3 battery_make / battery_model + their listings): newest first, a name search,
 * activate / deactivate after a confirm dialog with the add slug (CI3's change_status checked nothing).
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

    #[Locked]
    public ?int $pendingId = null;

    #[Locked]
    public ?bool $pendingActivate = null;

    protected function authorizeAccess(): void
    {
        BatteryAccess::authorize(Kinds::get($this->kind)['list']);
    }

    public function mount(string $kind): void
    {
        $this->kind = $kind;
        $this->authorizeAccess();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function confirmToggle(int $id): void
    {
        BatteryAccess::authorize(Kinds::get($this->kind)['add']);
        $row = $this->row($id) ?? abort(404);
        [$this->pendingId, $this->pendingActivate] = [$id, (int) $row->status !== 1];
        $this->dispatch('open-modal', 'battery-catalog-toggle');
    }

    public function toggle(BatteryCatalog $catalog): void
    {
        BatteryAccess::authorize(Kinds::get($this->kind)['add']);
        $this->row($this->pendingId ?? abort(404)) ?? abort(404);
        $activate = $this->pendingActivate ?? abort(404);
        $catalog->setActive($this->kind, $this->pendingId, $activate);
        $this->pendingId = $this->pendingActivate = null;
        $this->dispatch('toast', message: Kinds::get($this->kind)['label'].($activate ? ' activated.' : ' deactivated.'), tone: 'success');
    }

    public function render()
    {
        $k = BatteryCatalog::kind($this->kind);
        $search = trim($this->search);
        // how many batteries use each one (shown, and a reminder before deactivating)
        $used = "(SELECT COUNT(*) FROM battery b WHERE b.{$k['key']} = t.{$k['key']} AND b.status = 1)";
        // safe-sql: $k comes from BatteryCatalog::KINDS (fixed table and column names)
        $rows = DB::table($k['table'].' as t')->select(['t.'.$k['key'].' as id', 't.'.$k['name'].' as name', 't.status', 't.added_date'])
            ->selectRaw("{$used} AS batteries")
            ->when($search !== '', fn ($q) => $q->where('t.'.$k['name'], 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderByDesc('t.added_date')->orderByDesc('t.'.$k['key'])->paginate(25);

        return view('livewire.battery.catalog-list', [
            'meta' => Kinds::get($this->kind),
            'rows' => $rows,
            'canAdd' => BatteryAccess::allows(Kinds::get($this->kind)['add']),
            'canEdit' => Kinds::canEdit($this->kind),
            'pending' => $this->pendingId !== null ? $this->row($this->pendingId) : null,
        ])->title(Kinds::get($this->kind)['plural']);
    }

    private function row(int $id): ?object
    {
        $k = BatteryCatalog::kind($this->kind);

        return DB::table($k['table'])->where($k['key'], $id)->select([$k['key'].' as id', $k['name'].' as name', 'status'])->first();
    }
}
