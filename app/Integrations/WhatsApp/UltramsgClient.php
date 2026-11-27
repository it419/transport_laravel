<?php

namespace App\Integrations\WhatsApp;

use App\Support\Redact;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Port of legacy/application/libraries/whatsapp/WhatsAppApi.php: sendChatMessage, sendImageMessage, sendDocumentMessage,
 * sendVideoMessage, getMessageStatistics
 * (TLS verification stays on).
 */
final class UltramsgClient implements WhatsAppClient
{
    public function __construct(private readonly string $instanceId, private readonly string $token) {}

    public function sendChat(string $to, string $body): bool
    {
        return $this->post('chat', ['to' => $to, 'body' => $body]);
    }

    public function sendImage(string $to, string $url, string $caption): bool
    {
        return $this->post('image', ['to' => $to, 'image' => $url, 'caption' => $caption]);
    }

    public function sendDocument(string $to, string $filename, string $url, string $caption): bool
    {
        return $this->post('document', ['to' => $to, 'filename' => $filename, 'document' => $url, 'caption' => $caption]);
    }

    public function sendVideo(string $to, string $url, string $caption): bool
    {
        return $this->post('video', ['to' => $to, 'video' => $url, 'caption' => $caption]);
    }

    public function queueSize(): ?int
    {
        try {
            $response = Http::timeout(15)->get("https://api.ultramsg.com/{$this->instanceId}/messages/statistics", ['token' => $this->token]);
        } catch (Throwable $e) {
            Log::warning('WhatsApp statistics failed', ['error' => Redact::message($e, [$this->token, $this->instanceId])]);

            return null;
        }
        $queue = $response->successful() ? $response->json('messages_statistics.queue') : null;

        return is_numeric($queue) ? (int) $queue : null;
    }

    private function post(string $kind, array $params): bool
    {
        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post("https://api.ultramsg.com/{$this->instanceId}/messages/{$kind}", $params + [
                    'priority' => 10,
                    'referenceId' => '',
                    'token' => $this->token,
                ]);
        } catch (Throwable $e) {
            Log::warning('WhatsApp send failed', ['kind' => $kind, 'error' => Redact::message($e, [$this->token, $this->instanceId])]);

            return false;
        }

        $sent = $response->successful() ? $response->json('sent') : null;

        if (! $sent) {
            Log::warning('WhatsApp send not confirmed', ['kind' => $kind, 'status' => $response->status()]);
        }

        return (bool) $sent;
    }
}
