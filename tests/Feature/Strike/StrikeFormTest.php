<?php

use App\Livewire\Strike\StrikeForm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

function strikeFormSignIn(array $slugs = [], bool $admin = false, array $academies = []): int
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

    return $id;
}

it('needs add_strike_settlement to record or edit', function () {
    strikeFormSignIn(['strike_settlement']);

    $this->get(route('strike.create'))->assertForbidden();
    $this->get(route('strike.edit', Legacy::strike($this->zone, $this->academy)))->assertForbidden();
});

it('records a strike, with today as the default date, and returns to the list', function () {
    $staff = strikeFormSignIn(admin: true);

    Livewire::test(StrikeForm::class)
        ->assertSet('incidentDate', '2026-11-12')
        ->set('zoneId', $this->zone)->set('academyId', $this->academy)
        ->set('description', 'Drivers stopped work over late salary')
        ->set('document', Uploads::pdf('notice.pdf'))
        ->call('save')->assertHasNoErrors()->assertRedirect(route('strike.index'));

    expect(DB::table('strike_settlement')->first())->toMatchArray([
        'zone_id' => $this->zone, 'academy_id' => $this->academy, 'incident_date' => '2026-11-12', 'created_by' => $staff,
        'document' => '1794459600_notice.pdf',
    ])->and(session('toast'))->toMatchArray(['message' => 'Record saved successfully']);
});

it('offers only the chosen zone\'s active academies and clears the academy when the zone changes', function () {
    strikeFormSignIn(admin: true);
    $other = Legacy::zone('Patiala');
    Legacy::academyNamed('Cheema', zoneId: $other);

    Livewire::test(StrikeForm::class)
        ->set('zoneId', $this->zone)->assertSee('Baru Sahib')->assertDontSee('Cheema')
        ->set('academyId', $this->academy)
        ->set('zoneId', $other)->assertSet('academyId', null)->assertSee('Cheema');
});

it('refuses an academy of another zone, a future date, emoji and files that are not documents (S4, S5)', function () {
    strikeFormSignIn(admin: true);
    $otherAcademy = Legacy::academyNamed('Cheema', zoneId: Legacy::zone('Patiala'));

    Livewire::test(StrikeForm::class)->call('save')
        ->assertHasErrors(['zoneId' => 'required', 'academyId' => 'required', 'description' => 'required']);
    Livewire::test(StrikeForm::class)
        ->set('zoneId', $this->zone)->set('academyId', $otherAcademy)->set('incidentDate', '2026-11-13')
        ->set('description', "Strike \u{1F6A8}")->set('document', Uploads::file('run.php', '<?php echo 1;'))
        ->call('save')->assertHasErrors(['academyId', 'incidentDate', 'description', 'document']);

    expect(DB::table('strike_settlement')->count())->toBe(0)->and($this->disk->allFiles())->toBe([]);
});

it('edits a pending strike and keeps its document when none is chosen', function () {
    strikeFormSignIn(admin: true);
    $id = Legacy::strike($this->zone, $this->academy, ['document' => 'old.pdf', 'description' => 'Old text']);

    Livewire::test(StrikeForm::class, ['settlement' => $id])
        ->assertSet('description', 'Old text')->assertSet('zoneId', $this->zone)->assertSet('academyId', $this->academy)
        ->set('description', 'New text')->call('save')
        ->assertHasNoErrors()->assertRedirect(route('strike.index'));

    expect(DB::table('strike_settlement')->where('settlement_id', $id)->first())->toMatchArray(['description' => 'New text', 'document' => 'old.pdf'])
        ->and(session('toast'))->toMatchArray(['message' => 'Record updated successfully']);
});

it('sends resolved strikes back to the list instead of editing them, like CI3 (S6)', function () {
    strikeFormSignIn(admin: true);
    $id = Legacy::strike($this->zone, $this->academy, ['resolved_status' => 1]);

    $this->get(route('strike.edit', $id))->assertRedirect(route('strike.index'))->assertSessionHas('toast');
    $this->get(route('strike.edit', 999999))->assertNotFound();
});

