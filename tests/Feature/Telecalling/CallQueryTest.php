<?php

use App\Queries\Telecalling\CallQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Legacy;

/** Reads for Telecalling (CI3 Telecalling::telecalling_listing and view_telecalling, plus "my calls"). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 10:00:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    Legacy::role(2, 'transport_in_charge');
    $this->harpreet = Legacy::staff(['role_id' => 2, 'first_name' => 'Harpreet', 'last_name' => 'Kaur', 'username' => 'harpreet']);
    $this->manjit = Legacy::staff(['role_id' => 2, 'first_name' => 'Manjit', 'last_name' => 'Singh', 'username' => 'manjit', 'status' => 0]);
    $this->query = app(CallQuery::class);
});
afterEach(fn () => Carbon::setTestNow());

it('lists active calls newest first with the assignee and role names', function () {
    $old = Legacy::call($this->baru, $this->harpreet, ['added_date' => '2026-10-01']);
    $new = Legacy::call($this->cheema, $this->harpreet, ['added_date' => '2026-11-10']);
    Legacy::call($this->baru, $this->harpreet, ['status' => 0]);

    $rows = $this->query->listing(null, null, null, null, '', null)->get();
    expect($rows->pluck('call_id')->all())->toBe([$new, $old])
        ->and($rows->first())->staff_name->toBe('Harpreet Kaur')->role_name->toBe('transport_in_charge')->academy_name->toBe('Cheema');
});

it('limits calls to the staff member\'s academies; calls without an academy only for admins, as CI3', function () {
    $mine = Legacy::call($this->baru, $this->harpreet);
    Legacy::call($this->cheema, $this->harpreet);
    $none = Legacy::call(0, $this->harpreet, ['academy_id' => '']);

    expect($this->query->listing([$this->baru], null, null, null, '', null)->pluck('call_id')->all())->toBe([$mine])
        ->and($this->query->listing([], null, null, null, '', null)->count())->toBe(0)
        ->and($this->query->listing(null, null, null, null, '', null)->pluck('call_id')->all())->toContain($none);
});

it('shows an assignee their own calls only, whatever the academy', function () {
    $theirs = Legacy::call($this->cheema, $this->harpreet);
    Legacy::call($this->baru, $this->manjit);

    expect($this->query->listing([], $this->harpreet, null, null, '', null)->pluck('call_id')->all())->toBe([$theirs]);
});

it('filters by month entered (with a year, as CI3), state and assignee', function () {
    $sept = Legacy::call($this->baru, $this->harpreet, ['added_date' => '2026-09-30']);
    $oct = Legacy::call($this->baru, $this->manjit, ['added_date' => '2026-10-01', 'resolve' => 1]);

    expect($this->query->listing(null, null, 2026, 9, '', null)->pluck('call_id')->all())->toBe([$sept])
        ->and($this->query->listing(null, null, 2026, null, '', null)->count())->toBe(2)
        ->and($this->query->listing(null, null, null, null, 'resolved', null)->pluck('call_id')->all())->toBe([$oct])
        ->and($this->query->listing(null, null, null, null, 'open', null)->pluck('call_id')->all())->toBe([$sept])
        ->and($this->query->listing(null, null, null, null, '', $this->manjit)->pluck('call_id')->all())->toBe([$oct]);
});

it('finds a call the user may see: in their academies, or assigned to them', function () {
    $call = Legacy::call($this->cheema, $this->harpreet);

    expect($this->query->find($call, null, 999))->not->toBeNull()
        ->and($this->query->find($call, [$this->baru], 999))->toBeNull()
        ->and($this->query->find($call, [$this->baru], $this->harpreet))->not->toBeNull()
        ->and($this->query->find($call, [], $this->harpreet)->caller_name)->toBe('Gurmeet Singh');
});

it('offers active roles, the active staff of a role and the user\'s academies', function () {
    Legacy::role(3, 'driver');
    DB::table('roles')->where('id', 3)->update(['status' => 0]);

    expect($this->query->roleOptions())->toHaveKey(2)->not->toHaveKey(3) // only the roles this test made (M4)
        ->and($this->query->roleOptions()[2])->toBe('transport_in_charge')
        ->and($this->query->staffOptions(2))->toBe([$this->harpreet => 'Harpreet Kaur (harpreet)'])
        ->and($this->query->staffOptions(null))->toBe([])
        ->and($this->query->academyOptions([$this->cheema]))->toBe([$this->cheema => 'Cheema']);
});

it('counts open calls in the user\'s academies, and a user\'s own open calls', function () {
    Legacy::call($this->baru, $this->harpreet);
    Legacy::call($this->baru, $this->harpreet, ['resolve' => 1]);
    Legacy::call($this->cheema, $this->manjit);

    expect($this->query->openCount(null))->toBe(2)->and($this->query->openCount([$this->baru]))->toBe(1)
        ->and($this->query->assignedOpenCount($this->harpreet))->toBe(1)->and($this->query->assignedCount($this->manjit))->toBe(1);
});

it('keeps resolutions and messages in lv_ tables, read newest first', function () {
    expect(Schema::connection('laravel')->getColumnListing('call_resolutions'))->toContain('call_id', 'resolved', 'note', 'staff_id', 'created_at')
        ->and(Schema::connection('laravel')->getColumnListing('call_messages'))->toContain('call_id', 'purpose', 'recipient', 'mobile', 'sent', 'created_at');
    $call = Legacy::call($this->baru, $this->harpreet);
    DB::table('lv_call_resolutions')->insert(['call_id' => $call, 'resolved' => 1, 'note' => 'Driver warned', 'staff_id' => $this->harpreet, 'created_at' => '2026-11-18 10:00:00']);
    DB::table('lv_call_messages')->insert(['call_id' => $call, 'purpose' => 'logged', 'recipient' => 'caller', 'mobile' => '9876500001', 'sent' => 0, 'created_at' => '2026-11-10 10:00:00']);

    expect($this->query->resolutions($call))->toBe([['resolved' => true, 'note' => 'Driver warned', 'by' => 'Harpreet Kaur', 'at' => '2026-11-18 10:00:00']])
        ->and($this->query->messages($call))->toBe([['purpose' => 'logged', 'recipient' => 'caller', 'mobile' => '9876500001', 'sent' => false, 'at' => '2026-11-10 10:00:00']]);
});
