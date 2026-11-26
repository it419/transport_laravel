<?php

namespace App\Livewire\Notification;

use App\Rules\StorableText;
use App\Services\Notification\AttachmentSends;
use App\Services\Notification\NumberLists;
use App\Support\LegacyUploads;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * WhatsApp image or video to a CSV of numbers (CI3 Notification::add_whatsappattachment + savewhatsappattachment).
 * Admins only (CI3 checked nothing). Preview first (NT4): how many numbers, which lines are not numbers; then send.
 */
#[Layout('layouts.app')]
#[Title('WhatsApp image or video')]
class AttachmentForm extends Component
{
    use AdminOnly, WithFileUploads;

    /** Sends one person may start in 10 minutes. */
    public const SEND_LIMIT = 10;

    public const TYPES = ['image' => 'Image', 'video' => 'Video'];

    public string $type = 'image';

    /** @var TemporaryUploadedFile|null */
    public $media = null;

    /** @var TemporaryUploadedFile|null */
    public $csv = null;

    public string $caption = '';

    /** Set only by preview() on the server: a browser cannot skip the preview (NT4). */
    #[Locked]
    public bool $previewed = false;

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['type', 'media', 'csv', 'caption'], true)) {
            $this->previewed = false;
        }
    }

    protected function rules(): array
    {
        $media = $this->type === 'video'
            ? ['extensions:mp4,3gp,mov', 'mimes:mp4,3gp,3gpp,mov,qt'] // by content: video/mp4 and application/mp4 both count
            : ['extensions:jpg,jpeg,gif,png,webp,bmp', 'mimes:jpg,jpeg,gif,png,webp,bmp'];

        return [
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'media' => ['required', 'file', 'max:'.LegacyUploads::MAX_KB, ...$media],
            'csv' => ['required', 'file', 'max:2048', 'extensions:csv,txt'],
            // whatsapp_attachment_logs is utf8 (3 bytes): emoji would be saved as ????
            'caption' => ['nullable', 'string', 'max:1000', new StorableText],
        ];
    }

    protected function messages(): array
    {
        return [
            'media.extensions' => $this->type === 'video' ? 'Upload an MP4, 3GP or MOV video.' : 'Upload a JPG, PNG, GIF, WEBP or BMP image.',
            'media.mimes' => $this->type === 'video' ? 'This file is not a video.' : 'This file is not an image.',
            'csv.extensions' => 'Upload the numbers as a CSV file.',
        ];
    }

    protected function validationAttributes(): array
    {
        return ['media' => $this->type === 'video' ? 'video' : 'image', 'csv' => 'numbers file'];
    }

    /** @return array{numbers: list<string>, skipped: int, bad: list<string>}|null the numbers, or null after adding an error */
    private function numbers(NumberLists $lists): ?array
    {
        $read = $lists->read($this->csv->getRealPath(), NumberLists::ATTACHMENT);
        if ($read['numbers'] === []) {
            $this->addError('csv', 'No mobile numbers found in the first column of this file.');

            return null;
        }
        if (count($read['numbers']) > AttachmentSends::MAX_NUMBERS) {
            $this->addError('csv', 'This file has '.count($read['numbers']).' numbers; at most '.AttachmentSends::MAX_NUMBERS.' can be sent here at once. Use Bulk message for longer lists: it keeps sending in the background.');

            return null;
        }

        return $read;
    }

    public function preview(NumberLists $lists): void
    {
        $this->authorizeAdmin();
        $this->validate();
        $this->previewed = $this->numbers($lists) !== null;
    }

    public function send(NumberLists $lists, AttachmentSends $sends): void
    {
        $this->authorizeAdmin();
        if (! $this->previewed) {
            $this->addError('csv', 'Press Preview first to see how many numbers will get it.');

            return;
        }
        $this->validate();
        $read = $this->numbers($lists);
        if ($read === null) {
            return;
        }
        if (RateLimiter::hit('attachment-send:'.auth()->id(), 600) > self::SEND_LIMIT) {
            $this->addError('caption', 'Too many sends in a short time; wait a few minutes and send again.');

            return;
        }
        // Send pressed twice: one send per preview.
        if (! Cache::add('attachment-sent:'.$this->getId().':'.md5($this->media->getFilename().$this->csv->getFilename().$this->caption), true, 600)) {
            return;
        }
        $result = $sends->send($this->type, $this->media, $read['numbers'], trim($this->caption));
        if ($result === null) {
            Cache::forget('attachment-sent:'.$this->getId().':'.md5($this->media->getFilename().$this->csv->getFilename().$this->caption));
            $this->addError('media', 'The file could not be given a link WhatsApp can open (uploads are not on S3 here), so nothing was sent.');

            return;
        }
        $this->reset('media', 'csv', 'caption', 'previewed');
        $this->dispatch('toast', message: 'Sent to '.$result['sent'].' of '.($result['sent'] + $result['failed']).' numbers'.($result['failed'] ? '; '.$result['failed'].' not accepted by WhatsApp.' : '.'),
            tone: $result['failed'] ? 'warning' : 'success');
    }

    public function render(NumberLists $lists)
    {
        $this->authorizeAdmin();
        $preview = null;
        if ($this->previewed && $this->csv) {
            $preview = $lists->read($this->csv->getRealPath(), NumberLists::ATTACHMENT);
        }

        return view('livewire.notification.attachment-form', [
            'preview' => $preview,
            'recent' => DB::table('whatsapp_attachment_logs')->orderByDesc('id')->limit(6)->get(),
        ]);
    }
}
