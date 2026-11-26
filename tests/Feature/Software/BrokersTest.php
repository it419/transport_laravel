<?php

use App\Livewire\Software\BrokerForm;
use App\Livewire\Software\BrokerList;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Software Management › Brokers (CI3 Software::brokers / broker_listing / add_broker / save_broker / update_broker / change_status). */
function brokerRow(string $name, int $legacyMobile = 2147483647, array $attrs = []): int
{
    return (int) DB::table('brokers')->insertGetId(array_merge([
        'name' => $name, 'mobile_number' => $legacyMobile, 'email' => strtolower(str_replace(' ', '', $name)).'@broker.test',
        'created_by' => 1, 'added_date' => '2026-01-01', 'updated_date' => '2026-01-01', 'status' => 1,
    ], $attrs), 'broker_id');
}

it('opens the brokers list with brokers, the add form with add_broker and the edit form with update_broker', function () {
    $id = brokerRow('Crystal Policy');
    softwareSignIn(['roles']);
    $this->get(route('software.brokers.index'))->assertForbidden();
    $this->get(route('software.brokers.create'))->assertForbidden();
    $this->get(route('software.brokers.edit', $id))->assertForbidden();

    softwareSignIn(['brokers', 'add_broker', 'update_broker'], role: 13);
    $this->get(route('software.brokers.index'))->assertOk()->assertSee(route('software.brokers.create'), false)->assertSee(route('software.brokers.edit', $id), false);
    $this->get(route('software.brokers.create'))->assertOk();
    $this->get(route('software.brokers.edit', $id))->assertOk();
});

it('lists active brokers newest first with their real mobile, or a dash for the number CI3 lost', function () {
    $old = brokerRow('Crystal Policy', attrs: ['added_date' => '2024-12-11']);
    $new = brokerRow('Good Insurance', 98765, ['added_date' => '2024-12-30']);
    brokerRow('Gone Broker', attrs: ['status' => 0]);
    DB::table('lv_broker_phones')->insert(['broker_id' => $old, 'mobile' => '9876543210', 'created_at' => now(), 'updated_at' => now()]);
    softwareSignIn(['brokers']);

    Livewire::test(BrokerList::class)
        ->assertSeeInOrder(['Good Insurance', '98765', 'Crystal Policy', '9876543210'])
        ->assertDontSee('Gone Broker')
        ->assertDontSee('2147483647')
        ->set('search', 'crystal')
        ->assertSee('Crystal Policy')->assertDontSee('Good Insurance');
});

it('adds a broker: the real number in lv_broker_phones, the legacy column as MySQL would keep it', function () {
    $this->travelTo('2026-11-18 09:30:00');
    $me = softwareSignIn(['brokers', 'add_broker']);

    Livewire::test(BrokerForm::class)
        ->set('name', 'Direct Insurance')->set('mobile', '98765 43210')->set('email', 'desk@direct.test')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('software.brokers.index'));

    $row = DB::table('brokers')->where('name', 'Direct Insurance')->first();
    expect((int) $row->mobile_number)->toBe(2147483647)
        ->and($row->email)->toBe('desk@direct.test')
        ->and((int) $row->created_by)->toBe($me)
        ->and($row->added_date)->toBe('2026-11-18')
        ->and((int) $row->status)->toBe(1)
        ->and(DB::table('lv_broker_phones')->where('broker_id', $row->broker_id)->value('mobile'))->toBe('9876543210');
});

it('refuses a mobile another broker has, and bad fields', function (string $mobile, string $email, string $field) {
    $id = brokerRow('Crystal Policy');
    DB::table('lv_broker_phones')->insert(['broker_id' => $id, 'mobile' => '9876543210', 'created_at' => now(), 'updated_at' => now()]);
    softwareSignIn(['brokers', 'add_broker']);

    Livewire::test(BrokerForm::class)->set('name', 'New Broker')->set('mobile', $mobile)->set('email', $email)->call('save')->assertHasErrors([$field]);

    expect(DB::table('brokers')->count())->toBe(1);
})->with([
    'same mobile' => ['9876543210', 'a@b.test', 'mobile'],
    'short mobile' => ['98765', 'a@b.test', 'mobile'],
    'letters' => ['98765abcde', 'a@b.test', 'mobile'],
    'bad email' => ['9123456789', 'not-an-email', 'email'],
]);

it('edits a broker in the brokers table (CI3 wrote to banks), keeps who added it and dates the change', function () {
    $this->travelTo('2026-11-18 09:30:00');
    $id = brokerRow('Crystal Policy', attrs: ['created_by' => 623, 'added_date' => '2024-12-11']);
    softwareSignIn(['brokers', 'update_broker']);

    Livewire::test(BrokerForm::class, ['id' => $id])
        ->assertSet('name', 'Crystal Policy')->assertSet('mobile', '')
        ->set('name', 'Crystal Policy Ludhiana')->set('mobile', '9876543210')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('software.brokers.index'));

    $row = DB::table('brokers')->where('broker_id', $id)->first();
    expect($row->name)->toBe('Crystal Policy Ludhiana')
        ->and((int) $row->created_by)->toBe(623)
        ->and($row->added_date)->toBe('2024-12-11')
        ->and($row->updated_date)->toBe('2026-11-18')
        ->and(DB::table('lv_broker_phones')->where('broker_id', $id)->value('mobile'))->toBe('9876543210');

    Livewire::test(BrokerForm::class, ['id' => $id])->assertSet('mobile', '9876543210')->call('save')->assertHasNoErrors(); // its own number is not a duplicate
});

it('deactivates a broker only with delete_broker, after confirming', function () {
    $id = brokerRow('Crystal Policy');
    softwareSignIn(['brokers']);
    Livewire::test(BrokerList::class)->call('confirmDeactivate', $id)->assertForbidden();

    softwareSignIn(['brokers', 'delete_broker'], role: 13);
    Livewire::test(BrokerList::class)
        ->call('confirmDeactivate', $id)
        ->assertSet('pendingId', $id)
        ->call('deactivate')
        ->assertDontSee('Crystal Policy');

    expect((int) DB::table('brokers')->where('broker_id', $id)->value('status'))->toBe(0);
});

it('answers 404 for a broker that does not exist or was deactivated', function () {
    $gone = brokerRow('Gone', attrs: ['status' => 0]);
    softwareSignIn(['brokers', 'update_broker']);

    $this->get(route('software.brokers.edit', 9999))->assertNotFound();
    $this->get(route('software.brokers.edit', $gone))->assertNotFound();
});

it('lets a new broker use the mobile of a deactivated one (review: there is no way to bring one back)', function () {
    $gone = brokerRow('Gone Broker', attrs: ['status' => 0]);
    DB::table('lv_broker_phones')->insert(['broker_id' => $gone, 'mobile' => '9876543210', 'created_at' => now(), 'updated_at' => now()]);
    softwareSignIn(['brokers', 'add_broker']);

    Livewire::test(BrokerForm::class)->set('name', 'New Broker')->set('mobile', '9876543210')->set('email', 'n@b.test')->call('save')->assertHasNoErrors();
});