it('shows the chosen academy\'s strike history beside the form, with pending ones linked', function () {
    strikeFormSignIn(admin: true);
    $pending = Legacy::strike($this->zone, $this->academy, ['incident_date' => '2026-10-20', 'description' => 'Drivers stopped work over salary']);
    Legacy::strike($this->zone, $this->academy, ['incident_date' => '2026-03-02', 'description' => 'Conductors walked out', 'resolved_status' => 1]);
    Legacy::strike($this->zone, Legacy::academyNamed('Cheema', zoneId: $this->zone), ['description' => 'Elsewhere in the zone']);

    Livewire::test(StrikeForm::class)
        ->assertSeeInOrder(['>3<', 'strikes across all academies', '2 pending', 'Choose a zone and academy to narrow this down'])
        ->set('zoneId', $this->zone)->assertSeeInOrder(['>3<', 'strikes in Ropar', '2 pending'])
        ->set('academyId', $this->academy)
        ->assertSeeInOrder(['>2<', 'strikes at Baru Sahib', '1 pending'])
        ->assertSeeInOrder(['20-Oct-2026', 'Pending', 'Drivers stopped work over salary', '02-Mar-2026', 'Resolved', 'Conductors walked out'])
        ->assertSeeHtml(route('strike.show', $pending))
        ->assertDontSee('Elsewhere in the zone');
});

it('offers a drop zone for the document that keeps the file input Livewire uploads through', function () {
    strikeFormSignIn(admin: true);

    $this->get(route('strike.create'))->assertOk()
        ->assertSee('Drop a file here or')
        ->assertSee('id="document"', false)
        ->assertSee('wire:model="document"', false);
});

it('explains, instead of a 404, when the strike was resolved while it was being edited', function () {
    strikeFormSignIn(admin: true);
    $id = Legacy::strike($this->zone, $this->academy);

    $page = Livewire::test(StrikeForm::class, ['settlement' => $id])->set('description', 'Changed meanwhile');
    DB::table('strike_settlement')->where('settlement_id', $id)->update(['resolved_status' => 1]);

    $page->call('save')->assertRedirect(route('strike.index'));
    expect(session('toast'))->toMatchArray(['message' => 'This strike was resolved meanwhile; it can no longer be edited.'])
        ->and(DB::table('strike_settlement')->where('settlement_id', $id)->value('description'))->not->toBe('Changed meanwhile');
});

it('adds no empty academy option for an old row without an academy', function () {
    strikeFormSignIn(admin: true);
    $id = Legacy::strike($this->zone, 0);

    Livewire::test(StrikeForm::class, ['settlement' => $id])->assertDontSee('Academy (inactive)');
});

it('offers a non-admin only the zones and academies they work with, and refuses any other on save (H7)', function () {
    $kotla = Legacy::academyNamed('Kotla', zoneId: $this->zone);
    $patiala = Legacy::zone('Patiala');
    $cheema = Legacy::academyNamed('Cheema', zoneId: $patiala);
    strikeFormSignIn(['add_strike_settlement'], academies: [$this->academy]);

    Livewire::test(StrikeForm::class)
        ->assertViewHas('zones', [$this->zone => 'Ropar'])
        ->set('zoneId', $this->zone)->assertViewHas('academies', [$this->academy => 'Baru Sahib'])
        ->set('academyId', $kotla)->set('description', 'Drivers stopped work')->call('save')->assertHasErrors(['academyId'])
        ->set('zoneId', $patiala)->set('academyId', $cheema)->call('save')->assertHasErrors(['zoneId', 'academyId']);

    expect(DB::table('strike_settlement')->count())->toBe(0);
});

it('404s editing a strike of another academy for a non-admin, and checks again on save (H7)', function () {
    $kotla = Legacy::academyNamed('Kotla', zoneId: $this->zone);
    $other = Legacy::strike($this->zone, $kotla);
    $own = Legacy::strike($this->zone, $this->academy, ['description' => 'Old text']);
    strikeFormSignIn(['add_strike_settlement'], academies: [$this->academy]);

    $this->get(route('strike.edit', $other))->assertNotFound();
    $page = Livewire::test(StrikeForm::class, ['settlement' => $own])->set('description', 'Changed');
    DB::table('strike_settlement')->where('settlement_id', $own)->update(['academy_id' => $kotla]); // moved meanwhile
    $page->call('save')->assertNotFound();

    expect(DB::table('strike_settlement')->where('settlement_id', $own)->value('description'))->toBe('Old text');
});

it('shows a non-admin the strike history of their academies only (H7)', function () {
    Legacy::strike($this->zone, $this->academy, ['description' => 'Our own strike']);
    Legacy::strike($this->zone, Legacy::academyNamed('Kotla', zoneId: $this->zone), ['description' => 'Strike at Kotla']);
    strikeFormSignIn(['add_strike_settlement'], academies: [$this->academy]);

    Livewire::test(StrikeForm::class)
        ->assertSeeInOrder(['>1<', 'strike across your academies'])->assertSee('Our own strike')->assertDontSee('Strike at Kotla')
        ->set('zoneId', $this->zone)->assertSeeInOrder(['>1<', 'strike in Ropar'])->assertDontSee('Strike at Kotla');
});
