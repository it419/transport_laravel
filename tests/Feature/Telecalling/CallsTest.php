<?php

use App\Services\Telecalling\CallMessages;
use App\Services\Telecalling\Calls;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Writes for Telecalling (CI3 save_telecalling, update_telecalling, verify_telecalling) and its WhatsApp messages. */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 11:00:00');
    config(['services.telecalling.supervisor_mobile' => '8894164611']);
    $this->whatsapp = FakeWhatsApp::install();
    $this->baru = Legacy::academyNamed('Baru Sahib');
    Legacy::role(2, 'transport_in_charge');
    $this->harpreet = Legacy::staff(['role_id' => 2, 'first_name' => 'Harpreet', 'last_name' => 'Kaur', 'username' => 'harpreet', 'mobile_number' => '9811100001']);
    $this->fields = ['caller_name' => 'Gurmeet Singh', 'caller_no' => '9876500001', 'call_nature' => 'complaint', 'call_mode' => 'urgent', 'call_from' => 'parents',
        'role_id' => 2, 'staff_id' => $this->harpreet, 'academy_id' => $this->baru, 'description' => 'Bus late every morning'];
});
afterEach(fn () => Carbon::setTestNow());

it('saves a call as CI3: next id (no AUTO_INCREMENT), ticket ym + id padded to 6, today, open', function () {
    Legacy::call($this->baru, $this->harpreet, ['call_id' => 48]);

    $id = app(Calls::class)->create($this->fields, 7);

    expect($id)->toBe(49)->and((array) DB::table('telecalling')->where('call_id', 49)->first())->toMatchArray([
        'ticket_no' => '2611000049', 'caller_name' => 'Gurmeet Singh', 'caller_no' => '9876500001', 'call_nature' => 'complaint', 'call_mode' => 'urgent',
        'call_from' => 'parents', 'id' => '2', 'staff_id' => (string) $this->harpreet, 'academy_id' => (string) $this->baru, 'description' => 'Bus late every morning',
        'remarks' => '', 'resolve' => 0, 'added_date' => '2026-11-19', 'created_by' => '7', 'status' => 1,
    ]);
});

it('updates a call with its remarks, keeping the creator and setting the update date', function () {
    $call = Legacy::call($this->baru, $this->harpreet, ['created_by' => '5']);

    app(Calls::class)->update($call, ['remarks' => 'Spoke to the driver'] + array_merge($this->fields, ['call_mode' => 'normal']));

    expect((array) DB::table('telecalling')->where('call_id', $call)->first())->toMatchArray([
        'call_mode' => 'normal', 'remarks' => 'Spoke to the driver', 'created_by' => '5', 'updated_date' => '2026-11-19',
    ]);
});

it('resolves and reopens with a note, recording who and when, in one step with the call', function () {
    $call = Legacy::call($this->baru, $this->harpreet);
    $calls = app(Calls::class);

    $calls->resolve($call, true, 'Driver warned, timing fixed', 7);
    expect(DB::table('telecalling')->where('call_id', $call)->value('resolve'))->toBe(1)
        ->and(fn () => $calls->resolve($call, true, 'again', 7))->toThrow(RecordNotFoundException::class);

    Carbon::setTestNow('2026-11-19 12:00:00');
    $calls->resolve($call, false, 'Caller says still late', 8);
    expect(DB::table('telecalling')->where('call_id', $call)->value('resolve'))->toBe(0)
        ->and(DB::table('lv_call_resolutions')->orderBy('id')->get(['resolved', 'note', 'staff_id', 'created_at'])->map(fn ($r) => (array) $r)->all())->toBe([
            ['resolved' => 1, 'note' => 'Driver warned, timing fixed', 'staff_id' => 7, 'created_at' => '2026-11-19 11:00:00'],
            ['resolved' => 0, 'note' => 'Caller says still late', 'staff_id' => 8, 'created_at' => '2026-11-19 12:00:00'],
        ]);
});

it('does not resolve a removed call', function () {
    $call = Legacy::call($this->baru, $this->harpreet, ['status' => 0]);

    expect(fn () => app(Calls::class)->resolve($call, true, 'x', 7))->toThrow(RecordNotFoundException::class);
});

it('sends CI3\'s three messages for a new call and records each', function () {
    $call = Legacy::call($this->baru, $this->harpreet, ['ticket_no' => '2611000049']);

    app(CallMessages::class)->logged($call);

    expect($this->whatsapp->recipients())->toBe(['+919876500001', '+919811100001', '+918894164611'])
        ->and($this->whatsapp->sent[0]['body'])->toBe('Hello Gurmeet Singh,\nThanks for calling! Your Call has been accepted with\nTicket No : 2611000049\nYour query has been forwarded to: Harpreet Kaur - 9811100001,\nThanks')
        ->and($this->whatsapp->sent[1]['body'])->toBe('Hello Harpreet Kaur,\nA new telecalling has been assigned to you\nCaller Name: Gurmeet Singh\nNature Of call : complaint\nDescription Of call : Bus late every morning\nTicket No : 2611000049\nOpen it: '.route('telecalling.show', $call).'\nThanks')
        ->and($this->whatsapp->sent[2]['body'])->toBe('Caller Name: Gurmeet Singh\nNature Of call : complaint\nTicket No : 2611000049\nForwarded to: Harpreet Kaur - 9811100001')
        ->and(DB::table('lv_call_messages')->where('call_id', $call)->pluck('recipient')->all())->toBe(['caller', 'assignee', 'supervisor']);
});

it('records a message the gateway refused, skips numbers that are not 10 digits and an unset supervisor', function () {
    config(['services.telecalling.supervisor_mobile' => '']);
    FakeWhatsApp::install(['+919811100001']);
    $call = Legacy::call($this->baru, $this->harpreet, ['caller_no' => 'test']);

    expect(app(CallMessages::class)->logged($call))->toBe(['caller' => false, 'assignee' => false])
        ->and(DB::table('lv_call_messages')->orderBy('id')->get(['recipient', 'mobile', 'sent'])->map(fn ($r) => (array) $r)->all())->toBe([
            ['recipient' => 'caller', 'mobile' => 'test', 'sent' => 0],
            ['recipient' => 'assignee', 'mobile' => '9811100001', 'sent' => 0],
        ]);
});

it('tells the caller when the call is resolved or reopened', function () {
    $call = Legacy::call($this->baru, $this->harpreet, ['ticket_no' => '2611000050']);

    app(CallMessages::class)->decided($call, true);
    app(CallMessages::class)->decided($call, false);

    expect($this->whatsapp->recipients())->toBe(['+919876500001', '+919876500001'])
        ->and($this->whatsapp->sent[0]['body'])->toBe('Hello Gurmeet Singh,\nYour Query has been resolved successfully\nNature Of call : complaint\nTicket No : 2611000050\nThanks for Calling!')
        ->and($this->whatsapp->sent[1]['body'])->toContain('Your query has been reopened')
        ->and(DB::table('lv_call_messages')->pluck('purpose')->all())->toBe(['resolved', 'reopened']);
});
