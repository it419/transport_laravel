<?php

namespace App\Livewire\Stoppages;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Services\Stoppages\PlacesImport;
use App\Services\Stoppages\StoppageRefused;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The places CSV import (RM4), admins only: upload, see what would be added and what is already there, then import the
 * same file (checked by its hash) in one transaction.
 */
#[Layout('layouts.app')]
#[Title('Import places')]
class PlaceImport extends Component
{
    use ReauthorizesOnUpdate;
    use WithFileUploads;

    public $file = null;

    /** @var array<string, mixed>|null the preview of the file uploaded */
    #[Locked]
    public ?array $preview = null;

    #[Locked]
    public ?string $hash = null;

    protected function authorizeAccess(): void
    {
        StoppageAccess::authorize('village');
        abort_unless(StoppageAccess::isAdmin(), 403);
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedFile(): void
    {
        [$this->preview, $this->hash] = [null, null];
    }

    private function contents(): ?string
    {
        $this->validate(['file' => ['required', 'file', 'max:5120', 'extensions:csv,txt']], ['file.extensions' => 'Choose a CSV file.'], ['file' => 'CSV file']);
        $bytes = (string) file_get_contents($this->file->getRealPath());
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            $this->addError('file', 'Save the file as UTF-8 CSV and try again.');

            return null;
        }

        return $bytes;
    }

    public function preview(PlacesImport $import): void
    {
        $csv = $this->contents();
        if ($csv === null) {
            return;
        }
        try {
            $this->preview = $import->run($csv, (int) auth()->id(), write: false);
        } catch (StoppageRefused $e) {
            $this->addError('file', $e->getMessage());

            return;
        }
        $this->hash = hash('sha256', $csv);
    }

    public function import(PlacesImport $import): void
    {
        $csv = $this->contents();
        if ($csv === null || $this->hash === null || ! hash_equals($this->hash, hash('sha256', $csv))) {
            $this->addError('file', 'Preview the file first.');

            return;
        }
        try {
            $done = $import->run($csv, (int) auth()->id(), write: true);
        } catch (StoppageRefused $e) {
            $this->addError('file', $e->getMessage());

            return;
        }
        [$this->preview, $this->hash, $this->file] = [null, null, null];
        $this->dispatch('toast', message: 'Imported: '.collect($done['added'])->map(fn ($n, $k) => $n.' '.$k.($n === 1 ? '' : 's'))->implode(', ').' added.', tone: 'success');
    }

    public function render()
    {
        return view('livewire.stoppages.place-import');
    }
}
