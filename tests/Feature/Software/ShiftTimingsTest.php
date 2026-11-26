<?php

use App\Livewire\Software\ShiftTimings;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Software Management › Add Shift Timing (CI3 Software::add_shift_timing / get_shift_timings / save_shift_timing). */
function shiftRow(int $roleId, int $academyId, string $in, string $out, string $added = '2025-08-02', int $status = 1): int
{
    return (int) DB::table('shift_timing')->insertGetId(['role_id' => $roleId, 'academy_id' => $academyId, 'in_time' => $in, 'out_time' => $out, 'added_date' => $added, 'status' => $status], 'shift_id');
}

beforeEach(function () {
    DB::table('roles')->insert(['id' => 60, 'role_name' => 'CTS', 'role_alias_name' => '', 'slug' => 'cts', 'added_date' => '2026-01-01', 'status' => '1']);
    DB::table('roles')->insert(['id' => 61, 'role_name' => 'Retired role', 'role_alias_name' => '', 'slug' => 'retired', 'added_date' => '2026-01-01', 'status' => '0']);
    $this->north = Legacy::academyNamed('North Academy');
    $this->south = Legacy::academyNamed('South Academy');
    $this->west = Legacy::academyNamed('West Academy', status: 0);
    // academy_id is not unique in the academy table: a second row of the same academy
    DB::table('academy')->insert(['academy_id' => $this->north, 'erp_academy_id' => 0, 'academy' => 'North Academy', 'zone_id' => 1, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
});

it('opens only with add_shift_timing', function () {
    softwareSignIn(['roles']);
    $this->get(route('software.shifts'))->assertForbidden();

    softwareSignIn(['add_shift_timing'], role: 13);
    $this->get(route('software.shifts'))->assertOk()->assertSee('Choose a role');
});

it('offers the active roles, then lists every academy once by name with that role\'s times', function () {
    shiftRow(60, $this->north, '08:30:00', '16:00:00');
    shiftRow(60, $this->south, '09:00', '17:00', status: 0); // CI3 shows only active rows
    softwareSignIn(['add_shift_timing']);

    Livewire::test(ShiftTimings::class)
        ->assertViewHas('roles', fn ($roles) => isset($roles[60]) && ! isset($roles[61]))
        ->set('role', 60)
        ->assertViewHas('academies', fn ($rows) => array_column($rows, 'name') === ['North Academy', 'South Academy', 'West Academy'])
        ->assertSet("times.{$this->north}", ['in' => '08:30', 'out' => '16:00'])
        ->assertSet("times.{$this->south}", ['in' => '', 'out' => '']);
});

it('answers 404 for a role that is not active', function () {
    softwareSignIn(['add_shift_timing']);

    $this->get(route('software.shifts', ['role' => 61]))->assertNotFound();
    $this->get(route('software.shifts', ['role' => 999]))->assertNotFound();
});

it('saves only what changed: updates, inserts, clears, and never inserts a blank row', function () {
    $this->travelTo('2026-11-18 10:00:00');
    $kept = shiftRow(60, $this->north, '08:30', '16:00', '2025-08-02');
    $changed = shiftRow(60, $this->south, '09:00', '17:00', '2025-08-02');
    softwareSignIn(['add_shift_timing']);

    Livewire::test(ShiftTimings::class)
        ->set('role', 60)
        ->set("times.{$this->south}.in", '')        // cleared
        ->set("times.{$this->south}.out", '')
        ->call('save')
        ->assertHasNoErrors();

    $south = DB::table('shift_timing')->where('shift_id', $changed)->first();
    expect($south->in_time)->toBe('')->and($south->out_time)->toBe('')->and($south->added_date)->toBe('2026-11-18')
        ->and(DB::table('shift_timing')->where('shift_id', $kept)->value('added_date'))->toBe('2025-08-02')
        ->and(DB::table('shift_timing')->where('academy_id', $this->west)->exists())->toBeFalse();

    Livewire::test(ShiftTimings::class)
        ->set('role', 60)
        ->set("times.{$this->west}.in", '07:45')->set("times.{$this->west}.out", '15:15')
        ->call('save')
        ->assertHasNoErrors();

    $west = DB::table('shift_timing')->where('role_id', 60)->where('academy_id', $this->west)->first();
    expect($west->in_time)->toBe('07:45')->and($west->out_time)->toBe('15:15')->and((int) $west->status)->toBe(1)
        ->and(DB::table('shift_timing')->where('role_id', 60)->count())->toBe(3);
});

it('refuses a time that is not HH:MM', function () {
    softwareSignIn(['add_shift_timing']);

    Livewire::test(ShiftTimings::class)
        ->set('role', 60)
        ->set("times.{$this->north}.in", '25:00')
        ->call('save')
        ->assertHasErrors(["times.{$this->north}.in"]);

    expect(DB::table('shift_timing')->count())->toBe(0);
});

it('fills one time into all the academies shown, or only the empty ones', function () {
    shiftRow(60, $this->north, '08:30', '16:00');
    softwareSignIn(['add_shift_timing']);

    $component = Livewire::test(ShiftTimings::class)
        ->set('role', 60)
        ->set('fillIn', '09:00')->set('fillOut', '17:00')
        ->call('fillEmpty')
        ->assertSet("times.{$this->north}", ['in' => '08:30', 'out' => '16:00'])
        ->assertSet("times.{$this->south}", ['in' => '09:00', 'out' => '17:00']);

    $component->set('search', 'north')
        ->assertViewHas('academies', fn ($rows) => array_column($rows, 'name') === ['North Academy'])
        ->set('fillIn', '10:00')->set('fillOut', '18:00')
        ->call('fillAll')
        ->assertSet("times.{$this->north}", ['in' => '10:00', 'out' => '18:00'])
        ->assertSet("times.{$this->south}", ['in' => '09:00', 'out' => '17:00']);

    expect(DB::table('shift_timing')->where('academy_id', $this->south)->exists())->toBeFalse(); // nothing saved until Save
});

it('does not undo another person\'s change saved after this form was opened (review)', function () {
    shiftRow(60, $this->north, '08:30', '16:00');
    softwareSignIn(['add_shift_timing']);

    $mine = Livewire::test(ShiftTimings::class)->set('role', 60);
    DB::table('shift_timing')->where('role_id', 60)->where('academy_id', $this->north)->update(['in_time' => '07:00']); // someone else saves
    $mine->set("times.{$this->south}.in", '09:00')->set("times.{$this->south}.out", '17:00')->call('save')->assertHasNoErrors();

    expect(DB::table('shift_timing')->where('role_id', 60)->where('academy_id', $this->north)->value('in_time'))->toBe('07:00');
});
