<?php

use App\Services\Continue\ContinueRefused;
use App\Services\Continue\ContinueRequests;
use App\Support\LegacyIds;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** The shared continue process for conductors (CI3 ContinueRequestModel + Continueprocess; CN1). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-27 10:00:00');
    $this->c = app(ContinueRequests::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->me = Legacy::staff(['first_name' => 'Gurpreet', 'last_name' => 'Kaur']);
    // the discontinued conductor coming back, still linked to his old vehicle (a contract discontinue leaves the link)
    $this->ravi = Legacy::conductorRow($this->baru, ['conductor_name' => 'Ravi', 'status' => 0, 'conductor_approval_status' => 1, 'assign_conductor' => 1,
        'discontinue_reason' => 'Left for harvest', 'discontinue_date' => '2026-10-01 09:00:00', 'prev_vehicle_id' => 5, 'prev_conductor_id' => 6,
        'conductor_adhaar_document' => 'old-aadhaar.pdf']);
    $this->oldBus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 9, 'rc_number' => 'OLD-1', 'conductor_id' => $this->ravi, 'assign_conductor' => 1, 'status' => 0]);
    $this->free = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 10, 'rc_number' => 'FREE-1']);
    $this->amar = Legacy::conductorRow($this->baru, ['conductor_name' => 'Amar', 'conductor_approval_status' => 1, 'assign_conductor' => 1]);
    $this->taken = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 11, 'rc_number' => 'TAKEN-1', 'conductor_id' => $this->amar, 'assign_conductor' => 1]);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 3, 'rc_number' => 'NO-CONDUCTOR-SEAT']);
    Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_type' => 2, 'vehicle_sub_type' => 9, 'rc_number' => 'OTHER-ACADEMY']);
    $this->files = ['conductor_adhaar_document' => 'a.pdf', 'character_certificate' => 'c.pdf', 'conductor_performa' => 'p.pdf', 'gate_entry' => 'g.pdf', 'any_other_conductor_document' => 'photo.jpg'];
});

function continueRow(int $id): object
{
    return DB::table('conductor')->where('conductor_id', $id)->first();
}

it('offers free conductor vehicles of the conductor\'s academy, and conductors to replace there', function () {
    $new = collect($this->c->options('conductor', continueRow($this->ravi), 'new', null))->pluck('rc_number')->all();
    $replace = $this->c->options('conductor', continueRow($this->ravi), 'replace', null);

    expect($new)->toBe(['FREE-1'])
        ->and($replace)->toHaveCount(1)->and($replace[0])->toMatchArray(['id' => $this->amar, 'name' => 'Amar', 'vehicle_id' => $this->taken, 'rc_number' => 'TAKEN-1'])
        ->and($this->c->options('conductor', continueRow($this->ravi), 'new', [$this->cheema]))->toBe([]);
});

it('submits a request in CI3\'s shape: the conductor is back, approvals reset, documents replaced, his old vehicle freed', function () {
    $older = DB::table('continue_request')->insertGetId(['entity_type' => 'conductor', 'entity_id' => $this->ravi, 'mode' => 'new', 'target_vehicle_id' => $this->free,
        'remarks' => 'x', 'status' => 0, 'requested_by' => 1, 'requested_at' => '2026-09-01 10:00:00']);
    $id = $this->c->submit('conductor', continueRow($this->ravi), $this->me, ['mode' => 'new', 'target' => $this->free], 'Back after harvest', $this->files);

    expect(continueRow($this->ravi))->status->toEqual(1)->conductor_approval_status->toEqual(0)->prev_vehicle_id->toBeNull()->prev_conductor_id->toBeNull()
        ->conductor_adhaar_document->toBe('a.pdf')->any_other_conductor_document->toBe('photo.jpg')->assign_conductor->toEqual(0);
    expect(DB::table('vehicle')->where('vehicle_id', $this->oldBus)->first())->conductor_id->toEqual(0)->assign_conductor->toEqual(0)
        ->and(DB::table('vehicle_academy')->where('vehicle_id', $this->oldBus)->where('conductor_id', $this->ravi)->where('logtype', 3)->where('created_by', $this->me)->exists())->toBeTrue();
    expect(DB::table('continue_request')->where('id', $older)->first())->status->toEqual(2)->status_remarks->toBe('Replaced by a new continue request');
    $req = DB::table('continue_request')->where('id', $id)->first();
    expect($req)->entity_type->toBe('conductor')->entity_id->toEqual($this->ravi)->mode->toBe('new')->target_vehicle_id->toEqual($this->free)
        ->replace_entity_id->toBeNull()->academy_id->toEqual($this->baru)->remarks->toBe('Back after harvest')->status->toEqual(0)
        ->requested_by->toEqual($this->me)->requested_at->toBe('2026-11-27 10:00:00')
        ->and(json_decode($req->old_documents, true)['conductor_adhaar_document'])->toBe('old-aadhaar.pdf')
        ->and(json_decode($req->previous_snapshot, true))->toMatchArray(['reason' => 'Left for harvest', 'discontinue_date' => '2026-10-01']);
});

it('refuses a request for a conductor who is not discontinued, or a vehicle that is no longer offered', function () {
    expect(fn () => $this->c->submit('conductor', continueRow($this->amar), $this->me, ['mode' => 'new', 'target' => $this->free], 'x', $this->files))
        ->toThrow(ContinueRefused::class, 'not discontinued')
        ->and(fn () => $this->c->submit('conductor', continueRow($this->ravi), $this->me, ['mode' => 'new', 'target' => $this->taken], 'x', $this->files))
        ->toThrow(ContinueRefused::class, 'no longer')
        ->and(fn () => $this->c->submit('conductor', continueRow($this->ravi), $this->me, ['mode' => 'new', 'target' => $this->free], ' ', $this->files))
        ->toThrow(ContinueRefused::class, 'remarks');
});

