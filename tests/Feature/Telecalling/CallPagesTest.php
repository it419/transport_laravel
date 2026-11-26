<?php

use App\Livewire\Telecalling\CallForm;
use App\Livewire\Telecalling\CallList;
use App\Livewire\Telecalling\CallShow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Telecalling pages (CI3 telecalling, add_telecalling, view_telecalling, verify_telecalling; decisions TC1–TC5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 11:00:00');
    config(['services.telecalling.supervisor_mobile' => '8894164611']);
    $this->whatsapp = FakeWhatsApp::install();
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    Legacy::role(2, 'transport_in_charge');
    $this->harpreet = Legacy::staff(['role_id' => 2, 'first_name' => 'Harpreet', 'last_name' => 'Kaur', 'username' => 'harpreet', 'mobile_number' => '9811100001']);
    $this->mine = Legacy::call($this->baru, $this->harpreet, ['caller_name' => 'Gurmeet Singh']);
    $this->theirs = Legacy::call($this->cheema, $this->harpreet, ['caller_name' => 'Paramjit Kaur']);
});
afterEach(fn () => Carbon::setTestNow());

// ---------- List ----------

it('opens the list with the listing permission, limited to the staff member\'s academies', function () {
    callSignIn(['add_telecalling'], [$this->baru]);
    $this->get(route('telecalling.index'))->assertForbidden();

    callSignIn(['telecalling'], [$this->baru], role: 10);
    $this->get(route('telecalling.index'))->assertOk()->assertSee('Gurmeet Singh')->assertDontSee('Paramjit Kaur');
});

it('shows a staff member without the listing permission only the calls assigned to them (my open calls)', function () {
    $me = callSignIn([], [], role: 2, staff: ['first_name' => 'Jaspal']);
    $assigned = Legacy::call($this->cheema, $me, ['caller_name' => 'Assigned Caller']);

    Livewire::test(CallList::class)->assertSet('mine', true)->assertSee('Assigned Caller')->assertDontSee('Gurmeet Singh')
        ->set('mine', false)->assertSet('mine', true); // cannot leave their own calls
    expect($assigned)->toBeInt();
});

it('refuses the list to someone with no permission and no assigned calls', function () {
    callSignIn([], [], role: 12);

    $this->get(route('telecalling.index'))->assertForbidden();
});

it('filters by month entered, state and assignee through the address', function () {
    callSignIn(admin: true);
    $sept = Legacy::call($this->baru, $this->harpreet, ['caller_name' => 'September Caller', 'added_date' => '2026-09-05', 'resolve' => 1]);

    Livewire::withQueryParams(['year' => 2026, 'month' => 9])->test(CallList::class)->assertSee('September Caller')->assertDontSee('Gurmeet Singh');
    Livewire::withQueryParams(['state' => 'open'])->test(CallList::class)->assertSee('Gurmeet Singh')->assertDontSee('September Caller');
    Livewire::withQueryParams(['month' => 13, 'state' => 'bogus', 'assignee' => 'x'])->test(CallList::class)->assertSee('Gurmeet Singh');
    expect($sept)->toBeInt();
});

// ---------- Form ----------

function callFormFill($component, array $values = [])
{
    $values += ['callerName' => 'Amrit Kaur', 'callerNo' => '9876500009', 'callNature' => 'complaint', 'callMode' => 'urgent', 'callFrom' => 'parents',
        'roleId' => 2, 'staffId' => test()->harpreet, 'academyId' => test()->baru, 'description' => 'Driver rude to students'];
    foreach ($values as $property => $value) {
        $component->set($property, $value);
    }

    return $component;
}

it('logs a call, sends the three messages and opens the call with its ticket', function () {
    $staff = callSignIn(['add_telecalling'], [$this->baru]);

    $form = callFormFill(Livewire::test(CallForm::class))->call('save')->assertHasNoErrors();
    $id = (int) DB::table('telecalling')->max('call_id');
    $form->assertRedirect(route('telecalling.show', $id));

    expect((array) DB::table('telecalling')->where('call_id', $id)->first())->toMatchArray(['caller_name' => 'Amrit Kaur', 'created_by' => (string) $staff, 'ticket_no' => '2611'.str_pad((string) $id, 6, '0', STR_PAD_LEFT)])
        ->and($this->whatsapp->recipients())->toBe(['+919876500009', '+919811100001', '+918894164611'])
        ->and(session('toast'))->toMatchArray(['message' => 'Call logged, ticket 2611'.str_pad((string) $id, 6, '0', STR_PAD_LEFT).'. WhatsApp sent to the caller, the assignee and the supervisor.']);
});

