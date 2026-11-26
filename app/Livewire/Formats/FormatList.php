<?php

namespace App\Livewire\Formats;

use App\Queries\Formats\FormatDocumentQuery;
use App\Services\Formats\FormatDocuments;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Formats and documents list (CI3 Formats::formats + formats_listing + change_status). */
#[Layout('layouts.app')]
#[Title('Formats and documents')]
class FormatList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    /** Set only by confirmDeactivate(), so the confirm button acts on the row the server checked. */
    #[Locked]
    public ?int $deactivatingId = null;

    public function mount(): void
    {
        Gate::authorize('menu', 'formats');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function confirmDeactivate(FormatDocumentQuery $query, int $id): void
    {
        Gate::authorize('menu', 'deactivate_formats');
        if ($query->find($id) === null) {
            $this->dispatch('toast', message: 'That format was already removed.', tone: 'info');

            return;
        }
        $this->deactivatingId = $id;
        $this->dispatch('open-modal', 'deactivate-format');
    }

    public function deactivate(FormatDocuments $formats): void
    {
        Gate::authorize('menu', 'deactivate_formats');
        abort_if($this->deactivatingId === null, 404);

        $formats->deactivate($this->deactivatingId);
        $this->deactivatingId = null;
        $this->dispatch('toast', message: 'Format removed from the list.', tone: 'success');
    }

    public function render(FormatDocumentQuery $query)
    {
        return view('livewire.formats.format-list', [
            'rows' => $query->listing($this->search)->paginate(FormatDocumentQuery::PER_PAGE),
            'canAdd' => Gate::allows('menu', 'add_formats'),
            'canEdit' => Gate::allows('menu', 'add_formats') && Gate::allows('menu', 'update_formats'),
            'canView' => Gate::allows('menu', 'view_formats'),
            'canDeactivate' => Gate::allows('menu', 'deactivate_formats'),
        ]);
    }
}
