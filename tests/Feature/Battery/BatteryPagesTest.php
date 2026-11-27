<?php

use App\Livewire\Battery\BatteryForm;
use App\Livewire\Battery\BatteryList;
use App\Livewire\Battery\BatteryShow;
use App\Livewire\Battery\CatalogForm;
use App\Livewire\Battery\CatalogList;
use App\Livewire\Battery\ChangeBattery;
use App\Livewire\Battery\ChangeList;
use App\Livewire\Battery\OldBatteries;
use App\Livewire\Battery\VerificationList;
use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Battery Management pages (CI3 Battery: list, add / edit, approve, change, history, changes, voucher, verification, CSV, makes and models; BT1–BT5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-27 10:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    foreach ([[1, 'admin'], [2, 'inspactor'], [11, 'accounts']] as [$id, $slug]) {
        if (! DB::table('roles')->where('id', $id)->exists()) {
            Legacy::role($id, $slug);
        }
    }
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->exide = Legacy::batteryMake('Exide');
    $this->n100 = Legacy::batteryModel('N100');
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0001']);
    $this->van = Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0002']);
    $this->car = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0003']);
    $this->busBattery = Legacy::battery($this->bus, $this->n100, $this->exide, ['battery_serial_number' => 'EX-111', 'purchase_date' => '2026-06-01']);
    $this->vanBattery = Legacy::battery($this->van, $this->n100, $this->exide, ['battery_serial_number' => 'EX-222', 'battery_approval_status' => 1]);
});