it('says which WhatsApp messages were not sent, and keeps the call', function () {
    callSignIn(['add_telecalling'], [$this->baru]);
    FakeWhatsApp::install(['+919876500009']);

    callFormFill(Livewire::test(CallForm::class))->call('save')->assertHasNoErrors();

    expect(session('toast')['message'])->toContain('not sent to the caller')->and(session('toast')['tone'])->toBe('warning')
        ->and(DB::table('telecalling')->where('caller_name', 'Amrit Kaur')->exists())->toBeTrue();
});

it('checks the call: 10-digit mobile, options from CI3\'s lists, an active assignee of the role, one of the user\'s academies, lengths, no emoji', function (string $field, mixed $value) {
    callSignIn(['add_telecalling'], [$this->baru]);
    Legacy::role(3, 'driver');
    $driver = Legacy::staff(['role_id' => 3]);
    $inactive = Legacy::staff(['role_id' => 2, 'status' => 0]);
    $value = match ($value) {
        'DRIVER' => $driver, 'INACTIVE' => $inactive, 'CHEEMA' => $this->cheema, default => $value
    };

    callFormFill(Livewire::test(CallForm::class), [$field => $value])->call('save')->assertHasErrors($field);
    expect(DB::table('telecalling')->count())->toBe(2);
})->with([
    'mobile short' => ['callerNo', '98765'],
    'mobile text' => ['callerNo', 'test'],
    'nature' => ['callNature', 'gossip'],
    'mode' => ['callMode', 'later'],
    'from' => ['callFrom', 'aliens'],
    'assignee of another role' => ['staffId', 'DRIVER'],
    'inactive assignee' => ['staffId', 'INACTIVE'],
    'other academy' => ['academyId', 'CHEEMA'],
    'description too long' => ['description', str_repeat('x', 251)],
    'emoji' => ['callerName', 'Amrit 🙏'],
]);

it('lists the assignees of the chosen role only, and clears the assignee when the role changes', function () {
    callSignIn(['add_telecalling'], [$this->baru]);
    Legacy::role(3, 'driver');
    $driver = Legacy::staff(['role_id' => 3, 'first_name' => 'Sukhdev', 'last_name' => 'Singh', 'username' => 'sukhdev']);

    Livewire::test(CallForm::class)->set('roleId', 3)->assertViewHas('staff', [$driver => 'Sukhdev Singh (sukhdev)'])
        ->set('staffId', $driver)->set('roleId', 2)->assertSet('staffId', null);
});

it('edits a call with remarks (update_telecalling), within the staff member\'s academies, without sending messages', function () {
    callSignIn(['update_telecalling'], [$this->baru]);

    Livewire::test(CallForm::class, ['call' => $this->mine])->assertSet('callerName', 'Gurmeet Singh')->assertSet('roleId', 2)
        ->set('remarks', 'Driver changed')->call('save')->assertHasNoErrors()->assertRedirect(route('telecalling.show', $this->mine));
    expect(DB::table('telecalling')->where('call_id', $this->mine)->value('remarks'))->toBe('Driver changed')->and($this->whatsapp->sent)->toBe([]);

    $this->get(route('telecalling.edit', $this->theirs))->assertNotFound();
    callSignIn(['add_telecalling'], [$this->baru], role: 11);
    $this->get(route('telecalling.edit', $this->mine))->assertForbidden();
});

// ---------- Call page and resolving ----------

it('shows a call with its messages and history to view_telecalling within the academies, and to its assignee', function () {
    DB::table('lv_call_messages')->insert(['call_id' => $this->mine, 'purpose' => 'logged', 'recipient' => 'caller', 'mobile' => '9876500001', 'sent' => 0, 'created_at' => '2026-11-10 10:00:00']);
    callSignIn(['view_telecalling'], [$this->baru]);
    $this->get(route('telecalling.show', $this->mine))->assertOk()->assertSee('Gurmeet Singh')->assertSee('Harpreet Kaur')->assertSee('Not sent');
    $this->get(route('telecalling.show', $this->theirs))->assertNotFound();

    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($this->harpreet));
    $this->get(route('telecalling.show', $this->theirs))->assertOk()->assertSee('Paramjit Kaur');
});

