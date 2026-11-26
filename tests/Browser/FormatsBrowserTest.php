<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy;

/** Formats and Documents in a real browser, with a real file chosen in the file picker. */
beforeEach(function () {
    Carbon::setTestNow('2026-11-11 10:30:00');
    $this->disk = Storage::fake('legacy_uploads');
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
});
afterEach(fn () => Carbon::setTestNow());

it('removes a format after confirming, and it leaves the list', function () {
    $id = Legacy::formatDocument(['format_name' => 'Old duty slip']);

    visit('/formats')
        ->assertSee('Old duty slip')
        ->click('button[aria-label="Actions"]')
        ->click('[wire\:click="confirmDeactivate('.$id.')"]')
        ->waitForText('Remove this format?')
        ->click('[wire\:click="deactivate"]')
        ->waitForText('Format removed from the list.')
        ->assertDontSee('Old duty slip')
        ->assertNoJavaScriptErrors();

    expect(DB::table('format_document')->where('format_id', $id)->value('status'))->toBe('0');
});

it('opens a stored PDF from the view page, and explains a file that is not on this server', function () {
    $this->disk->put('formats/format_doc_document/1700000000.pdf', "%PDF-1.4\n%%EOF");
    $here = Legacy::formatDocument(['format_name' => 'Leave form', 'format_doc_document' => '1700000000.pdf']);
    $gone = Legacy::formatDocument(['format_name' => 'Old form', 'format_doc_document' => '1600000000.pdf']);

    visit('/formats/'.$here)
        ->assertSeeLink('Open document')
        ->assertNoJavaScriptErrors();

    visit('/formats/'.$gone)
        ->assertSee('is not on this server')
        ->assertDontSeeLink('Open document');
});

it('works on a phone and in dark mode', function () {
    Legacy::formatDocument(['format_name' => 'Leave form']);

    visit('/formats')->on()->mobile()->inDarkMode()
        ->assertSee('Leave form')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});
