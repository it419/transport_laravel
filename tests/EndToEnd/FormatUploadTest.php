<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\EndToEndServer;

/** Formats uploads end to end on a real PHP server (Tests\Support\EndToEndServer explains why and how). */
beforeAll(fn () => EndToEndServer::start());
afterAll(fn () => EndToEndServer::stop());

beforeEach(function () {
    DB::table('format_document')->where('format_name', 'like', 'E2E %')->delete(); // left by a crashed run
    $this->staffId = EndToEndServer::signInUser();
    $this->maxFormat = (int) DB::table('format_document')->max('format_id');
});

afterEach(function () {
    DB::table('format_document')->where('format_id', '>', $this->maxFormat)->delete();
    EndToEndServer::removeUser();
});

it('signs in with a password, uploads a real PDF and stores it where CI3 reads it', function () {
    $page = visit(EndToEndServer::BASE.'/login/password');
    EndToEndServer::signIn($page)->navigate(EndToEndServer::BASE.'/formats/create')->type('#format_name', 'E2E leave form');
    EndToEndServer::pickFile($page, '#document', 'leave form.pdf', "%PDF-1.4\n".str_repeat('x', 50_000)."\n%%EOF", 'application/pdf');

    EndToEndServer::waitForUpload($page, '#document');
    $page->press('Save format')
        ->waitForText('Record saved successfully')
        ->assertSee('E2E leave form')
        ->assertNoJavaScriptErrors();

    $row = DB::table('format_document')->where('format_name', 'E2E leave form')->first();
    expect($row)->not->toBeNull()
        ->and($row->status)->toBe('1')
        ->and($row->created_by)->toBe((string) $this->staffId)
        ->and(file_get_contents(EndToEndServer::uploadsDir().'/formats/format_doc_document/'.$row->format_doc_document))->toStartWith('%PDF-1.4');
});

it('refuses an HTML page renamed to .pdf and stores nothing', function () {
    $filesBefore = glob(EndToEndServer::uploadsDir().'/formats/format_doc_document/*') ?: [];
    $page = visit(EndToEndServer::BASE.'/login/password');
    EndToEndServer::signIn($page)->navigate(EndToEndServer::BASE.'/formats/create')->type('#format_name', 'E2E sneaky');
    EndToEndServer::pickFile($page, '#document', 'not really.pdf', '<html><body>hello</body></html>', 'application/pdf');

    EndToEndServer::waitForUpload($page, '#document');
    $page->press('Save format')
        ->waitForText('must be a PDF, JPG, PNG, Word or Excel file')
        ->assertNoJavaScriptErrors();

    expect(DB::table('format_document')->where('format_name', 'E2E sneaky')->exists())->toBeFalse()
        ->and(glob(EndToEndServer::uploadsDir().'/formats/format_doc_document/*') ?: [])->toBe($filesBefore);
});
