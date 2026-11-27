<?php

use App\Livewire\Generators\BillForm;
use App\Livewire\Generators\BillList;
use App\Livewire\Generators\BillShow;
use App\Livewire\Generators\GeneratorForm;
use App\Livewire\Generators\GeneratorList;
use App\Livewire\Generators\GeneratorShow;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Generator Management pages (CI3 GeneratorController: list/add/edit/view generator, bills, approvals, CSV, PDF; GN1–GN5). */
beforeEach(function () {
    $this->disk = Storage::fake('legacy_uploads');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    foreach ([[2, 'inspactor'], [30, 'maintenance_in_charge'], [11, 'accounts']] as [$id, $slug]) {
        if (! DB::table('roles')->where('id', $id)->exists()) {
            Legacy::role($id, $slug);
        }
    }
    $this->north = Legacy::zonesRow('North');
    $this->kva = Legacy::generatorKva('62.5');
    $this->maker = Legacy::generatorMaker('Kirloskar');
    $this->gen = Legacy::generatorRow($this->north, $this->baru, $this->kva, $this->maker, 'ENG-1');
    $this->other = Legacy::generatorRow($this->north, $this->cheema, $this->kva, $this->maker, 'ENG-2');
    $this->service = Legacy::workType('Service');
    $this->agency = Legacy::agency(Legacy::agencyType('Workshop'), 'Baldev Motors', ['status' => 1]);
    $this->diesel = Legacy::material('Diesel', Legacy::materialType('Fuel'), Legacy::materialUnit('Litre'));
    $this->bill = Legacy::generatorBill($this->gen, ['work_type_id' => $this->service, 'agency_id' => $this->agency, 'bill_number' => 'INV-77', 'total_amount' => 900]);
    Legacy::generatorLine($this->bill, $this->diesel, 10, '90.00', '900.00');
    $this->otherBill = Legacy::generatorBill($this->other, ['bill_number' => 'INV-88']);
});

