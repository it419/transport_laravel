<?php

use App\Livewire\Documents\DocumentPage;
use App\Livewire\Documents\IssuedPage;
use App\Shell\ManagementFigures;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    Storage::fake('legacy_uploads');
    Legacy::vehicleCategory(9, 'School Bus');
    $this->academy = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'vehicle_sub_type' => 9, 'academy_id' => $this->academy, 'permit_valid_upto' => '2026-10-01', 'fit_up_to' => '2027-05-01']);
    $this->row = Legacy::documentRow($this->bus, 9, ['rc_document' => 'At Office', 'permit_document' => 'At Office', 'fitness_document' => 'Lost']);
    $this->fresh = Legacy::vehicle(['rc_number' => 'PB65BUS002', 'vehicle_sub_type' => 9, 'academy_id' => $this->academy]);
});
afterEach(fn () => Carbon::setTestNow());

/** Signs in a staff member whose role holds these Document Management slugs and who works with these academies (admins see all). */
function documentsSignIn(array $slugs = [], array $groups = [47], bool $admin = false, int $role = 17, array $academies = []): int
{
    $roleId = $admin ? 1 : $role;
    Legacy::role($roleId, $admin ? 'admin' : 'documents_role_'.$roleId);
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => $groups] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('needs each page\'s slug within the Document Management group (DM1)', function () {
    documentsSignIn(['add_document', 'document_log', 'csv_download'], groups: [52], role: 6);
    $this->get(route('documents.index'))->assertForbidden();
    $this->get(route('documents.issued'))->assertForbidden();
    $this->get(route('documents.export'))->assertForbidden();

    documentsSignIn(['add_document']);
    $this->get(route('documents.index'))->assertOk();
    $this->get(route('documents.issued'))->assertForbidden();

    documentsSignIn(['document_log', 'csv_download'], role: 30);
    $this->get(route('documents.issued'))->assertOk();
    $this->get(route('documents.export'))->assertOk();
});

it('lists a category\'s papers with their figures and expiry flags (DM6)', function () {
    documentsSignIn(['add_document'], academies: [$this->academy]);

    Livewire::test(DocumentPage::class)->set('categoryId', 9)
        ->assertSeeInOrder(['PB65BUS001', 'Expired on 01-10-2026', 'Valid up to 01-05-2027', 'PB65BUS002'])
        ->assertSeeInOrder(['>1<', 'held after expiry'])
        ->assertSet('papers.'.$this->bus.'.fitness', 'Lost')
        ->assertSet('papers.'.$this->fresh.'.rc', '');
});

it('sets a paper for the whole category, then saves (DM7)', function () {
    $staff = documentsSignIn(['add_document'], academies: [$this->academy]);

    Livewire::test(DocumentPage::class)->set('categoryId', 9)
        ->set('fill.rc', 'Photocopy')->call('applyToAll', 'rc')
        ->assertSet('papers.'.$this->fresh.'.rc', 'Photocopy')->assertSet('unsaved', true)
        ->call('save')->assertSet('unsaved', false)->assertDispatched('documents-clean');

    expect(DB::table('document_type')->where('vehicle_id', $this->bus)->value('rc_document'))->toBe('Photocopy')
        ->and(DB::table('document_type')->where('vehicle_id', $this->fresh)->first())->toMatchArray(['rc_document' => 'Photocopy', 'created_by' => $staff]);
});

it('refuses a made-up status sent to the page', function () {
    documentsSignIn(['add_document'], academies: [$this->academy]);

    Livewire::test(DocumentPage::class)->set('categoryId', 9)
        ->set('papers.'.$this->bus.'.rc', 'Under the seat')->call('save')->assertHasErrors('papers.'.$this->bus.'.rc');
    Livewire::test(DocumentPage::class)->set('categoryId', 9)->set('fill.rc', 'Under the seat')->call('applyToAll', 'rc')->assertStatus(422);
});

