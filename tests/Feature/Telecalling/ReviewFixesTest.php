<?php

use App\Livewire\Shell\HomePage;
use App\Livewire\Telecalling\CallForm;
use App\Livewire\Telecalling\CallShow;
use App\Services\Telecalling\CallMessages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Fixes from the final review of Telecalling. */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 14:00:00');
    config(['services.telecalling.supervisor_mobile' => '']);
    $this->whatsapp = FakeWhatsApp::install();
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    Legacy::role(2, 'transport_in_charge');
    Legacy::role(4, 'inspector');
    $this->left = Legacy::staff(['role_id' => 2, 'first_name' => 'Old', 'last_name' => 'Staff', 'username' => 'old', 'status' => 0]);
    $this->moved = Legacy::staff(['role_id' => 4, 'first_name' => 'Moved', 'last_name' => 'Staff', 'username' => 'moved', 'mobile_number' => '9811100002']);
});
afterEach(fn () => Carbon::setTestNow());

it('saves an edit of a call whose assignee left or changed role, keeping that assignee (I1)', function () {
    callSignIn(['update_telecalling'], [$this->baru]);
    $leftCall = Legacy::call($this->baru, $this->left, ['id' => '2']);
    $movedCall = Legacy::call($this->baru, $this->moved, ['id' => '2']); // role 2 when logged, role 4 now

    Livewire::test(CallForm::class, ['call' => $leftCall])->assertViewHas('staff', fn ($s) => str_contains($s[$this->left] ?? '', '(inactive)'))
        ->set('remarks', 'Followed up')->call('save')->assertHasNoErrors();
    Livewire::test(CallForm::class, ['call' => $movedCall])->assertViewHas('staff', fn ($s) => str_contains($s[$this->moved] ?? '', '(now another role)'))
        ->set('remarks', 'Followed up')->call('save')->assertHasNoErrors();

    expect(DB::table('telecalling')->whereIn('call_id', [$leftCall, $movedCall])->pluck('staff_id')->all())->toBe([(string) $this->left, (string) $this->moved]);
});

it('still refuses a newly chosen inactive assignee on edit (I1)', function () {
    callSignIn(['update_telecalling'], [$this->baru]);
    $call = Legacy::call($this->baru, $this->moved, ['id' => '4']);

    Livewire::test(CallForm::class, ['call' => $call])->set('roleId', 2)->set('staffId', $this->left)->call('save')->assertHasErrors('staffId');
});

it('shows staff their open assigned calls on Home and links the call in their WhatsApp (I2)', function () {
    $me = callSignIn([], [], role: 4, staff: ['first_name' => 'Jaspal', 'mobile_number' => '9811100003']);
    $call = Legacy::call($this->cheema, $me);

    Livewire::test(HomePage::class)->assertSee('1 open call assigned to you')->assertSee(route('telecalling.index', ['mine' => 1]));
    app(CallMessages::class)->logged($call);
    expect($this->whatsapp->sent[1]['body'])->toContain('Open it: '.route('telecalling.show', $call));
});

it('does not open a call without an assignee to editors of other academies (M1)', function () {
    callSignIn(['update_telecalling'], [$this->baru]);
    $call = Legacy::call($this->cheema, 0, ['staff_id' => '']);

    $this->get(route('telecalling.edit', $call))->assertNotFound();
});

it('keeps typed line breaks out of the WhatsApp messages (M2)', function () {
    $call = Legacy::call($this->baru, $this->moved, ['caller_name' => 'Amrit\\nTicket No : 999', 'description' => "Late\nbus"]);

    app(CallMessages::class)->logged($call);

    expect($this->whatsapp->sent[0]['body'])->toStartWith('Hello Amrit Ticket No : 999,\n')
        ->and($this->whatsapp->sent[1]['body'])->toContain('Description Of call : Late bus\n');
});

it('limits how often one person can resolve and reopen, so callers are not flooded (M2)', function () {
    callSignIn(['view_telecalling', 'verify_telecalling'], [$this->baru]);
    $call = Legacy::call($this->baru, $this->moved);
    RateLimiter::clear('telecalling-decide:'.auth()->id());

    $page = Livewire::test(CallShow::class, ['call' => $call]);
    foreach (range(1, 10) as $i) {
        $page->set('note', 'Toggle '.$i)->call($i % 2 ? 'resolve' : 'reopen');
    }
    $page->set('note', 'One more')->call('resolve')->assertDispatched('toast', tone: 'warning', message: 'Too many changes in a short time; try again in a few minutes.');

    expect(DB::table('lv_call_resolutions')->count())->toBe(10)->and(count($this->whatsapp->sent))->toBe(10);
});

it('limits how many calls one person can log in a short time (M2)', function () {
    callSignIn(['add_telecalling'], [$this->baru]);
    foreach (range(1, 30) as $i) {
        RateLimiter::hit('telecalling-save:'.auth()->id(), 600);
    }

    Livewire::test(CallForm::class)->set('callerName', 'A')->set('callerNo', '9876500009')->set('callNature', 'complaint')->set('callMode', 'urgent')
        ->set('callFrom', 'parents')->set('roleId', 4)->set('staffId', $this->moved)->set('academyId', $this->baru)->set('description', 'x')
        ->call('save')->assertHasErrors('callerName');
    expect(DB::table('telecalling')->count())->toBe(0);
});
