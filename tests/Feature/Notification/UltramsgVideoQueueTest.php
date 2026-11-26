<?php

use App\Integrations\WhatsApp\UltramsgClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** CI3 WhatsAppApi::sendVideoMessage and getMessageStatistics, used by Notification Management (NT4, NT5). */
it('sends a video with CI3\'s parameters', function () {
    Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true'])]);

    expect((new UltramsgClient('instance1', 'secret-token'))->sendVideo('919876543210@c.us', 'https://files.test/a.mp4', 'Watch this'))->toBeTrue();

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.ultramsg.com/instance1/messages/video'
        && $r['video'] === 'https://files.test/a.mp4' && $r['caption'] === 'Watch this' && $r['to'] === '919876543210@c.us');
});

it('reads how many messages wait in the provider\'s own queue', function () {
    Http::fake(['api.ultramsg.com/*' => Http::response(['messages_statistics' => ['queue' => 37, 'sent' => 900]])]);

    expect((new UltramsgClient('instance1', 'secret-token'))->queueSize())->toBe(37);

    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_starts_with($r->url(), 'https://api.ultramsg.com/instance1/messages/statistics')
        && $r['token'] === 'secret-token');
});

it('says it does not know the queue when the provider does not answer', function () {
    Http::fake(['api.ultramsg.com/*' => Http::response('down', 500)]);

    expect((new UltramsgClient('i', 't'))->queueSize())->toBeNull();
});
