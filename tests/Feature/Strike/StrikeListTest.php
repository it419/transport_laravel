<?php

use App\Livewire\Strike\StrikeList;
use App\Queries\Strike\StrikeSettlementQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

beforeEach(function () {
    Carbon::setTestNow('2026-11-12 10:30:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->zone = Legacy::zone('Ropar');
    $this->academy = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
});
afterEach(fn () => Carbon::setTestNow());

/** Signs in a staff member of role 8 with these slugs (group 56) working with these academies, or an admin. */
function strikeSignIn(array $slugs = [], bool $admin = false, array $academies = []): void
{
    $roleId = $admin ? 1 : 8;
    Legacy::role($roleId, $admin ? 'admin' : 'maintenance_in_charge');
    if ($slugs !== []) {
        Legacy::managementType(56, 'Strike & Settlement');
        Legacy::rolePermissions($roleId, ['management_type_id' => [56]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
}

it('needs strike_settlement to see the list', function () {
    strikeSignIn(['formats']);
    $this->get(route('strike.index'))->assertForbidden();
});

it('lists strikes with zone, academy, date, status and how long pending ones have been open (S8)', function () {
    strikeSignIn(admin: true);
    Legacy::strike($this->zone, $this->academy, ['incident_date' => '2026-10-01', 'description' => 'Conductors stopped work', 'added_date' => '2026-10-01 09:00:00']);
    Legacy::strike($this->zone, $this->academy, ['incident_date' => '2026-11-10', 'description' => 'Settled dispute', 'resolved_status' => 1, 'added_date' => '2026-11-10 09:00:00']);

    $this->get(route('strike.index'))->assertOk()
        ->assertSeeInOrder(['Ropar', 'Baru Sahib', '10-Nov-2026', 'Settled dispute', 'Resolved'])
        ->assertSeeInOrder(['01-Oct-2026', 'Conductors stopped work', 'Pending', 'Open 42 days']);
});

it('filters by zone, academy and status', function () {
    strikeSignIn(admin: true);
    $other = Legacy::zone('Patiala');
    $otherAcademy = Legacy::academyNamed('Cheema', zoneId: $other);
    Legacy::strike($this->zone, $this->academy, ['description' => 'Ropar strike']);
    Legacy::strike($other, $otherAcademy, ['description' => 'Patiala strike', 'resolved_status' => 1]);

    Livewire::test(StrikeList::class)->set('zoneId', $other)->assertSee('Patiala strike')->assertDontSee('Ropar strike');
    Livewire::test(StrikeList::class)->set('status', 'pending')->assertSee('Ropar strike')->assertDontSee('Patiala strike');
    Livewire::test(StrikeList::class)->set('zoneId', $other)->set('academyId', $otherAcademy)->assertSee('Patiala strike');
});

it('clears the academy filter when the zone changes', function () {
    strikeSignIn(admin: true);

    Livewire::test(StrikeList::class)->set('zoneId', $this->zone)->set('academyId', $this->academy)
        ->set('zoneId', Legacy::zone('Patiala'))->assertSet('academyId', null);
});

it('marks a pending strike resolved with remarks and a settlement document', function () {
    strikeSignIn(['strike_settlement', 'add_strike_settlement'], academies: [$this->academy]);
    $id = Legacy::strike($this->zone, $this->academy);

    Livewire::test(StrikeList::class)
        ->call('confirmResolve', $id)->assertDispatched('open-modal', 'resolve-strike')
        ->set('resolveRemarks', 'New duty roster agreed')
        ->set('settlementDocument', Uploads::pdf('settlement.pdf'))
        ->call('saveResolve')->assertHasNoErrors()->assertDispatched('toast');

    expect(DB::table('strike_settlement')->where('settlement_id', $id)->first())->toMatchArray(['resolved_status' => 1, 'resolved_remarks' => 'New duty roster agreed']);
});

it('requires remarks and a real document to resolve (S6, S2)', function () {
    strikeSignIn(admin: true);
    $id = Legacy::strike($this->zone, $this->academy);

    Livewire::test(StrikeList::class)->call('confirmResolve', $id)->call('saveResolve')
        ->assertHasErrors(['resolveRemarks' => 'required', 'settlementDocument' => 'required']);
    Livewire::test(StrikeList::class)->call('confirmResolve', $id)->set('resolveRemarks', 'ok')
        ->set('settlementDocument', Uploads::file('shell.php', '<?php system($_GET["c"]);'))->call('saveResolve')
        ->assertHasErrors(['settlementDocument']);

    expect(DB::table('strike_settlement')->where('settlement_id', $id)->value('resolved_status'))->toBe(0)
        ->and($this->disk->allFiles())->toBe([]);
});

it('lets a list-only role look but not resolve or edit', function () {
    strikeSignIn(['strike_settlement'], academies: [$this->academy]);
    $id = Legacy::strike($this->zone, $this->academy);

    $this->get(route('strike.index'))->assertOk()->assertDontSee('confirmResolve', false)->assertDontSee(route('strike.edit', $id), false);
    Livewire::test(StrikeList::class)->call('confirmResolve', $id)->assertForbidden();
    Livewire::test(StrikeList::class)->call('saveResolve')->assertForbidden();
});

it('does not resolve a strike that is already resolved, or let the browser pick the row', function () {
    strikeSignIn(admin: true);
    $resolved = Legacy::strike($this->zone, $this->academy, ['resolved_status' => 1]);

    Livewire::test(StrikeList::class)->call('confirmResolve', $resolved)->assertNotDispatched('open-modal')->assertDispatched('toast');
    expect(fn () => Livewire::test(StrikeList::class)->set('resolvingId', $resolved))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('opens both documents through a permission-checked route, and only for active strikes', function () {
    strikeSignIn(['strike_settlement'], academies: [$this->academy]);
    $this->disk->put('strikesettlement/document/1700000000_notice.pdf', '%PDF');
    $this->disk->put('strikesettlement/settlement_document/1700000001_settled.pdf', '%PDF');
    $this->disk->put('strikesettlement/document/1700000002_shell.php', '<?php');
    $id = Legacy::strike($this->zone, $this->academy, ['document' => '1700000000_notice.pdf', 'settlement_document' => '1700000001_settled.pdf']);
    $php = Legacy::strike($this->zone, $this->academy, ['document' => '1700000002_shell.php']);

    expect($this->get(route('strike.document', [$id, 'document']))->assertOk()->headers->get('content-type'))->toBe('application/pdf');
    $this->get(route('strike.document', [$id, 'settlement-document']))->assertOk();
    $this->get(route('strike.document', [$php, 'document']))->assertNotFound(); // an old CI3 upload of another type is never served
    $this->get(route('strike.document', [Legacy::strike($this->zone, $this->academy, ['status' => 0, 'document' => '1700000000_notice.pdf']), 'document']))->assertNotFound();
});

it('says so, without claiming success, when someone else resolved the strike first', function () {
    strikeSignIn(admin: true);
    $id = Legacy::strike($this->zone, $this->academy);

    $page = Livewire::test(StrikeList::class)->call('confirmResolve', $id)->set('resolveRemarks', 'ok')->set('settlementDocument', Uploads::pdf());
    DB::table('strike_settlement')->where('settlement_id', $id)->update(['resolved_status' => 1]);

    $page->call('saveResolve')
        ->assertDispatched('toast', message: 'This strike was resolved by someone else meanwhile.', tone: 'info')
        ->assertNotDispatched('toast', message: 'Marked as resolved successfully', tone: 'success');
    expect($this->disk->allFiles())->toBe([]);
});

it('says "Future date" instead of negative days for old rows dated ahead', function () {
    strikeSignIn(admin: true);
    Legacy::strike($this->zone, $this->academy, ['incident_date' => '2026-11-15']);

    $this->get(route('strike.index'))->assertOk()->assertSee('Future date')->assertDontSee('Open -');
});

it('shows a non-admin only the strikes, zones and academies they work with; an admin sees all (H7)', function () {
    $patiala = Legacy::zone('Patiala');
    $cheema = Legacy::academyNamed('Cheema', zoneId: $patiala);
    $kotla = Legacy::academyNamed('Kotla', zoneId: $this->zone);
    Legacy::strike($this->zone, $this->academy, ['description' => 'Baru Sahib strike']);
    Legacy::strike($patiala, $cheema, ['description' => 'Cheema strike']);
    Legacy::strike($this->zone, $kotla, ['description' => 'Kotla strike']);

    strikeSignIn(['strike_settlement'], academies: [$this->academy]);
    Livewire::test(StrikeList::class)
        ->assertSee('Baru Sahib strike')->assertDontSee('Cheema strike')->assertDontSee('Kotla strike')
        ->assertViewHas('zones', [$this->zone => 'Ropar'])
        ->set('zoneId', $this->zone)->assertViewHas('academies', [$this->academy => 'Baru Sahib'])
        ->set('zoneId', $patiala)->set('academyId', $cheema)->assertDontSee('Cheema strike'); // a filter cannot widen it

    strikeSignIn(admin: true);
    Livewire::test(StrikeList::class)->assertSee('Baru Sahib strike')->assertSee('Cheema strike')->assertSee('Kotla strike')
        ->assertViewHas('zones', fn ($zones) => isset($zones[$this->zone], $zones[$patiala]));
});

it('shows a non-admin who works with no academy no strikes (H7)', function () {
    Legacy::strike($this->zone, $this->academy, ['description' => 'Baru Sahib strike']);
    Legacy::strike($this->zone, 0, ['description' => 'Old row without an academy']);
    strikeSignIn(['strike_settlement']);

    Livewire::test(StrikeList::class)->assertDontSee('Baru Sahib strike')->assertDontSee('Old row without an academy')->assertViewHas('zones', []);
});

it('lets a non-admin resolve only strikes of their academies, checked again when saving (H7)', function () {
    $cheema = Legacy::academyNamed('Cheema', zoneId: $this->zone);
    $other = Legacy::strike($this->zone, $cheema);
    $own = Legacy::strike($this->zone, $this->academy);
    strikeSignIn(['strike_settlement', 'add_strike_settlement'], academies: [$this->academy]);

    Livewire::test(StrikeList::class)->call('confirmResolve', $other)->assertNotFound();
    $page = Livewire::test(StrikeList::class)->call('confirmResolve', $own)
        ->set('resolveRemarks', 'Agreed')->set('settlementDocument', Uploads::pdf('settlement.pdf'));
    DB::table('strike_settlement')->where('settlement_id', $own)->update(['academy_id' => $cheema]); // moved meanwhile
    $page->call('saveResolve')->assertNotFound();

    expect(DB::table('strike_settlement')->whereIn('settlement_id', [$own, $other])->pluck('resolved_status')->all())->toBe([0, 0])
        ->and($this->disk->allFiles())->toBe([]);
});

it('serves the documents of a strike only to staff of its academy, or an admin (H7)', function () {
    $this->disk->put('strikesettlement/document/1700000000_notice.pdf', '%PDF');
    $this->disk->put('strikesettlement/settlement_document/1700000001_settled.pdf', '%PDF');
    $other = Legacy::strike($this->zone, Legacy::academyNamed('Cheema', zoneId: $this->zone), ['document' => '1700000000_notice.pdf', 'settlement_document' => '1700000001_settled.pdf']);

    strikeSignIn(['strike_settlement'], academies: [$this->academy]);
    $this->get(route('strike.document', [$other, 'document']))->assertNotFound();
    $this->get(route('strike.document', [$other, 'settlement-document']))->assertNotFound();

    strikeSignIn(admin: true);
    $this->get(route('strike.document', [$other, 'document']))->assertOk();
});

it('counts pending strikes only in the staff member\'s academies (the Home figure), all for admins', function () {
    $zone = Legacy::zone('Sirmaur');
    $mine = Legacy::academyNamed('Mine Academy', zoneId: $zone);
    $theirs = Legacy::academyNamed('Their Academy', zoneId: $zone);
    $before = app(StrikeSettlementQuery::class)->pendingCount(null);
    Legacy::strike($zone, $mine);
    Legacy::strike($zone, $theirs);

    expect(app(StrikeSettlementQuery::class)->pendingCount([$mine]))->toBe(1)
        ->and(app(StrikeSettlementQuery::class)->pendingCount([]))->toBe(0)
        ->and(app(StrikeSettlementQuery::class)->pendingCount(null))->toBe($before + 2);
});
