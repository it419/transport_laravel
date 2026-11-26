<?php

namespace App\Livewire\Formats;

use App\Queries\Formats\FormatDocumentQuery;
use App\Services\Formats\FormatDocuments;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One format (CI3 Formats::view_formats). */
#[Layout('layouts.app')]
class FormatShow extends Component
{
    #[Locked]
    public int $formatId;

    public function mount(FormatDocumentQuery $query, int $format): void
    {
        Gate::authorize('menu', 'view_formats');
        $query->find($format) ?? abort(404);
        $this->formatId = $format;
    }

    public function render(FormatDocumentQuery $query, FormatDocuments $formats)
    {
        $row = $query->find($this->formatId) ?? abort(404);

        return view('livewire.formats.format-show', [
            'r' => $row,
            'hasFile' => $formats->documentPath($row) !== null,
            'canOpen' => Gate::allows('menu', 'formats'),
            'canEdit' => Gate::allows('menu', 'add_formats') && Gate::allows('menu', 'update_formats'),
        ])->title($row->format_name);
    }
}
