<?php

use App\Livewire\Agency\AgencyForm;
use App\Livewire\Agency\AgencyList;
use App\Livewire\Agency\AgencyShow;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Agency Management pages (CI3 Agency::agency, add_agency, saveagency, updateagency, view_agency, verify_agency, delete_row, download_agency; AG1–AG4). */
beforeEach(function () {
    $this->shop = Legacy::agencyType('Shop');
    $this->workshop = Legacy::agencyType('Workshop');
    Legacy::bank('State Bank of India');
    DB::table('banks')->where('bank_name', 'State Bank of India')->update(['bank_alias_name' => 'state_bank']);
    $this->approved = Legacy::agency($this->shop, 'Baldev Suit Wala', ['mobile_number' => '9416020331', 'agency_approval_status' => 1, 'added_date' => '2026-07-01 00:00:00']);
    $this->pending = Legacy::agency($this->workshop, 'Saini <b>Motor</b> Works', ['mobile_number' => '8901279538', 'pan_no' => 'old pan', 'added_date' => '2026-08-04 00:00:00']);
});

/** @return array<string, mixed> a valid new agency */
function agencyFields(array $over = []): array
{
    return $over + [
        'typeId' => 1, 'name' => 'Kollianwali Filling Station', 'gst' => 'NA', 'mobile' => '9872325020', 'pan' => 'AZAPS4427Q',
        'address' => 'Kollianwali, Sirsa', 'bank' => 'state_bank', 'branch' => 'Sirsa', 'account' => '30012345678', 'ifsc' => 'SBIN0001234',
        'relativeWorking' => 'No', 'relativeWho' => '', 'childStudying' => 'Yes', 'childWho' => 'Son, Akal Academy Baru Sahib',
    ];
}

