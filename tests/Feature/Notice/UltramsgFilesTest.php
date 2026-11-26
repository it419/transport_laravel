<?php

use App\Integrations\WhatsApp\UltramsgClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** CI3's sendImageMessage / sendDocumentMessage: the provider fetches the file from the given link. */
it('sends an image and a document with CI3\'s parameters', function () {
    Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true'])]);
    $client = new UltramsgClient('instance1', 'secret-token');

    expect($client->sendImage('+919876543210', 'https://files.test/a.jpg', 'Notice Document'))->toBeTrue()
        ->and($client->sendDocument('+919876543210', 'a.pdf', 'https://files.test/a.pdf', 'Notice Document'))->toBeTrue();

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.ultramsg.com/instance1/messages/image'
        && $r['image'] === 'https://files.test/a.jpg' && $r['caption'] === 'Notice Document' && $r['to'] === '+919876543210');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.ultramsg.com/instance1/messages/document'
        && $r['document'] === 'https://files.test/a.pdf' && $r['filename'] === 'a.pdf');
});

it('reports a document the provider did not accept as not sent', function () {
    Http::fake(['api.ultramsg.com/*' => Http::response(['error' => 'invalid'], 400)]);

    expect((new UltramsgClient('i', 't'))->sendDocument('+919876543210', 'a.pdf', 'https://files.test/a.pdf', ''))->toBeFalse();
});