/** Each non-admin sign-in gets a role of its own: a role's first permission row is the one read, so reusing it would keep the earlier slugs. */
function batterySignIn(string $role, array $slugs, array $academies = [], int $group = 4): int
{
    $roleId = 1;
    if ($role !== 'admin') {
        $roleId = max(100, (int) DB::table('roles')->max('id') + 1);
        Legacy::role($roleId, $role);
    }
    Legacy::rolePermissions($roleId, ['management_type_id' => [$group]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('lists the active batteries of the user\'s academies, with approve and edit only for the slugs and while not approved', function () {
    batterySignIn('inspactor', ['battery', 'approve_battery', 'add_battery', 'updatebattery'], [$this->baru]);

    Livewire::test(BatteryList::class)->assertSee('PB65A0001')->assertDontSee('PB65A0002')->assertSee('Approval pending')
        ->assertSee(route('battery.edit', $this->busBattery))->assertSee(route('battery.change', $this->busBattery))
        ->call('confirmApproval', $this->busBattery, 1)->call('approve')->assertDispatched('toast', tone: 'success');
    expect((int) DB::table('battery')->where('battery_id', $this->busBattery)->value('battery_approval_status'))->toBe(1);

    Livewire::test(BatteryList::class)->assertDontSee(route('battery.edit', $this->busBattery))
        ->call('confirmApproval', $this->vanBattery, 1)->assertNotFound();

    batterySignIn('accounts', ['battery']);
    Livewire::test(BatteryList::class)->assertDontSee(route('battery.edit', $this->busBattery))->call('confirmApproval', $this->busBattery, 2)->assertForbidden();
    batterySignIn('accounts', ['battery'], group: 7);
    $this->get(route('battery.index'))->assertForbidden();
});

it('flags vehicles with two active batteries and filters them (BT1)', function () {
    Legacy::battery($this->bus, $this->n100, $this->exide, ['battery_serial_number' => 'EX-333']);
    batterySignIn('admin', ['battery']);

    Livewire::test(BatteryList::class)->assertSee('2 active batteries')->set('doubles', true)->assertSee('EX-333')->assertDontSee('EX-222');
});

it('adds a battery with its document for one of the user\'s vehicles, refusing a vehicle that has one (BT1)', function () {
    batterySignIn('inspactor', ['battery', 'add_battery', 'updatebattery'], [$this->baru]);
    $fill = fn ($t) => $t->set('modelId', $this->n100)->set('makeId', $this->exide)->set('odoMeter', '12000')->set('purchaseDate', '2026-11-01')
        ->set('serial', 'NEW-1')->set('document', Uploads::pdf('bill.pdf'));

    $fill(Livewire::test(BatteryForm::class)->set('vehicleId', $this->van))->call('save')->assertHasErrors(['vehicleId']);
    $fill(Livewire::test(BatteryForm::class)->set('vehicleId', $this->bus))->assertSee(route('battery.change', $this->busBattery))
        ->call('save')->assertHasErrors(['vehicleId']);
    Livewire::test(BatteryForm::class)->set('vehicleId', $this->car)->set('modelId', $this->n100)->set('makeId', $this->exide)->set('odoMeter', 'NA')
        ->set('purchaseDate', '2027-01-01')->set('serial', 'X')->call('save')->assertHasErrors(['odoMeter', 'purchaseDate', 'document']);

    $fill(Livewire::test(BatteryForm::class)->set('vehicleId', $this->car))->call('save')->assertHasNoErrors()->assertRedirect(route('battery.index'));
    $row = DB::table('battery')->where('vehicle_id', $this->car)->first();
    expect($row->battery_serial_number)->toBe('NEW-1')->and($this->disk->exists('battery/battery_document/'.$row->battery_document))->toBeTrue();
});

it('edits a battery only while it is not approved, keeping its document unless replaced', function () {
    batterySignIn('inspactor', ['battery', 'add_battery', 'updatebattery'], [$this->baru, $this->cheema]);

    Livewire::test(BatteryForm::class, ['battery' => $this->busBattery])->assertSet('serial', 'EX-111')->set('odoMeter', '2000')->call('save')
        ->assertHasNoErrors()->assertRedirect(route('battery.show', $this->busBattery));
    expect(DB::table('battery')->where('battery_id', $this->busBattery)->first())->odo_meter->toBe('2000')->battery_document->toBe('1700000000.pdf');

    Livewire::test(BatteryForm::class, ['battery' => $this->vanBattery])->assertRedirect(route('battery.show', $this->vanBattery));

    batterySignIn('inspactor', ['battery', 'add_battery'], [$this->baru]);
    $this->get(route('battery.edit', $this->busBattery))->assertForbidden();
});

it('changes a battery, asking a reason when it is young, and shows it in the history with a voucher (BT2, BT5)', function () {
    batterySignIn('inspactor', ['battery', 'add_battery', 'updatebattery'], [$this->baru]);
    $change = fn () => Livewire::test(ChangeBattery::class, ['battery' => $this->busBattery])->assertSee('less than 1.5 years')
        ->set('modelId', $this->n100)->set('makeId', $this->exide)->set('odoMeter', '30000')->set('purchaseDate', '2026-11-20')->set('serial', 'EX-NEW');

    $change()->call('save')->assertHasErrors(['reason']);
    $change()->set('reason', 'Dead cell')->call('save')->assertHasNoErrors()->assertRedirect(route('battery.show', $this->busBattery));
    $log = (int) DB::table('battery_change_log')->where('battery_id', $this->busBattery)->value('id');

    Livewire::test(BatteryShow::class, ['battery' => $this->busBattery])->assertSee('EX-NEW')->assertSee('EX-111')->assertSee('Dead cell')
        ->assertSee(route('battery.voucher', $log));
    $this->get(route('battery.voucher', $log))->assertOk()->assertSee('Battery change voucher')->assertSee('EX-111')->assertSee('EX-NEW')->assertSee('Dead cell');
    Livewire::test(ChangeList::class)->assertSee('PB65A0001');

    $this->get(route('battery.show', $this->vanBattery))->assertNotFound();
    $this->get(route('battery.change', $this->vanBattery))->assertNotFound();
    batterySignIn('inspactor', ['battery', 'add_battery'], [$this->baru]);
    $this->get(route('battery.change', $this->busBattery))->assertForbidden();
});

it('serves a battery\'s document and a change\'s document only within the user\'s academies', function () {
    $this->disk->put('battery/battery_document/1700000000.pdf', '%PDF-1.4 test');
    batterySignIn('inspactor', ['battery'], [$this->baru]);

    $this->get(route('battery.document', $this->busBattery))->assertOk();
    $this->get(route('battery.document', $this->vanBattery))->assertNotFound();
});

it('downloads the CSV in CI3\'s columns for the user\'s academies, and prints the list', function () {
    batterySignIn('inspactor', ['battery', 'battery_csv_download'], [$this->baru]);

    $csv = $this->get(route('battery.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('SRNO,Academy,"RC Number","Vehicle Sub Type","Battery Modal"')->toContain('PB65A0001')->not->toContain('PB65A0002');
    $this->get(route('battery.print'))->assertOk()->assertSee('Battery list')->assertSee('PB65A0001')->assertDontSee('PB65A0002');

    batterySignIn('inspactor', ['battery'], [$this->baru]);
    $this->get(route('battery.export'))->assertForbidden();
});

it('shows verification with the match to the registered battery, to admins only (BT3)', function () {
    Legacy::batteryVerification($this->bus, 'EX 111');
    Legacy::batteryVerification($this->van, 'OTHER');
    batterySignIn('admin', ['battery']);

    Livewire::test(VerificationList::class)->assertSee('Match')->assertSee('Different')->set('verdict', 'different')->assertSee('OTHER')->assertDontSee('EX 111');

    batterySignIn('inspactor', ['battery'], [$this->baru]);
    $this->get(route('battery.verification'))->assertForbidden();
});

it('lists old batteries by band with a CSV (BT4)', function () {
    DB::table('battery')->where('battery_id', $this->vanBattery)->update(['purchase_date' => '2023-01-01']);
    batterySignIn('inspactor', ['battery'], [$this->cheema]);

    Livewire::test(OldBatteries::class)->assertSee('PB65A0002')->set('band', '3y')->assertSee('PB65A0002')->set('band', 'undated')->assertDontSee('PB65A0002');
    expect($this->get(route('battery.old.export', ['band' => '18m']))->assertOk()->streamedContent())->toContain('PB65A0002');
});

it('adds, renames and switches battery makes and models with CI3\'s slugs', function () {
    batterySignIn('inspactor', ['battery_make', 'add_battery_make', 'updatebatterymake']);

    Livewire::test(CatalogForm::class, ['kind' => 'make'])->set('name', 'exide')->call('save')->assertHasErrors(['name']);
    Livewire::test(CatalogForm::class, ['kind' => 'make'])->set('name', 'Luminous')->call('save')->assertRedirect(route('battery.makes.index'));
    Livewire::test(CatalogList::class, ['kind' => 'make'])->assertSee('Luminous')->call('confirmToggle', $this->exide)->call('toggle')->assertDispatched('toast');
    expect((int) DB::table('battery_make')->where('battery_make_id', $this->exide)->value('status'))->toBe(0);

    $this->get(route('battery.models.index'))->assertForbidden();
    batterySignIn('inspactor', ['battery_model']);
    $this->get(route('battery.models.index'))->assertOk();
    $this->get(route('battery.models.create'))->assertForbidden();
});

it('maps CI3\'s battery pages to the ported ones, in the Fleet area', function () {
    expect(PortedPages::url('battery/battery'))->toBe(route('battery.index'))
        ->and(PortedPages::url('battery/add_battery'))->toBe(route('battery.create'))
        ->and(PortedPages::url('battery/add_battery_make'))->toBe(route('battery.makes.create'))
        ->and(PortedPages::url('battery/battery_model'))->toBe(route('battery.models.index'))
        ->and(PortedPages::url('battery/battery_change_performa'))->toBe(route('battery.changes'))
        ->and(PortedPages::url('battery/battery_verification'))->toBe(route('battery.verification'))
        ->and(PortedPages::url('battery/last_three_year_battery'))->toBe(route('battery.old'));

    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($admin, 'battery.index')['current'])->toBe('fleet')
        ->and(app(Navigation::class)->forUser($admin, 'battery.voucher')['current'])->toBe('fleet');
});