it('keeps two pending requests from taking the same vehicle', function () {
    $other = Legacy::conductorRow($this->baru, ['conductor_name' => 'Other', 'status' => 0]);
    $this->c->submit('conductor', continueRow($other), $this->me, ['mode' => 'new', 'target' => $this->free], 'first', $this->files);

    expect($this->c->options('conductor', continueRow($this->ravi), 'new', null))->toBe([]);
});

it('applies a New request on approval: the conductor goes on the vehicle and its change count goes up', function () {
    $this->c->submit('conductor', continueRow($this->ravi), $this->me, ['mode' => 'new', 'target' => $this->free], 'Back', $this->files);
    $error = LegacyIds::transaction(['vehicle_conductor_max_count'], fn () => $this->c->apply('conductor', $this->ravi, 99));

    expect($error)->toBeNull()
        ->and(DB::table('vehicle')->where('vehicle_id', $this->free)->first())->conductor_id->toEqual($this->ravi)->assign_conductor->toEqual(1)
        ->and(continueRow($this->ravi)->assign_conductor)->toEqual(1)
        ->and(DB::table('vehicle_conductor_max_count')->where('vehicle_id', $this->free)->first())->curr_conductor_count->toEqual(1)->max_conductor_allowed->toEqual(4)
        ->and(DB::table('continue_request')->where('entity_id', $this->ravi)->first())->status->toEqual(1)->applied_by->toEqual(99)->applied_at->toBe('2026-11-27 10:00:00');
});

it('applies a Replace request: the conductor on the vehicle is taken off and logged', function () {
    $this->c->submit('conductor', continueRow($this->ravi), $this->me, ['mode' => 'replace', 'target' => $this->amar], 'Replace Amar', $this->files);
    $error = LegacyIds::transaction(['vehicle_conductor_max_count'], fn () => $this->c->apply('conductor', $this->ravi, 99));

    expect($error)->toBeNull()
        ->and(DB::table('vehicle')->where('vehicle_id', $this->taken)->value('conductor_id'))->toEqual($this->ravi)
        ->and(continueRow($this->amar)->assign_conductor)->toEqual(0)
        ->and(DB::table('vehicle_academy')->where('vehicle_id', $this->taken)->where('conductor_id', $this->amar)->where('logtype', 3)->where('created_by', 99)->exists())->toBeTrue();
});

it('refuses to apply when the chosen vehicle was taken meanwhile, and does nothing without a request', function () {
    $this->c->submit('conductor', continueRow($this->ravi), $this->me, ['mode' => 'new', 'target' => $this->free], 'Back', $this->files);
    DB::table('vehicle')->where('vehicle_id', $this->free)->update(['conductor_id' => $this->amar, 'assign_conductor' => 1]);

    expect(LegacyIds::transaction(['vehicle_conductor_max_count'], fn () => $this->c->apply('conductor', $this->ravi, 99)))->toContain('FREE-1')->toContain('no longer free')
        ->and((int) DB::table('continue_request')->where('entity_id', $this->ravi)->value('status'))->toBe(0)
        ->and($this->c->apply('conductor', $this->amar, 99))->toBeNull();
});

it('cancels a request when the conductor is discontinued again, and lets an admin cancel one with a note', function () {
    $this->c->submit('conductor', continueRow($this->ravi), $this->me, ['mode' => 'new', 'target' => $this->free], 'Back', $this->files);
    $req = (int) DB::table('continue_request')->where('entity_id', $this->ravi)->value('id');
    expect($this->c->pending('conductor', $this->ravi)->id)->toEqual($req)
        // who raised it may not cancel it (review D1): a second admin does
        ->and($this->c->cancel($req, Legacy::staff(['first_name' => 'Harjit', 'last_name' => 'Singh'])))->toBeTrue()
        ->and(DB::table('continue_request')->where('id', $req)->first())->status->toEqual(2)->status_remarks->toBe('Cancelled by Harjit Singh on 27-11-2026 10:00')
        ->and($this->c->pending('conductor', $this->ravi))->toBeNull();

    DB::table('conductor')->where('conductor_id', $this->ravi)->update(['status' => 0, 'discontinue_date' => '2026-10-01 00:00:00']);
    $this->c->submit('conductor', continueRow($this->ravi), $this->me, ['mode' => 'new', 'target' => $this->free], 'Again', $this->files);
    DB::table('conductor')->where('conductor_id', $this->ravi)->update(['status' => 0, 'discontinue_date' => '2026-11-28 08:00:00']);
    expect($this->c->pending('conductor', $this->ravi))->toBeNull()
        ->and(DB::table('continue_request')->where('entity_id', $this->ravi)->orderByDesc('id')->value('status_remarks'))->toBe('Record discontinued again before approval');
});

it('describes a request as CI3\'s panel does', function () {
    DB::table('roles')->insertOrIgnore(['id' => 77, 'role_name' => 'Office Staff', 'slug' => 'office_staff_type_2', 'status' => 1]);
    DB::table('staff')->where('staff_id', $this->me)->update(['role_id' => 77]);
    $this->c->submit('conductor', continueRow($this->ravi), $this->me, ['mode' => 'replace', 'target' => $this->amar], 'Replace Amar', $this->files);

    expect($this->c->describe($this->c->pending('conductor', $this->ravi)))->toBe([
        'Left' => 'Left for harvest (01-10-2026)',
        'Replace' => 'Amar on vehicle TAKEN-1',
        'Requested by' => 'Gurpreet Kaur (Office Staff), 27-11-2026 10:00',
        'Continue remarks' => 'Replace Amar',
    ]);
});
