<?php

namespace App\Livewire\Assets;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Assets\AssetQuery;
use App\Rules\StorableText;
use App\Services\Assets\Catalog;
use App\Services\Assets\StockRefused;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add / edit an asset type, unit or asset (CI3 Inventory::add_* + save* + update*), with the list's add slug. */
#[Layout('layouts.app')]
class CatalogForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public string $kind;

    #[Locked]
    public ?int $id = null;

    /** The edited asset's type and unit now: offered even when inactive, so an edit never loses them. */
    #[Locked]
    public array $current = ['type' => null, 'unit' => null];

    public string $name = '';

    public ?int $typeId = null;

    public ?int $unitId = null;

    public function mount(string $kind, ?int $id = null): void
    {
        $this->kind = $kind;
        $this->authorizeAccess();
        if ($id === null) {
            return;
        }
        [$table, $key, $column] = Catalog::KINDS[$kind];
        $row = DB::table($table)->where($key, $id)->first() ?? abort(404);
        $this->id = $id;
        $this->name = (string) $row->{$column};
        if ($kind === 'asset') {
            $this->typeId = (int) $row->asset_type_id ?: null;
            $this->unitId = (int) $row->asset_unit_id ?: null;
            $this->current = ['type' => $this->typeId, 'unit' => $this->unitId];
        }
    }

    /** The list's add slug, on every request (S14); the edited entry must still exist. */
    protected function authorizeAccess(): void
    {
        AssetAccess::authorize(Kinds::get($this->kind)['add']);
        if ($this->id !== null) {
            [$table, $key] = Catalog::KINDS[$this->kind];
            DB::table($table)->where($key, $this->id)->exists() || abort(404);
        }
    }

    /** @return array{0: array<int, string>, 1: array<int, string>} */
    private function options(AssetQuery $query): array
    {
        $types = $query->typeChoices();
        $units = $query->unitChoices();
        if ($this->current['type'] && ! isset($types[$this->current['type']])) {
            $types[$this->current['type']] = (DB::table('asset_type')->where('asset_type_id', $this->current['type'])->value('asset_type') ?? 'Missing type').' (inactive)';
        }
        if ($this->current['unit'] && ! isset($units[$this->current['unit']])) {
            $units[$this->current['unit']] = (DB::table('asset_unit')->where('asset_unit_id', $this->current['unit'])->value('unit_name') ?? 'Missing unit').' (inactive)';
        }

        return [$types, $units];
    }

    protected function rules(): array
    {
        $max = ['type' => 100, 'unit' => 255, 'asset' => 255][$this->kind];
        $rules = ['name' => ['required', 'string', 'max:'.$max, new StorableText]];
        if ($this->kind === 'asset') {
            [$types, $units] = $this->options(app(AssetQuery::class));
            $rules['typeId'] = ['required', 'integer', Rule::in(array_keys($types))];
            $rules['unitId'] = ['required', 'integer', Rule::in(array_keys($units))];
        }

        return $rules;
    }

    protected function validationAttributes(): array
    {
        return ['typeId' => 'asset type', 'unitId' => 'unit'];
    }

    public function save(Catalog $catalog)
    {
        $meta = Kinds::get($this->kind);
        AssetAccess::authorize($meta['add']);
        $this->validate();
        try {
            $catalog->save($this->kind, $this->id, ['name' => $this->name, 'asset_type_id' => $this->typeId, 'asset_unit_id' => $this->unitId], (int) auth()->id());
        } catch (StockRefused $e) {
            $this->addError('name', $e->getMessage());

            return null;
        }

        return redirect(Kinds::route($this->kind, 'index'))->with('toast', ['message' => $meta['label'].($this->id === null ? ' added.' : ' saved.'), 'tone' => 'success']);
    }

    public function render(AssetQuery $query)
    {
        $meta = Kinds::get($this->kind);
        [$types, $units] = $this->kind === 'asset' ? $this->options($query) : [[], []];

        return view('livewire.assets.catalog-form', ['meta' => $meta, 'types' => $types, 'units' => $units, 'similar' => $query->similar($this->kind, $this->name, $this->id)])
            ->title(($this->id ? 'Edit ' : 'Add ').strtolower($meta['label']));
    }
}
