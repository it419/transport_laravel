<?php

use App\Livewire\Formats\FormatForm;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

beforeEach(fn () => Storage::fake('legacy_uploads'));

function formatFormSignIn(string $role, array $slugs = []): int
{
    $roleId = $role === 'admin' ? 1 : 17;
    Legacy::role($roleId, $role);
    if ($slugs !== []) {
        Legacy::managementType(28, 'Formats and Documents');
        Legacy::rolePermissions($roleId, ['management_type_id' => [28]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('needs add_formats to add, and add_formats plus update_formats to edit (F6)', function () {
    formatFormSignIn('accountant', ['formats', 'add_formats']);
    $id = Legacy::formatDocument();

    $this->get(route('formats.create'))->assertOk()->assertSee('Add format');
    $this->get(route('formats.edit', $id))->assertForbidden();
});

it('refuses the add page without add_formats', function () {
    formatFormSignIn('accountant', ['formats', 'update_formats']);

    $this->get(route('formats.create'))->assertForbidden();
});

it('adds a format with its file and returns to the list with CI3’s message', function () {
    $staff = formatFormSignIn('admin');

    Livewire::test(FormatForm::class)
        ->set('format_name', 'Leave form')
        ->set('document', Uploads::pdf('leave.pdf', 200))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('formats.index'));

    $row = DB::table('format_document')->first();
    expect($row)->toMatchArray(['format_name' => 'Leave form', 'created_by' => (string) $staff, 'status' => '1']);
    Storage::disk('legacy_uploads')->assertExists('formats/format_doc_document/'.$row->format_doc_document);
    expect(session('toast'))->toMatchArray(['message' => 'Record saved successfully']);
});

it('requires a name and a file to add, and refuses names that do not fit or hold emoji', function () {
    formatFormSignIn('admin');

    Livewire::test(FormatForm::class)->call('save')->assertHasErrors(['format_name' => 'required', 'document' => 'required']);
    Livewire::test(FormatForm::class)->set('format_name', str_repeat('a', 122))->call('save')->assertHasErrors(['format_name' => 'max']);
    Livewire::test(FormatForm::class)->set('format_name', "Form \u{1F4C4}")->call('save')->assertHasErrors(['format_name']);
});

it('refuses files of other types or over 10 MB', function () {
    formatFormSignIn('admin');

    Livewire::test(FormatForm::class)->set('format_name', 'X')->set('document', Uploads::file('macro.docm', 'not a document'))
        ->call('save')->assertHasErrors(['document']);
    Livewire::test(FormatForm::class)->set('format_name', 'X')->set('document', Uploads::pdf('big.pdf', 10241))
        ->call('save')->assertHasErrors(['document']);

    expect(DB::table('format_document')->count())->toBe(0);
});

it('edits the name and keeps the file when none is chosen', function () {
    formatFormSignIn('admin');
    $id = Legacy::formatDocument(['format_name' => 'Old', 'format_doc_document' => 'old.pdf']);

    Livewire::test(FormatForm::class, ['format' => $id])
        ->assertSet('format_name', 'Old')->assertSee('old.pdf')
        ->set('format_name', 'New')->call('save')
        ->assertHasNoErrors()->assertRedirect(route('formats.index'));

    expect(DB::table('format_document')->where('format_id', $id)->first())->toMatchArray(['format_name' => 'New', 'format_doc_document' => 'old.pdf'])
        ->and(session('toast'))->toMatchArray(['message' => 'Formats record updated successfully']);
});

it('returns 404 for an unknown or removed format', function () {
    formatFormSignIn('admin');

    $this->get(route('formats.edit', 999999))->assertNotFound();
    $this->get(route('formats.edit', Legacy::formatDocument(['status' => '0'])))->assertNotFound();
});

it('accepts a real old-style Excel file far bigger than 64 KB', function () {
    formatFormSignIn('admin');

    Livewire::test(FormatForm::class)->set('format_name', 'Mileage sheet')->set('document', Uploads::oldOffice('mileage.xls', 400))
        ->call('save')->assertHasNoErrors();

    expect(DB::table('format_document')->value('format_doc_document'))->toEndWith('.xls');
});

it('accepts Word and Excel forms, but not macro-enabled ones, even renamed', function () {
    formatFormSignIn('admin');

    Livewire::test(FormatForm::class)->set('format_name', 'Mileage sheet')
        ->set('document', Uploads::xlsx())
        ->call('save')->assertHasNoErrors();
    Livewire::test(FormatForm::class)->set('format_name', 'Macro sheet')
        ->set('document', Uploads::xlsm('sheet.xlsx'))
        ->call('save')->assertHasErrors(['document']);

    expect(DB::table('format_document')->pluck('format_doc_document')->all())->toHaveCount(1);
});

it('shows recently added formats beside the form, and a drop zone for the document', function () {
    formatFormSignIn('admin');
    Legacy::formatDocument(['format_name' => 'Leave application', 'added_date' => '2026-11-05']);
    Legacy::formatDocument(['format_name' => 'Duty slip', 'added_date' => '2026-10-01']);
    Legacy::formatDocument(['format_name' => 'Removed form', 'status' => '0']);

    $this->get(route('formats.create'))->assertOk()
        ->assertSeeInOrder(['Recently added', 'Leave application', '05-11-2026', 'Duty slip'])
        ->assertDontSee('Removed form')
        ->assertSee('Drop a file here or')
        ->assertSee('wire:model="document"', false);
});
