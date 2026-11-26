<?php

namespace App\Integrations\WhatsApp;

interface WhatsAppClient
{
    /** True only when the provider confirms the message was accepted. */
    public function sendChat(string $to, string $body): bool;

    /** An image the provider fetches from $url, with a caption. */
    public function sendImage(string $to, string $url, string $caption): bool;

    /** A document the provider fetches from $url, shown as $filename, with a caption. */
    public function sendDocument(string $to, string $filename, string $url, string $caption): bool;

    /** A video the provider fetches from $url, with a caption. */
    public function sendVideo(string $to, string $url, string $caption): bool;

    /** How many messages wait in the provider's own sending queue, or null when it cannot be read. */
    public function queueSize(): ?int;
}