it('issues papers with a receipt, shows them out, and marks them returned (DM4)', function () {
    documentsSignIn(['document_log'], academies: [$this->academy]);

    Livewire::test(IssuedPage::class)
        ->set('vehicleId', $this->bus)->set('issuePapers', ['rc', 'permit'])->set('issuedTo', 'Gurpreet Singh')
        ->set('mobile', '98765 00000')->set('issuedOn', '2026-10-01')->set('purpose', 'Permit renewal')
        ->set('file', Uploads::pdf('receipt.pdf'))
        ->call('issue')->assertHasNoErrors()->assertDispatched('toast')
        ->assertSeeInOrder(['PB65BUS001', 'RC, Permit', 'Gurpreet Singh', '9876500000', '01-10-2026', '44 days'])
        ->assertSeeInOrder(['>1<', 'out for over 30 days']);

    $issue = DB::table('lv_document_issues')->where('vehicle_id', $this->bus)->first();
    $this->get(route('documents.file', $issue->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    Livewire::test(IssuedPage::class)
        ->call('confirmReturn', 'i'.$issue->id)->assertDispatched('open-modal', 'mark-returned')
        ->set('returnedOn', '2026-09-01')->call('markReturned')->assertHasErrors('returnedOn')
        ->set('returnedOn', '2026-11-13')->call('markReturned')->assertHasNoErrors()
        ->assertSee('No papers out')->assertSeeInOrder(['History', 'PB65BUS001', '01-10-2026', '13-11-2026'])
        ->call('confirmReturn', 'i'.$issue->id)->assertNotDispatched('open-modal')->assertDispatched('toast'); // a second click: quiet

    expect(DB::table('document_type')->where('id', $this->row)->value('rc_document'))->toBe('At Office');
});

it('validates the issue form', function () {
    documentsSignIn(['document_log'], academies: [$this->academy]);

    Livewire::test(IssuedPage::class)
        ->set('vehicleId', 999999)->set('issuedTo', '')->set('mobile', '12345')->set('issuedOn', '2030-01-01')
        ->set('file', Uploads::file('page.html', '<html></html>'))
        ->call('issue')->assertHasErrors(['vehicleId', 'issuePapers', 'issuedTo', 'mobile', 'issuedOn', 'file']);
});

it('closes papers issued in the old system and exports the CSV like CI3\'s', function () {
    documentsSignIn(['document_log', 'csv_download'], academies: [$this->academy]);
    DB::table('document_type')->where('id', $this->row)->update(['fitness_document' => 'Issued', 'issued_name' => 'Old driver', 'issued_date' => '2025-12-01']);

    Livewire::test(IssuedPage::class)->assertSee('No issue on record here')
        ->call('confirmReturn', 'v'.$this->bus)->call('markReturned')->assertHasNoErrors();
    expect(DB::table('document_type')->where('id', $this->row)->value('fitness_document'))->toBe('At Office');

    $csv = $this->get(route('documents.export', ['category' => 9]))->assertOk()->streamedContent();
    expect($csv)->toStartWith("\u{FEFF}SRNO,\"RC Number\"")->toContain('1,PB65BUS001,,"Baru Sahib","School Bus","At office",2026-10-01,"At office",2027-05-01,"At office",2025-12-01');
});

it('shows why papers that are already out cannot be issued again', function () {
    documentsSignIn(['document_log'], academies: [$this->academy]);
    DB::table('document_type')->where('id', $this->row)->update(['rc_document' => 'Issued']);

    Livewire::test(IssuedPage::class)
        ->set('vehicleId', $this->bus)->assertSee('RC is already out for this vehicle')
        ->set('issuePapers', ['rc'])->set('issuedTo', 'Someone')
        ->call('issue')->assertHasErrors('issuePapers')->assertSee('RC is already out. Mark it returned first.');
});

it('re-checks the permission on every action, not only when the page opens (security checklist 2)', function () {
    documentsSignIn(['add_document', 'document_log'], academies: [$this->academy]);
    DB::table('document_type')->where('id', $this->row)->update(['rc_document' => 'Issued']);
    // One component per action, all opened while the role still had the permissions (an error ends a test component).
    $pages = [
        'save' => Livewire::test(DocumentPage::class)->set('categoryId', 9),
        'applyToAll' => Livewire::test(DocumentPage::class)->set('categoryId', 9),
        'issue' => Livewire::test(IssuedPage::class)->set('vehicleId', $this->fresh)->set('issuePapers', ['rc'])->set('issuedTo', 'X'),
        'confirmReturn' => Livewire::test(IssuedPage::class),
        'markReturned' => Livewire::test(IssuedPage::class)->call('confirmReturn', 'v'.$this->bus),
    ];
    DB::table('staff_permission')->where('role_id', 17)->update(['permission_data' => serialize(['management_type_id' => [47]])]);
    app()->forgetScopedInstances();

    $pages['save']->call('save')->assertForbidden();
    $pages['applyToAll']->call('applyToAll', 'rc')->assertForbidden();
    $pages['issue']->call('issue')->assertForbidden();
    $pages['confirmReturn']->call('confirmReturn', 'v'.$this->bus)->assertForbidden();
    $pages['markReturned']->call('markReturned')->assertForbidden();

    expect(DB::table('document_type')->where('id', $this->row)->value('rc_document'))->toBe('Issued')
        ->and(DB::table('document_type')->where('vehicle_id', $this->fresh)->exists())->toBeFalse();
});

it('shows CI3\'s fitness "Not Applicable" as Not applicable, and keeps it when the row is saved', function () {
    documentsSignIn(['add_document'], academies: [$this->academy]);
    DB::table('document_type')->where('id', $this->row)->update(['fitness_document' => 'Not Applicable1']);

    Livewire::test(DocumentPage::class)->set('categoryId', 9)
        ->assertSeeInOrder(['Fitness', 'Not applicable'])->assertDontSee('(old value)')
        ->set('papers.'.$this->bus.'.rc', 'Lost')->call('save')->assertHasNoErrors();

    expect(DB::table('document_type')->where('id', $this->row)->first())->toMatchArray(['rc_document' => 'Lost', 'fitness_document' => 'Not Applicable1']);
});

it('limits the documents page to the user\'s academies: listed, filled and saved (H7)', function () {
    $other = Legacy::academyNamed('Cheema');
    $theirs = Legacy::vehicle(['rc_number' => 'PB10OTH009', 'vehicle_sub_type' => 9, 'academy_id' => $other]);
    $theirRow = Legacy::documentRow($theirs, 9, ['rc_document' => 'At Office']);
    documentsSignIn(['add_document'], academies: [$this->academy]);

    Livewire::test(DocumentPage::class)->set('categoryId', 9)
        ->assertSee('PB65BUS001')->assertDontSee('PB10OTH009')
        ->set('fill.rc', 'Lost')->call('applyToAll', 'rc')
        ->set('papers.'.$theirs.'.rc', 'Lost')->call('save')->assertHasNoErrors();

    expect(DB::table('document_type')->where('id', $theirRow)->value('rc_document'))->toBe('At Office')
        ->and(DB::table('document_type')->where('id', $this->row)->value('rc_document'))->toBe('Lost');

    documentsSignIn(admin: true);
    Livewire::test(DocumentPage::class)->set('categoryId', 9)->assertSee('PB65BUS001')->assertSee('PB10OTH009');
});

it('shows staff with no academies no vehicles on the documents page (H7)', function () {
    documentsSignIn(['add_document']);

    Livewire::test(DocumentPage::class)->set('categoryId', 9)->assertDontSee('PB65BUS001')->assertSet('papers', []);
});

it('limits the issued page, its actions, files and the CSV to the user\'s academies (H7)', function () {
    $other = Legacy::academyNamed('Cheema');
    $theirs = Legacy::vehicle(['rc_number' => 'PB10OTH009', 'vehicle_sub_type' => 9, 'academy_id' => $other]);
    $theirRow = Legacy::documentRow($theirs, 9, ['rc_document' => 'Issued', 'issued_name' => 'Other Driver', 'issued_date' => '2026-11-01', 'issued_file' => 'their-row.pdf']);
    $theirIssue = DB::table('lv_document_issues')->insertGetId(['vehicle_id' => $theirs, 'papers' => 'permit', 'issued_to' => 'Other Clerk', 'issued_on' => '2026-11-02',
        'returned_on' => '2026-11-10', 'file' => 'their-issue.pdf', 'created_at' => now(), 'updated_at' => now()]);
    // Written just before they are asked for: the faked disk's folder is shared with other test runs.
    $receipts = function () {
        Storage::disk('legacy_uploads')->put('document/their-row.pdf', Uploads::pdf()->getContent());
        Storage::disk('legacy_uploads')->put('document/their-issue.pdf', Uploads::pdf()->getContent());
    };
    documentsSignIn(['document_log', 'csv_download'], academies: [$this->academy]);

    Livewire::test(IssuedPage::class)
        ->assertDontSee('PB10OTH009')->assertDontSee('Other Driver')->assertDontSee('Other Clerk')
        ->assertViewHas('vehicles', fn ($v) => isset($v[$this->bus]) && ! isset($v[$theirs]))
        ->assertViewHas('returnedThisMonth', 0)
        ->call('confirmReturn', 'v'.$theirs)->assertNotDispatched('open-modal')
        ->set('vehicleId', $theirs)->assertViewHas('selectedOut', [])->assertDontSee('PB10OTH009')
        ->set('issuePapers', ['permit'])->set('issuedTo', 'Someone')->call('issue')->assertHasErrors('vehicleId');
    Livewire::withQueryParams(['vehicle' => $theirs])->test(IssuedPage::class)->assertSet('vehicleId', null);

    expect(DB::table('document_type')->where('id', $theirRow)->value('permit_document'))->toBe('')
        ->and(DB::table('lv_document_issues')->where('vehicle_id', $theirs)->count())->toBe(1);
    $receipts();
    $this->get(route('documents.file', $theirIssue))->assertNotFound();
    $this->get(route('documents.row-file', $theirRow))->assertNotFound();
    expect($this->get(route('documents.export'))->assertOk()->streamedContent())->toContain('PB65BUS001')->not->toContain('PB10OTH009');

    documentsSignIn(['document_log', 'csv_download'], admin: true);
    Livewire::test(IssuedPage::class)->assertSee('PB10OTH009')->assertSee('Other Clerk')->assertViewHas('returnedThisMonth', 1);
    $receipts();
    $this->get(route('documents.file', $theirIssue))->assertOk();
    $this->get(route('documents.row-file', $theirRow))->assertOk();
    expect($this->get(route('documents.export'))->assertOk()->streamedContent())->toContain('PB10OTH009');
});

it('re-checks the academy when papers are marked returned (H7)', function () {
    $staff = documentsSignIn(['document_log'], academies: [$this->academy]);
    DB::table('document_type')->where('id', $this->row)->update(['rc_document' => 'Issued']);
    $page = Livewire::test(IssuedPage::class)->call('confirmReturn', 'v'.$this->bus)->assertDispatched('open-modal', 'mark-returned');

    DB::table('staff_academy')->where('staff_id', $staff)->delete();
    $page->call('markReturned');

    expect(DB::table('document_type')->where('id', $this->row)->value('rc_document'))->toBe('Issued');
});

it('counts papers out on the home block within the user\'s academies (H7)', function () {
    $other = Legacy::academyNamed('Cheema');
    $theirs = Legacy::vehicle(['rc_number' => 'PB10OTH009', 'vehicle_sub_type' => 9, 'academy_id' => $other]);
    Legacy::documentRow($theirs, 9, ['rc_document' => 'Issued']);
    DB::table('document_type')->where('id', $this->row)->update(['rc_document' => 'Issued']);
    $block = ['pages' => [['path' => 'document/document_log']]];

    documentsSignIn(['document_log'], academies: [$this->academy]);
    expect(app(ManagementFigures::class)->for(auth()->user(), $block)['value'])->toBe(1);

    documentsSignIn(admin: true);
    expect(app(ManagementFigures::class)->for(auth()->user(), $block)['value'])->toBe(2);
});

it('escapes CSV text a spreadsheet would run as a formula (H12)', function () {
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['rc_number' => '=1+1']);
    documentsSignIn(['csv_download'], academies: [$this->academy]);

    expect($this->get(route('documents.export', ['category' => 9]))->assertOk()->streamedContent())->toContain("1,'=1+1,,\"Baru Sahib\"");
});
