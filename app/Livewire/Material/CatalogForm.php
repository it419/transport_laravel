<?php

namespace App\Livewire\Material;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Material\MaterialQuery;
use App\Rules\StorableText;
use App\Services\Material\MaterialCatalog;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add / edit a material type, unit or material (CI3 Material::add_* + save* + update*). */
#[Layout('layouts.app')]
class CatalogForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public string $kind;

    #[Locked]
    public ?int $id = null;

    /** The type and unit the edited material has now: offered even when inactive, so an edit never loses them. */
    #[Locked]
    public array $current = ['type' => null, 'unit' => null];

    public string $name = '';

    public ?int $typeId = null;

    public ?int $unitId = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', Kinds::get($this->kind)['add']);
    }

    public function mount(MaterialQuery $query, string $kind, ?int $id = null): void
    {
        $this->kind = $kind;
        $this->authorizeAccess();

        if ($id === null) {
            return;
        }

        $k = MaterialCatalog::KINDS[$kind];
        $row = $query->find($k['table'], $k['key'], $id) ?? abort(404);
        $this->id = $id;
        $this->name = (string) $row->{$k['name']};
        if ($kind === 'material') {
            $this->typeId = (int) $row->material_type_id ?: null;
            $this->unitId = (int) $row->material_unit_id ?: null;
            $this->current = ['type' => $this->typeId, 'unit' => $this->unitId];
        }
    }

    protected function rules(): array
    {
        $rules = ['name' => ['required', 'string', 'max:100', new StorableText]];

        if ($this->kind === 'material') {
            $query = app(MaterialQuery::class);
            $rules['typeId'] = ['required', 'integer', Rule::in(array_filter([...array_keys($query->activeTypeOptions()), $this->current['type']]))];
            $rules['unitId'] = ['required', 'integer', Rule::in(array_filter([...array_keys($query->activeUnitOptions()), $this->current['unit']]))];
        }

        return $rules;
    }

    protected function validationAttributes(): array
    {
        return ['typeId' => 'material type', 'unitId' => 'material unit'];
    }

    public function save(MaterialCatalog $catalog)
    {
        $meta = Kinds::get($this->kind);
        Gate::authorize('menu', $meta['add']);
        $this->validate();

        $taken = match ($this->kind) {
            'type' => $catalog->typeTaken($this->name, $this->id),
            'unit' => $catalog->unitTaken($this->name, $this->id),
            'material' => $catalog->materialTaken($this->name, $this->typeId, $this->unitId, $this->id),
        };
        if ($taken) {
            $this->addError('name', 'This '.strtolower($meta['label']).' already exists'.($this->kind === 'material' ? ' with this type and unit.' : '.'));

            return null;
        }

        $staffId = (int) auth()->id();
        match ([$this->kind, $this->id === null]) {
            ['type', true] => $catalog->createType($this->name, $staffId),
            ['type', false] => $catalog->updateType($this->id, $this->name),
            ['unit', true] => $catalog->createUnit($this->name, $staffId),
            ['unit', false] => $catalog->updateUnit($this->id, $this->name),
            ['material', true] => $catalog->createMaterial($this->name, $this->typeId, $this->unitId, $staffId),
            ['material', false] => $catalog->updateMaterial($this->id, $this->name, $this->typeId, $this->unitId),
        };

        return redirect(Kinds::route($this->kind, 'index'))
            ->with('toast', ['message' => $meta['label'].($this->id === null ? ' saved successfully' : ' updated successfully'), 'tone' => 'success']);
    }

    public function render(MaterialQuery $query)
    {
        $meta = Kinds::get($this->kind);
        $types = $units = [];
        if ($this->kind === 'material') {
            $types = $query->activeTypeOptions();
            $units = $query->activeUnitOptions();
            if ($this->current['type'] && ! isset($types[$this->current['type']])) {
                $types[$this->current['type']] = ($query->find('material_type', 'material_type_id', $this->current['type'])->material_type ?? 'Missing type').' (inactive)';
            }
            if ($this->current['unit'] && ! isset($units[$this->current['unit']])) {
                $units[$this->current['unit']] = ($query->find('material_unit', 'material_unit_id', $this->current['unit'])->material_unit ?? 'Missing unit').' (inactive)';
            }
        }

        return view('livewire.material.catalog-form', [
            'meta' => $meta, 'types' => $types, 'units' => $units,
            'similar' => $query->similar($this->kind, $this->name, $this->id), // side panel: names like the one typed
        ])
            ->title(($this->id ? 'Edit ' : 'Add ').strtolower($meta['label']));
    }
}
