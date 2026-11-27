<?php

namespace App\Livewire\Assets;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Services\Assets\StockImport;
use App\Services\Assets\StockRefused;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Import received stock from a CSV (AS5; CI3's import page printed the rows and saved nothing) with receive_asset:
 * upload, preview every row (errors shown), then save the good rows as receipts. Saving parses the uploaded file again,
 * so what is saved is what was checked against the data as it is now.
 */
#[Layout('layouts.app')]
#[Title('Import stock')]
class ImportPage extends Component
{
    use ReauthorizesOnUpdate;
    use WithFileUploads;

    public const SAVE_LIMIT = 10;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public string $date = '';

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $rows = [];

    /** On every request (S14). */
    protected function authorizeAccess(): void
    {
        AssetAccess::authorize('receive_asset');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
        $this->date = now()->toDateString();
    }

    public function updatedFile(): void
    {
        $this->rows = [];
    }

    protected function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:1024', 'extensions:csv', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    protected function messages(): array
    {
        return ['file.extensions' => 'Upload a .csv file (the template, saved as CSV).', 'file.mimetypes' => 'Upload a .csv file (the template, saved as CSV).'];
    }

    /** @return list<array<string, mixed>>|null */
    private function parse(StockImport $import): ?array
    {
        $this->validate();
        try {
            return $import->parse((string) file_get_contents($this->file->getRealPath()), AssetAccess::academies());
        } catch (StockRefused $e) {
            $this->addError('file', $e->getMessage());

            return null;
        }
    }

    public function preview(StockImport $import): void
    {
        AssetAccess::authorize('receive_asset');
        $this->rows = $this->parse($import) ?? [];
    }

    public function save(StockImport $import)
    {
        AssetAccess::authorize('receive_asset');
        $rows = $this->parse($import);
        if ($rows === null) {
            return null;
        }
        if (collect($rows)->whereNull('error')->isEmpty()) {
            $this->rows = $rows;
            $this->addError('file', 'No row can be saved; fix the rows marked in red and upload the file again.');

            return null;
        }
        if (RateLimiter::hit('asset-import:'.auth()->id(), 600) > self::SAVE_LIMIT) {
            $this->addError('file', 'Too many imports in a short time; wait a few minutes.');

            return null;
        }
        if (! Cache::add('asset-import-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('assets.index'); // Save pressed twice: one import
        }
        try {
            $saved = $import->save($rows, $this->date, (int) auth()->id());
        } catch (\Throwable $e) {
            Cache::forget('asset-import-saved:'.$this->getId()); // nothing saved: Save works again

            throw $e;
        }

        return redirect()->route('assets.index')->with('toast', ['message' => $saved.' '.($saved === 1 ? 'row' : 'rows').' received from the file.', 'tone' => 'success']);
    }

    public function render()
    {
        $rows = collect($this->rows);

        return view('livewire.assets.import-page', [
            'ready' => $rows->whereNull('error')->count(),
            'failed' => $rows->whereNotNull('error')->count(),
        ]);
    }
}
