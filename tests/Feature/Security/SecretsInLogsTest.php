<?php

use App\Integrations\WhatsApp\UltramsgClient;
use App\Services\Maps\RouteLegs;
use App\Services\Maps\StopDistances;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A failed call's message names the URL it called, and the Google key and the UltraMsg token travel in URLs: what is
 * logged must keep the reason but never the secret (security review S6).
 */
function failWithUrl(): void
{
    Http::fake(fn ($request) => throw new ConnectionException('cURL error 28: Operation timed out for '.$request->url()));
}

it('logs a failed WhatsApp call without the token or instance id', function () {
    failWithUrl();
    $lines = [];
    Log::listen(function ($e) use (&$lines) {
        $lines[] = $e->message.' '.json_encode($e->context, JSON_UNESCAPED_SLASHES);
    });
    $client = new UltramsgClient('instance987', 'tok-SECRET-123');

    expect($client->queueSize())->toBeNull()
        ->and($client->sendChat('+919876500001', 'hi'))->toBeFalse();

    expect($lines)->toHaveCount(2)
        ->and(implode("\n", $lines))->not->toContain('tok-SECRET-123')->not->toContain('instance987')->toContain('timed out');
});

it('logs a failed Google call without the key', function () {
    config(['services.google_maps.key' => 'AIza-SECRET-KEY']);
    failWithUrl();
    $lines = [];
    Log::listen(function ($e) use (&$lines) {
        $lines[] = $e->message.' '.json_encode($e->context, JSON_UNESCAPED_SLASHES);
    });

    app(RouteLegs::class)->get([[30.1, 75.1, 30.2, 75.2]], 'km');
    app(StopDistances::class)->measure([29.0, 75.0], [[29.5, 75.5]]);

    expect($lines)->toHaveCount(2)
        ->and(implode("\n", $lines))->not->toContain('AIza-SECRET-KEY')->toContain('timed out');
});
