<?php

namespace App\Livewire\Generators;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Generators\GeneratorQuery;
use App\Services\Generators\Generators;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The generator list (CI3 list_generator + generator_listing): the user's academies; filters kVA, manufacturer, fuel; delete as CI3 (status 0). */
#[Layout('layouts.app')]
#[Title('Generators')]
class GeneratorList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Url]
    public ?int $kva = null;

    #[Url]
    public ?int $maker = null;

    #[Url]
    public string $fuel = '';

    #[Locked]
    public ?int $pendingId = null;

    protected function authorizeAccess(): void
    {
        GeneratorAccess::authorize('list_generator');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function confirmDelete(GeneratorQuery $query, int $id): void
    {
        GeneratorAccess::authorize('delete_generator');
        $query->findGenerator($id, GeneratorAccess::academies()) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'generator-delete');
    }

    public function delete(GeneratorQuery $query, Generators $generators): void
    {
        GeneratorAccess::authorize('delete_generator');
        $query->findGenerator($this->pendingId ?? abort(404), GeneratorAccess::academies()) ?? abort(404);
        try {
            $generators->delete($this->pendingId);
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Generator deleted.', tone: 'success');
    }

    public function render(GeneratorQuery $query)
    {
        $rows = $query->generators(GeneratorAccess::academies(), $this->kva, $this->maker, isset(GeneratorQuery::FUELS[$this->fuel]) ? $this->fuel : null)
            ->paginate(GeneratorQuery::PER_PAGE);

        return view('livewire.generators.generator-list', [
            'rows' => $rows,
            'about' => $query->describeGenerators($rows->items()),
            'kvas' => $query->kvaChoices(),
            'makers' => $query->makerChoices(),
            'canView' => GeneratorAccess::allows('view_generator'),
            'canAdd' => GeneratorAccess::allows('add_generator'),
            'canEdit' => GeneratorAccess::allows('edit_generator'),
            'canDelete' => GeneratorAccess::allows('delete_generator'),
            'pending' => $this->pendingId !== null ? $query->findGenerator($this->pendingId, GeneratorAccess::academies()) : null,
        ]);
    }
}
