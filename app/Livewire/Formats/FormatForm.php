<?php

namespace App\Livewire\Formats;

use App\Queries\Formats\FormatDocumentQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Formats\FormatDocuments;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Add / edit a format (CI3 Formats::add_formats + save_formats + update_formats). */
#[Layout('layouts.app')]
class FormatForm extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?int $formatId = null;

    #[Locked]
    public string $currentFile = '';

    public string $format_name = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $document = null;

    public function mount(FormatDocumentQuery $query, ?int $format = null): void
    {
        Gate::authorize('menu', 'add_formats');

        if ($format === null) {
            return;
        }

        Gate::authorize('menu', 'update_formats');
        $row = $query->find($format) ?? abort(404);

        $this->formatId = (int) $row->format_id;
        $this->format_name = (string) $row->format_name;
        $this->currentFile = (string) $row->format_doc_document;
    }

    protected function rules(): array
    {
        return [
            'format_name' => ['required', 'string', 'max:121', new StorableText],
            'document' => [$this->formatId === null ? 'required' : 'nullable', 'file', 'max:'.FormatDocuments::MAX_KB, new AllowedDocument],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['format_name' => 'name', 'document' => 'document'];
    }

    public function save(FormatDocuments $formats)
    {
        Gate::authorize('menu', 'add_formats');
        $this->validate();

        if ($this->formatId === null) {
            $formats->create($this->format_name, $this->document, (int) auth()->id());
            $message = 'Record saved successfully';
        } else {
            Gate::authorize('menu', 'update_formats');
            $formats->update($this->formatId, $this->format_name, $this->document);
            $message = 'Formats record updated successfully';
        }

        return redirect()->route('formats.index')->with('toast', ['message' => $message, 'tone' => 'success']);
    }

    public function render(FormatDocumentQuery $query, FormatDocuments $formats)
    {
        $current = $this->formatId ? $query->find($this->formatId) : null;

        return view('livewire.formats.format-form', [
            'recent' => $query->listing()->limit(6)->get()->all(), // side panel: spot a format added under another name
            'hasCurrentFile' => $current !== null && $formats->documentPath($current) !== null && Gate::allows('menu', 'formats'),
        ])->title($this->formatId ? 'Edit format' : 'Add format');
    }
}