it('resolves with a required note, records it and tells the caller', function () {
    $staff = callSignIn(['view_telecalling', 'verify_telecalling'], [$this->baru]);

    Livewire::test(CallShow::class, ['call' => $this->mine])->call('resolve')->assertHasErrors(['note' => 'required'])
        ->set('note', 'Driver warned')->call('resolve')->assertHasNoErrors()->assertDispatched('toast', message: 'Call resolved. The caller was told on WhatsApp.', tone: 'success')
        ->assertSee('Driver warned')->assertSee('Reopen');

    expect(DB::table('telecalling')->where('call_id', $this->mine)->value('resolve'))->toBe(1)
        ->and(DB::table('lv_call_resolutions')->value('staff_id'))->toBe($staff)
        ->and($this->whatsapp->recipients())->toBe(['+919876500001']);
});

it('lets the assignee resolve their own call without the verify permission, but not others', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($this->harpreet));
    Livewire::test(CallShow::class, ['call' => $this->theirs])->set('note', 'Fixed')->call('resolve')->assertHasNoErrors();
    expect(DB::table('telecalling')->where('call_id', $this->theirs)->value('resolve'))->toBe(1);

    callSignIn(['view_telecalling'], [$this->baru]);
    Livewire::test(CallShow::class, ['call' => $this->mine])->assertDontSee('Resolve call')->set('note', 'x')->call('resolve')->assertForbidden();
});

it('reopens with a note', function () {
    callSignIn(['view_telecalling', 'verify_telecalling'], [$this->baru]);
    DB::table('telecalling')->where('call_id', $this->mine)->update(['resolve' => 1]);

    Livewire::test(CallShow::class, ['call' => $this->mine])->set('note', 'Caller says still late')->call('reopen')
        ->assertDispatched('toast', message: 'Call reopened. The caller was told on WhatsApp.', tone: 'success');
    expect(DB::table('telecalling')->where('call_id', $this->mine)->value('resolve'))->toBe(0);
});

it('does not resolve twice when someone else resolved meanwhile', function () {
    callSignIn(['view_telecalling', 'verify_telecalling'], [$this->baru]);

    $page = Livewire::test(CallShow::class, ['call' => $this->mine])->set('note', 'Done');
    DB::table('telecalling')->where('call_id', $this->mine)->update(['resolve' => 1]);
    $page->call('resolve')->assertDispatched('toast', message: 'This call was already resolved.', tone: 'info');

    expect(DB::table('lv_call_resolutions')->count())->toBe(0)->and($this->whatsapp->sent)->toBe([]);
});

it('lets only someone who may resolve calls assign one to themselves (hardening H9)', function () {
    $me = callSignIn(['add_telecalling', 'update_telecalling'], [$this->baru], staff: ['first_name' => 'Self', 'staff_approval_status' => 1]);
    callFormFill(Livewire::test(CallForm::class), ['roleId' => 9, 'staffId' => $me])->call('save')
        ->assertHasErrors(['staffId']);
    $assignedByOthers = Legacy::call($this->baru, $me, ['caller_name' => 'Kept']);
    Livewire::test(CallForm::class, ['call' => $this->mine])->set('roleId', 9)->set('staffId', $me)->call('save')->assertHasErrors(['staffId']);
    Livewire::test(CallForm::class, ['call' => $assignedByOthers])->set('description', 'More detail')->call('save')->assertHasNoErrors(); // kept as it was
    expect(DB::table('telecalling')->where('staff_id', (string) $me)->count())->toBe(1);

    $boss = callSignIn(['add_telecalling', 'verify_telecalling'], [$this->baru], role: 10, staff: ['staff_approval_status' => 1]);
    callFormFill(Livewire::test(CallForm::class), ['roleId' => 10, 'staffId' => $boss])->call('save')->assertHasNoErrors();
});

it('counts a new call against the limit before it is saved, so parallel saves cannot pass it (hardening H10)', function () {
    $me = callSignIn(['add_telecalling'], [$this->baru]);
    $seen = null;
    DB::listen(function ($query) use (&$seen, $me) {
        if ($seen === null && str_starts_with(strtolower($query->sql), 'insert into `telecalling`')) {
            $seen = RateLimiter::attempts('telecalling-save:'.$me);
        }
    });

    callFormFill(Livewire::test(CallForm::class))->call('save')->assertHasNoErrors();
    expect($seen)->toBe(1);
});