function genSignIn(string $role, array $slugs, array $academies = []): int
{
    $roleId = (int) DB::table('roles')->where('slug', $role)->value('id');
    Legacy::rolePermissions($roleId, ['management_type_id' => [43]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('lists the generators of the user\'s academies and refuses the list without the permission', function () {
    genSignIn('inspactor', ['list_generator', 'view_generator', 'add_generator', 'edit_generator'], [$this->baru]);

    Livewire::test(GeneratorList::class)->assertSee('ENG-1')->assertDontSee('ENG-2')->assertSee('Kirloskar')
        ->assertSee(route('generators.show', $this->gen))->assertSee(route('generators.edit', $this->gen))->assertSee(route('generators.create'));

    genSignIn('accounts', ['generator_bills']);
    $this->get(route('generators.index'))->assertForbidden();
});

it('adds a generator with a document, in one of the user\'s academies only', function () {
    genSignIn('inspactor', ['list_generator', 'add_generator'], [$this->baru]);

    Livewire::test(GeneratorForm::class)->set('zoneId', $this->north)->set('academyId', $this->baru)->set('engineNo', 'ENG-9')->set('generatorType', 'Silent')
        ->set('manufacturingDate', '2021-01-01')->set('purchaseDate', '2021-02-01')->set('coolingType', 'Air Cooled')->set('cylinders', '4')->set('fuelType', 'Diesel')
        ->set('makerId', $this->maker)->set('kvaId', $this->kva)->set('average', '3')->set('baseType', 'Fixed')->set('picture', Uploads::file('gen.jpg', Uploads::jpegBytes()))
        ->call('save')->assertHasNoErrors()->assertRedirect(route('generators.index'));
    $row = DB::table('generators')->where('engine_no', 'ENG-9')->first();
    expect($this->disk->exists('generator/picture/'.$row->picture))->toBeTrue();

    Livewire::test(GeneratorForm::class)->set('academyId', $this->cheema)->call('save')->assertHasErrors(['academyId']);
});

it('shows a generator\'s page with its bills and spend (GN4); another academy\'s is not found', function () {
    genSignIn('inspactor', ['list_generator', 'view_generator', 'generator_bills', 'view_generator_bill'], [$this->baru]);

    Livewire::test(GeneratorShow::class, ['generator' => $this->gen])->assertSee('ENG-1')->assertSee('INV-77')->assertSee('900.00');
    $this->get(route('generators.show', $this->other))->assertNotFound();
});

it('lists bills of the user\'s academies with filters, and offers CSV and report with csv_download', function () {
    genSignIn('inspactor', ['generator_bills', 'view_generator_bill', 'csv_download'], [$this->baru]);

    Livewire::test(BillList::class)->assertSee('INV-77')->assertDontSee('INV-88')->assertSee(route('generators.bills.export'))
        ->set('approval', 'maintenance')->assertDontSee('INV-77');

    $csv = $this->get(route('generators.bills.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('INV-77')->not->toContain('INV-88');
    $this->get(route('generators.bills.report', ['all' => 1]))->assertOk()->assertSee('Generator bills')->assertSee('INV-77');

    genSignIn('accounts', ['generator_bills']);
    $this->get(route('generators.bills.export'))->assertForbidden();
});

it('adds a bill with lines worked out on the server (GN2), only for the user\'s generators', function () {
    genSignIn('inspactor', ['generator_bills', 'add_generator_bill'], [$this->baru]);

    Livewire::test(BillForm::class)->set('generatorId', $this->gen)->set('workTypeId', $this->service)->set('agencyId', $this->agency)
        ->set('estimateTitle', 'Service')->set('billNumber', 'INV-90')->set('billDate', '2026-11-20')->set('meterReading', '160')
        ->set('lines.0.materialId', $this->diesel)->set('lines.0.quantity', '34.29')->set('lines.0.amount', '3000.38')
        ->set('billCopy', Uploads::pdf('bill.pdf'))
        ->call('save')->assertHasNoErrors()->assertRedirect(route('generators.bills.index'));
    $row = DB::table('generator_bill')->where('bill_number', 'INV-90')->first();
    expect($row)->total_amount->toEqual('3000.38')->academy_id->toEqual($this->baru)
        ->and($this->disk->exists('generator/bill_copy/'.$row->bill_copy))->toBeTrue();

    Livewire::test(BillForm::class)->set('generatorId', $this->other)->call('save')->assertHasErrors(['generatorId']);
});

it('edits a bill until the inspector approves it; then the page offers no edit (GN3)', function () {
    genSignIn('inspactor', ['generator_bills', 'view_generator_bill', 'edit_generator_bill', 'delete_generator_bill', 'verify_generator_bill'], [$this->baru]);

    Livewire::test(BillForm::class, ['bill' => $this->bill])->assertSet('billNumber', 'INV-77')->assertSet('lines.0.amount', '900.00')
        ->set('billNumber', 'INV-77A')->call('save')->assertHasNoErrors();
    expect(DB::table('generator_bill')->where('id', $this->bill)->value('bill_number'))->toBe('INV-77A');

    Livewire::test(BillShow::class, ['bill' => $this->bill])->call('confirmInspector', true)->call('decide')->assertDispatched('toast', tone: 'success')
        ->assertDontSee(route('generators.bills.edit', $this->bill));
    $this->get(route('generators.bills.edit', $this->bill))->assertForbidden();
});

it('runs the approvals in order with their own permissions; maintenance needs one of CI3\'s roles (GN1)', function () {
    genSignIn('maintenance_in_charge', ['generator_bills', 'view_generator_bill', 'verify_bill_maintenance'], [$this->baru]);
    Livewire::test(BillShow::class, ['bill' => $this->bill])->assertDontSee('Approve for maintenance') // inspector first
        ->call('confirmMaintenance', true)->assertForbidden();

    DB::table('generator_bill')->where('id', $this->bill)->update(['approved_by_inspactor' => 1]);
    Livewire::test(BillShow::class, ['bill' => $this->bill])->call('confirmMaintenance', false)->set('remarks', 'Rates too high')->call('decide')
        ->assertDispatched('toast', tone: 'success');
    expect(DB::table('generator_bill')->where('id', $this->bill)->first())->approved_by_maintenance->toEqual(2)->description->toBe('Rates too high');

    genSignIn('inspactor', ['generator_bills', 'view_generator_bill', 'verify_bill_maintenance'], [$this->baru]); // the slug, not the role
    Livewire::test(BillShow::class, ['bill' => $this->bill])->call('confirmMaintenance', true)->assertForbidden();
});

it('keeps another academy\'s bill and its documents out of reach', function () {
    DB::table('generator_bill')->where('id', $this->otherBill)->update(['bill_copy' => 'x.pdf']);
    genSignIn('inspactor', ['generator_bills', 'view_generator_bill', 'edit_generator_bill'], [$this->baru]);

    $this->get(route('generators.bills.show', $this->otherBill))->assertNotFound();
    $this->get(route('generators.bills.document', [$this->otherBill, 'bill_copy']))->assertNotFound();
    $this->get(route('generators.bills.edit', $this->otherBill))->assertNotFound();
});

it('prints the current month\'s bills unless a month or year is chosen, with a way to print every bill (user, 2026-11-27)', function () {
    genSignIn('inspactor', ['generator_bills', 'csv_download'], [$this->baru]);

    \Illuminate\Support\Carbon::setTestNow('2026-10-20 10:00:00');
    $this->get(route('generators.bills.report'))->assertOk()->assertSee('INV-77')->assertSee('October 2026');

    \Illuminate\Support\Carbon::setTestNow('2026-11-27 10:00:00');
    $this->get(route('generators.bills.report'))->assertOk()->assertDontSee('INV-77')->assertSee('November 2026')
        ->assertSee(route('generators.bills.report', ['all' => 1]));
    $this->get(route('generators.bills.report', ['year' => 2026]))->assertOk()->assertSee('INV-77');
    $this->get(route('generators.bills.report', ['month' => 10, 'year' => 2026]))->assertOk()->assertSee('INV-77');
    $this->get(route('generators.bills.report', ['all' => 1]))->assertOk()->assertSee('INV-77')->assertDontSee(route('generators.bills.report', ['all' => 1]));
});
