<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-12 10:30:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->zone = Legacy::zone('Ropar');
    $this->academy = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
    Legacy::role(1, 'admin');
});
afterEach(fn () => Carbon::setTestNow());

it('shows a resolved strike in full: what happened, both documents, who added and settled it (S9)', function () {
    $staff = Legacy::staff(['role_id' => 1, 'first_name' => 'GURPREET', 'last_name' => 'KAUR']);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($staff));
    $this->disk->put('strikesettlement/document/1700000000_notice.pdf', '%PDF');
    $this->disk->put('strikesettlement/settlement_document/1700000001_settled.pdf', '%PDF');
    $id = Legacy::strike($this->zone, $this->academy, [
        'incident_date' => '2026-11-01', 'description' => "Drivers stopped work\nover late salary", 'document' => '1700000000_notice.pdf',
        'resolved_status' => 1, 'resolved_remarks' => 'Salary released', 'settlement_document' => '1700000001_settled.pdf',
        'resolved_date' => '2026-11-04 16:00:00', 'resolved_by' => $staff, 'created_by' => $staff, 'added_date' => '2026-11-01 11:00:00',
    ]);

    $this->get(route('strike.show', $id))->assertOk()
        ->assertSeeInOrder(['Baru Sahib', 'Ropar', '01-Nov-2026', 'Drivers stopped work', 'over late salary'])
        ->assertSee('Resolved')->assertSee('Salary released')->assertSee('04-Nov-2026')->assertSee('Settled in 3 days')
        ->assertSee('Gurpreet Kaur')
        ->assertSee(route('strike.document', [$id, 'document']), false)
        ->assertSee(route('strike.document', [$id, 'settlement-document']), false);
});

it('shows how long a pending strike has been open, and offers edit and resolve to managers', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $id = Legacy::strike($this->zone, $this->academy, ['incident_date' => '2026-11-02']);

    $this->get(route('strike.show', $id))->assertOk()
        ->assertSee('Pending')->assertSee('Open 10 days')
        ->assertSee(route('strike.edit', $id), false);
});

it('says when a document is not on this server', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $id = Legacy::strike($this->zone, $this->academy, ['document' => '1600000000_old.pdf']);

    $this->get(route('strike.show', $id))->assertOk()->assertSee('not on this server')
        ->assertDontSee(route('strike.document', [$id, 'document']), false);
});

it('needs the list permission, and 404s for removed or unknown strikes', function () {
    Legacy::role(8, 'maintenance_in_charge');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 8])));
    $this->get(route('strike.show', Legacy::strike($this->zone, $this->academy)))->assertForbidden();

    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->get(route('strike.show', Legacy::strike($this->zone, $this->academy, ['status' => 0])))->assertNotFound();
    $this->get(route('strike.show', 999999))->assertNotFound();
});

it('shows a non-admin only strikes of their academies, and 404s for those of another academy (H7)', function () {
    Legacy::role(8, 'maintenance_in_charge');
    Legacy::managementType(56, 'Strike & Settlement');
    Legacy::rolePermissions(8, ['management_type_id' => [56], 'strike_settlement' => '1']);
    $staff = Legacy::staff(['role_id' => 8]);
    DB::table('staff_academy')->insert(['staff_id' => $staff, 'academy_id' => $this->academy, 'status' => 1]);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($staff));
    $own = Legacy::strike($this->zone, $this->academy);
    $other = Legacy::strike($this->zone, Legacy::academyNamed('Cheema', zoneId: $this->zone));

    $this->get(route('strike.show', $own))->assertOk()->assertSee('Baru Sahib');
    $this->get(route('strike.show', $other))->assertNotFound();
});
