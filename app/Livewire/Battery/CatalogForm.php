<?php

namespace App\Livewire\Battery;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Rules\StorableText;
use App\Services\Battery\BatteryCatalog;
use App\Services\Battery\BatteryRefused;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add / rename a battery make or model (CI3 add_battery_make / add_battery_model + save / update): one name once. */
#[Layout('layouts.app')]
class CatalogForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public string $kind;

    #[Locked]
    public ?int $itemId = null;

    public string $name = '';

    protected function authorizeAccess(): void
    {
        $k = Kinds::get($this->kind);
        BatteryAccess::authorize($k['add']);
        if ($this->itemId !== null) {
            BatteryAccess::authorize($k['edit']);
        }
    }

    public function mount(string $kind, ?int $id = null): void
    {
        $this->kind = $kind;
        $this->itemId = $id;
        $this->authorizeAccess();
        if ($id !== null) {
            $k = BatteryCatalog::kind($kind);
            $this->name = (string) (DB::table($k['table'])->where($k['key'], $id)->value($k['name']) ?? abort(404));
        }
    }

    protected function rules(): array
    {
        return ['name' => ['required', 'string', 'max:100', new StorableText]];
    }

    public function save(BatteryCatalog $catalog)
    {
        $this->authorizeAccess();
        $this->validate();
        try {
            $this->itemId === null ? $catalog->create($this->kind, $this->name, (int) auth()->id()) : $catalog->update($this->kind, $this->itemId, $this->name);
        } catch (BatteryRefused $e) {
            $this->addError('name', $e->getMessage());

            return null;
        }
        $meta = Kinds::get($this->kind);

        return redirect(Kinds::route($this->kind, 'index'))->with('toast', ['message' => $meta['label'].($this->itemId === null ? ' added.' : ' saved.'), 'tone' => 'success']);
    }

    public function render()
    {
        $k = BatteryCatalog::kind($this->kind);
        $typed = trim($this->name);
        // side panel: names like the one typed, so a near-duplicate is noticed before saving
        $similar = mb_strlen($typed) < 2 ? collect() : DB::table($k['table'])
            ->where($k['name'], 'like', '%'.addcslashes(mb_substr($typed, 0, 3), '%_\\').'%')
            ->when($this->itemId !== null, fn ($q) => $q->where($k['key'], '!=', $this->itemId))
            ->orderBy($k['name'])->limit(8)->get([$k['name'].' as name', 'status']);

        return view('livewire.battery.catalog-form', ['meta' => Kinds::get($this->kind), 'similar' => $similar])
            ->title(($this->itemId ? 'Edit ' : 'Add ').strtolower(Kinds::get($this->kind)['label']));
    }
}