function fillAgency($component, array $fields)
{
    foreach ($fields as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

it('lists agencies for the agency permission, with actions by permission', function () {
    agencySignIn(['agency', 'add_agency', 'view_agency', 'verify_agency', 'delete_agency']);

    Livewire::test(AgencyList::class)
        ->assertSeeInOrder(['Saini', 'Baldev Suit Wala'])
        ->assertSee('Saini &lt;b&gt;Motor&lt;/b&gt; Works', escape: false)
        ->assertSee('Not Approved')->assertSee('Workshop')
        ->assertSee(route('agency.edit', $this->pending))
        ->assertSee(route('agency.show', $this->pending))
        ->assertSeeHtml('wire:click="confirmApprove('.$this->pending.')"')
        ->assertDontSeeHtml('wire:click="confirmApprove('.$this->approved.')"')
        ->assertSeeHtml('wire:click="confirmDelete('.$this->pending.')"')
        ->assertDontSeeHtml('wire:click="confirmDelete('.$this->approved.')"') // approved: CI3 offered no delete
        ->set('type', $this->shop)->assertSee('Baldev Suit Wala')->assertDontSee('Saini')
        ->set('type', null)->set('approval', '0')->assertSee('Saini')->assertDontSee('Baldev')
        ->set('approval', '')->set('keyword', '9416')->assertSee('Baldev')->assertDontSee('Saini');
});

it('refuses the list without the permission and hides actions the role lacks', function () {
    agencySignIn(['view_agency']);
    $this->get(route('agency.index'))->assertForbidden();

    agencySignIn(['agency'], role: 25);
    Livewire::test(AgencyList::class)->assertDontSeeHtml('confirmApprove(')->assertDontSeeHtml('confirmDelete(')
        ->assertDontSee(route('agency.edit', $this->pending))->assertDontSee(route('agency.create'));
});

it('approves from the list after confirming (AG1), only with verify_agency', function () {
    agencySignIn(['agency', 'verify_agency']);

    Livewire::test(AgencyList::class)->call('confirmApprove', $this->pending)->assertDispatched('open-modal', 'agency-approve')
        ->call('approve')->assertDispatched('toast');
    expect((int) DB::table('agency')->where('agency_id', $this->pending)->value('agency_approval_status'))->toBe(1);

    agencySignIn(['agency'], role: 25);
    Livewire::test(AgencyList::class)->call('confirmApprove', $this->approved)->assertForbidden();
});

it('deletes an unused, unapproved agency, and refuses one that bills use, saying where (AG2)', function () {
    agencySignIn(['agency', 'delete_agency']);
    $used = Legacy::agency($this->shop, 'Used Shop');
    DB::table('trust_vehicle')->insert(['agency_id' => (string) $used]);

    Livewire::test(AgencyList::class)->call('confirmDelete', $used)->call('delete')
        ->assertDispatched('toast', message: 'Used Shop is used by 1 trust-vehicle bill and cannot be deleted.', tone: 'danger');
    Livewire::test(AgencyList::class)->call('confirmDelete', $this->pending)->call('delete')->assertDispatched('toast', tone: 'success');
    Livewire::test(AgencyList::class)->call('confirmDelete', $this->approved)->assertForbidden();

    expect(DB::table('agency')->where('agency_id', $used)->exists())->toBeTrue()
        ->and(DB::table('agency')->where('agency_id', $this->pending)->exists())->toBeFalse();
});

it('adds an agency in CI3\'s row shape', function () {
    $me = agencySignIn(['agency', 'add_agency']);

    fillAgency(Livewire::test(AgencyForm::class), agencyFields(['typeId' => $this->shop]))
        ->call('save')->assertHasNoErrors()->assertRedirect(route('agency.index'));

    $row = DB::table('agency')->where('agency_name', 'Kollianwali Filling Station')->first();
    expect((int) $row->agency_type_id)->toBe($this->shop)
        ->and($row->bank_name)->toBe('state_bank')
        ->and($row->any_child_studying)->toBe('Yes')
        ->and($row->yes_any_child_studying)->toBe('Son, Akal Academy Baru Sahib')
        ->and($row->yes_any_relative_working)->toBe('')
        ->and((int) $row->agency_approval_status)->toBe(0)
        ->and((int) $row->status)->toBe(1)
        ->and((int) $row->created_by)->toBe($me)
        ->and($row->added_date)->toBe(now()->format('Y-m-d').' 00:00:00');
});

it('refuses a name or mobile another agency has, naming it, and the formats CI3 checked in the browser (AG3, AG4)', function () {
    agencySignIn(['agency', 'add_agency']);

    fillAgency(Livewire::test(AgencyForm::class), agencyFields(['typeId' => $this->shop, 'name' => 'baldev suit wala']))
        ->call('save')->assertHasErrors(['name'])->assertSee('Baldev Suit Wala already has this name');
    fillAgency(Livewire::test(AgencyForm::class), agencyFields(['typeId' => $this->shop, 'mobile' => '8901279538']))
        ->call('save')->assertHasErrors(['mobile']);
    fillAgency(Livewire::test(AgencyForm::class), agencyFields(['typeId' => $this->shop, 'mobile' => '98765', 'pan' => 'ABCDE123', 'gst' => 'HRYHRTYHRT', 'ifsc' => '1234', 'childWho' => '']))
        ->call('save')->assertHasErrors(['mobile', 'pan', 'gst', 'ifsc', 'childWho']);
    fillAgency(Livewire::test(AgencyForm::class), agencyFields(['typeId' => $this->shop, 'gst' => '06ABBPR0950Q1ZB']))
        ->call('save')->assertHasNoErrors();
});

it('edits with add_agency or edit_agency, keeping the creator; old values that do not fit may stay (AG4)', function () {
    DB::table('agency')->where('agency_id', $this->pending)->update(['created_by' => 77]);
    agencySignIn(['agency', 'edit_agency']);

    Livewire::test(AgencyForm::class, ['agency' => $this->pending])
        ->assertSet('name', 'Saini <b>Motor</b> Works')->assertSet('pan', 'old pan')
        ->set('branch', 'Sirsa Road')->call('save')->assertHasNoErrors();

    expect(DB::table('agency')->where('agency_id', $this->pending)->value('branch_name'))->toBe('Sirsa Road')
        ->and((int) DB::table('agency')->where('agency_id', $this->pending)->value('created_by'))->toBe(77);

    Livewire::test(AgencyForm::class, ['agency' => $this->pending])->set('pan', 'still bad')->call('save')->assertHasErrors(['pan'])
        ->set('pan', 'ABCDE1234F')->set('mobile', '9416020331')->call('save')->assertHasErrors(['mobile']); // another agency's

    agencySignIn(['agency', 'view_agency'], role: 25);
    $this->get(route('agency.edit', $this->pending))->assertForbidden();
    $this->get(route('agency.create'))->assertForbidden();
});

it('warns before a rename that unlinks Manual Audit entries (AG3)', function () {
    DB::table('manual_audit_owned')->insert([['agency_name' => 'Baldev Suit Wala'], ['agency_name' => 'Baldev Suit Wala']]);
    agencySignIn(['agency', 'add_agency']);

    Livewire::test(AgencyForm::class, ['agency' => $this->approved])
        ->assertDontSee('Manual Audit entries name this agency')
        ->set('name', 'Baldev Suits')->assertSee('2 Manual Audit entries name this agency');
});

it('shows an agency with view_agency, and approves / unapproves it with verify_agency', function () {
    agencySignIn(['agency', 'view_agency', 'verify_agency']);

    Livewire::test(AgencyShow::class, ['agency' => $this->approved])
        ->assertSee('Baldev Suit Wala')->assertSee('State Bank of India')->assertSee('Approved')
        ->call('confirmApproval', false)->assertDispatched('open-modal', 'agency-approval')
        ->call('setApproval')->assertDispatched('toast');
    expect((int) DB::table('agency')->where('agency_id', $this->approved)->value('agency_approval_status'))->toBe(0);

    $this->get(route('agency.show', 999999))->assertNotFound();
    agencySignIn(['agency'], role: 25);
    $this->get(route('agency.show', $this->approved))->assertForbidden();
    Livewire::test(AgencyShow::class, ['agency' => $this->approved])->assertForbidden();
});

it('downloads CI3\'s CSV with the list permission and its filters', function () {
    agencySignIn(['agency']);

    $csv = $this->get(route('agency.export', ['type' => $this->shop]))->assertOk()->assertDownload()->streamedContent();
    expect($csv)->toContain('"Sr. No.","Agency Type","Agency Name","GST Number","Mobile Number","PAN No",Address,"Bank Name","Branch Name","Account Number","IFSC Code","Any Relative Working","Yes Any Relative Working","Any Child Studying","Yes Any Child Studying","Agency Approval Status"')
        ->toContain('1,Shop,"Baldev Suit Wala",NA,9416020331')
        ->not->toContain('Saini');

    agencySignIn(['view_agency'], role: 25);
    $this->get(route('agency.export'))->assertForbidden();
});

it('capitalises PAN, GST and IFSC as typed (review)', function () {
    agencySignIn(['agency', 'add_agency']);

    fillAgency(Livewire::test(AgencyForm::class), agencyFields(['typeId' => $this->shop, 'pan' => 'azaps4427q', 'gst' => 'na', 'ifsc' => 'sbin0001234']))
        ->assertSet('pan', 'AZAPS4427Q')->call('save')->assertHasNoErrors();

    expect(DB::table('agency')->where('agency_name', 'Kollianwali Filling Station')->value('ifsc_code'))->toBe('SBIN0001234');
});

it('refuses emoji, and quotes or backslashes in a new name, which CI3\'s Manual Audit puts into its SQL (review)', function () {
    agencySignIn(['agency', 'add_agency']);

    fillAgency(Livewire::test(AgencyForm::class), agencyFields(['typeId' => $this->shop, 'name' => 'Saini "Motor" Works', 'address' => 'Sirsa 🚌']))
        ->call('save')->assertHasErrors(['name', 'address']);
});

it('refuses every action without its own slug, leaving the agency as it was (review)', function () {
    $fresh = Legacy::agency($this->shop, 'Fresh Shop');
    agencySignIn(['agency', 'view_agency'], role: 26);

    Livewire::test(AgencyList::class)->call('confirmApprove', $fresh)->assertForbidden();
    Livewire::test(AgencyList::class)->call('approve')->assertForbidden();
    Livewire::test(AgencyList::class)->call('confirmDelete', $fresh)->assertForbidden();
    Livewire::test(AgencyList::class)->call('delete')->assertForbidden();
    Livewire::test(AgencyShow::class, ['agency' => $fresh])->call('confirmApproval', true)->assertForbidden();
    Livewire::test(AgencyShow::class, ['agency' => $fresh])->call('setApproval')->assertForbidden();

    expect(DB::table('agency')->where('agency_id', $fresh)->first())->agency_approval_status->toEqual(0)
        ->and(DB::table('agency')->where('agency_id', $fresh)->exists())->toBeTrue();
});

it('edits an old agency whose untouched name carries spaces and is shared (review)', function () {
    $a = Legacy::agency($this->shop, 'ABC Motors ', ['mobile_number' => '9000011111']);
    Legacy::agency($this->shop, 'ABC Motors', ['mobile_number' => '9000022222']);
    agencySignIn(['agency', 'edit_agency']);

    Livewire::test(AgencyForm::class, ['agency' => $a])->set('branch', 'New branch')->call('save')->assertHasNoErrors();
    expect(DB::table('agency')->where('agency_id', $a)->value('branch_name'))->toBe('New branch');
});

it('ignores a filter sent as a list instead of failing (review)', function () {
    agencySignIn(['agency']);

    $this->get(route('agency.export').'?approval[]=1&type[]=2')->assertOk();
});
