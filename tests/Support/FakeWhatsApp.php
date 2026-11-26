<?php

namespace Tests\Support;

use App\Integrations\WhatsApp\WhatsAppClient;

/** Records WhatsApp messages instead of sending them; numbers in $failFor are refused. */
final class FakeWhatsApp implements WhatsAppClient
{
    /** @var list<array{to: string, body: string}> */
    public array $sent = [];

    /** Runs before each send with the recipient (a test can change the database or throw here). */
    public ?\Closure $beforeSend = null;

    /** @param  list<string>  $failFor */
    public function __construct(public array $failFor = []) {}

    public static function install(array $failFor = []): self
    {
        $fake = new self($failFor);
        app()->instance(WhatsAppClient::class, $fake);

        return $fake;
    }

    public function sendChat(string $to, string $body): bool
    {
        if (in_array($to, $this->failFor, true)) {
            return false;
        }
        $this->sent[] = ['to' => $to, 'body' => $body];

        return true;
    }

    /** Refuse every image and document (the text still goes). */
    public bool $failDocuments = false;

    public function sendImage(string $to, string $url, string $caption): bool
    {
        $this->beforeSend && ($this->beforeSend)($to);
        if ($this->failDocuments || in_array($to, $this->failFor, true)) {
            return false;
        }
        $this->sent[] = ['to' => $to, 'body' => $caption, 'kind' => 'image', 'url' => $url];

        return true;
    }

    public function sendDocument(string $to, string $filename, string $url, string $caption): bool
    {
        $this->beforeSend && ($this->beforeSend)($to);
        if ($this->failDocuments || in_array($to, $this->failFor, true)) {
            return false;
        }
        $this->sent[] = ['to' => $to, 'body' => $caption, 'kind' => 'document', 'url' => $url, 'filename' => $filename];

        return true;
    }

    public function sendVideo(string $to, string $url, string $caption): bool
    {
        if ($this->failDocuments || in_array($to, $this->failFor, true)) {
            return false;
        }
        $this->sent[] = ['to' => $to, 'body' => $caption, 'kind' => 'video', 'url' => $url];

        return true;
    }

    /** What queueSize() answers: the provider's own queue length, or null for "could not be read". */
    public ?int $queue = 0;

    public function queueSize(): ?int
    {
        return $this->queue;
    }

    /** @return list<string> */
    public function recipients(): array
    {
        return array_column($this->sent, 'to');
    }
}
