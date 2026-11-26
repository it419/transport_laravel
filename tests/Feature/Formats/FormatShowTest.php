<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy;

beforeEach(function () {
    $this->disk = Storage::fake('legacy_uploads');
    Legacy::role(1, 'admin');
});

function formatsAdmin(): void
{
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
}

function formatsRole(array $slugs): void
{
    Legacy::role(17, 'accountant');
    Legacy::managementType(28, 'Formats and Documents');
    Legacy::rolePermissions(17, ['management_type_id' => [28]] + array_fill_keys($slugs, '1'));
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 17])));
}

it('shows a format with its dates and a link to open the document', function () {
    formatsAdmin();
    $this->disk->put('formats/format_doc_document/1700000000.pdf', '%PDF-1.4');
    $id = Legacy::formatDocument(['format_name' => 'Leave form', 'added_date' => '2026-11-05', 'updated_date' => '2026-11-09']);

    $this->get(route('formats.show', $id))->assertOk()
        ->assertSeeInOrder(['Leave form', '05-11-2026', '09-11-2026'])
        ->assertSee(route('formats.document', $id), false);
});

it('says plainly when the file is not on this server instead of linking to nothing', function () {
    formatsAdmin();
    $id = Legacy::formatDocument(['format_doc_document' => 'only-on-the-live-server.pdf']);

    $this->get(route('formats.show', $id))->assertOk()
        ->assertSee('not on this server')
        ->assertDontSee(route('formats.document', $id), false);
});

it('needs view_formats for the page', function () {
    formatsRole(['formats']);

    $this->get(route('formats.show', Legacy::formatDocument()))->assertForbidden();
});

it('opens the document in the browser for anyone with the list permission (F3)', function () {
    formatsRole(['formats']);
    $this->disk->put('formats/format_doc_document/1700000000.pdf', '%PDF-1.4 test');
    $id = Legacy::formatDocument();

    $response = $this->get(route('formats.document', $id))->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->headers->get('content-disposition'))->toContain('inline')
        ->and($response->headers->get('x-content-type-options'))->toBe('nosniff');
});

it('refuses the document without the list permission, and 404s when removed, unknown or missing', function () {
    formatsRole(['view_formats']);
    $this->get(route('formats.document', Legacy::formatDocument()))->assertForbidden();

    formatsAdmin();
    $this->disk->put('formats/format_doc_document/1700000000.pdf', '%PDF');
    $this->get(route('formats.document', Legacy::formatDocument(['status' => '0'])))->assertNotFound();
    $this->get(route('formats.document', 999999))->assertNotFound();
    $this->get(route('formats.document', Legacy::formatDocument(['format_doc_document' => 'gone.pdf'])))->assertNotFound();
});

it('opens documents whose names hold slashes, percent signs or Gurmukhi', function (string $name) {
    formatsAdmin();
    $this->disk->put('formats/format_doc_document/1700000000.pdf', '%PDF');

    $this->get(route('formats.document', Legacy::formatDocument(['format_name' => $name])))->assertOk();
})->with(['Leave / Duty form', 'Out 100% form', 'ਛੁੱਟੀ ਫਾਰਮ', 'Back\slash']);

it('downloads spreadsheet and Word formats instead of opening them inline', function () {
    formatsAdmin();
    $this->disk->put('formats/format_doc_document/1747473110.xls', 'xls bytes');
    $id = Legacy::formatDocument(['format_name' => 'Student Unassign format', 'format_doc_document' => '1747473110.xls']);

    $response = $this->get(route('formats.document', $id))->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/vnd.ms-excel')
        ->and($response->headers->get('content-disposition'))->toContain('attachment');
});

it('treats a stored "0" (a failed CI3 upload) as no file', function () {
    formatsAdmin();
    $id = Legacy::formatDocument(['format_doc_document' => '0']);

    $this->get(route('formats.show', $id))->assertOk()->assertSee('No file uploaded')->assertDontSee('is not on this server');
    $this->get(route('formats.index'))->assertSee('No file');
});
