<?php

namespace App\Livewire\Notification;

use App\Rules\AllowedDocument;
use App\Services\Notification\BulkMessages;
use App\Services\Notification\NumberLists;
use App\Support\LegacyUploads;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Bulk WhatsApp document to a CSV of numbers (CI3 Notification::add_bulkmessage + savebulkmessage), same as CI3 (NT5):
 * queue the numbers, then the status page and the every-minute sender work through them. Admins only (CI3 checked nothing).
 */
#[Layout('layouts.app')]
#[Title('Bulk WhatsApp message')]
class BulkMessageForm extends Component
{
    use AdminOnly, WithFileUploads;

    /** Batches one person may start in 10 minutes. */
    public const SAVE_LIMIT = 10;

    /** @var TemporaryUploadedFile|null */
    public $csv = null;

    /** @var TemporaryUploadedFile|null */
    public $document = null;

    public string $description = '';

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    protected function rules(): array
    {
        $types = implode(',', BulkMessages::TYPES);

        return [
            'csv' => ['required', 'file', 'max:2048', 'extensions:csv,txt'],
            // CI3's list, each checked by its content (the whole file) and refused when macro-enabled
            'document' => ['required', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:'.$types, new AllowedDocument(extra: ['ppt', 'pptx', 'gif', 'zip', 'txt'])],
            // whatsapp_bulk_message_logs is utf8mb4: emoji are kept, as CI3 keeps them
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function messages(): array
    {
        return [
            'document.extensions' => 'Allowed: '.implode(', ', BulkMessages::TYPES).'.',
            'csv.extensions' => 'Upload the numbers as a CSV file.',
        ];
    }

    protected function validationAttributes(): array
    {
        return ['csv' => 'numbers file', 'description' => 'message'];
    }

    public function save(NumberLists $lists, BulkMessages $bulk)
    {
        $this->authorizeAdmin();
        $this->validate();
        $read = $lists->read($this->csv->getRealPath(), NumberLists::BULK);
        if ($read['numbers'] === []) {
            $this->addError('csv', 'No valid mobile numbers found in the CSV.');

            return null;
        }
        if (RateLimiter::hit('bulk-message:'.auth()->id(), 600) > self::SAVE_LIMIT) {
            $this->addError('description', 'Too many bulk messages started in a short time; wait a few minutes.');

            return null;
        }
        // Save pressed twice: one batch per form.
        if (! Cache::add('bulk-form-saved:'.$this->getId(), true, 600)) {
            return redirect()->route('notification.bulk.log');
        }
        $batch = $bulk->queue($read, $this->document, trim($this->description));
        if ($batch === null) {
            Cache::forget('bulk-form-saved:'.$this->getId());
            $this->addError('document', 'The document could not be given a link WhatsApp can open (uploads are not on S3 here), so nothing was queued.');

            return null;
        }

        return redirect()->route('notification.bulk.status', $batch);
    }

    public function render(NumberLists $lists)
    {
        $this->authorizeAdmin();
        $preview = $this->csv instanceof TemporaryUploadedFile && ! $this->getErrorBag()->has('csv')
            ? $lists->read($this->csv->getRealPath(), NumberLists::BULK) : null;

        return view('livewire.notification.bulk-message-form', [
            'preview' => $preview,
            'sending' => DB::table('whatsapp_bulk_message_queue')->where('status', 0)->distinct()->count('batch_id'),
        ]);
    }
}
