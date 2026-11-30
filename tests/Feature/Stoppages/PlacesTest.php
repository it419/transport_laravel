<?php

use App\Livewire\Stoppages\PlaceForm;
use App\Livewire\Stoppages\PlaceImport;
use App\Livewire\Stoppages\PlaceList;
use App\Queries\Stoppages\PlaceQuery;
use App\Services\Stoppages\Places;
use App\Services\Stoppages\PlacesImport;
use App\Services\Stoppages\StoppageRefused;
use App\Services\Stoppages\Stoppages;
use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Route Management: states, districts, blocks and villages (CI3 Route::*_state … *_village, import_local_government_body; RM4, RM5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00:00');
    if (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    $this->places = app(Places::class);
    $this->me = Legacy::staff(['first_name' => 'Gurpreet']);
    $this->punjab = $this->places->add('state', ['name' => 'PUNJAB TEST', 'code' => '03'], $this->me);
    $this->ropar = $this->places->add('district', ['name' => 'ROPAR TEST', 'code' => '51', 'parent' => $this->punjab], $this->me);
    $this->chamkaur = $this->places->add('block', ['name' => 'CHAMKAUR TEST', 'code' => '0901', 'parent' => $this->ropar], $this->me);
    $this->bela = $this->places->add('village', ['name' => 'Bela Test', 'code' => '37001', 'parent' => $this->chamkaur], $this->me);
});

function placesSignIn(string $role, array $slugs): int
{
    $roleId = 1;
    if ($role !== 'admin') {
        $roleId = max(200, (int) DB::table('roles')->max('id') + 1);
        Legacy::role($roleId, $role);
    }
    Legacy::rolePermissions($roleId, ['management_type_id' => [24]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId, 'first_name' => 'Test']);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('adds places in CI3\'s row shapes, each with its whole chain of parents', function () {
    expect(DB::table('state')->where('state_id', $this->punjab)->first())->state_name->toBe('PUNJAB TEST')->state_code->toBe('03')->status->toEqual(1)
        ->staff_id->toEqual($this->me)->added_date->toBe('2026-11-28 10:00:00')
        ->and(DB::table('block')->where('block_id', $this->chamkaur)->first())->state_id->toEqual($this->punjab)->district_id->toEqual($this->ropar)
        ->and(DB::table('village')->where('village_id', $this->bela)->first())->state_id->toEqual($this->punjab)->district_id->toEqual($this->ropar)
        ->block_id->toEqual($this->chamkaur)->village_name->toBe('Bela Test');
});

it('takes a place once by name and code in its parent; the same name with another code or parent is fine; an edit keeps its own', function () {
    expect(fn () => $this->places->add('village', ['name' => 'bela test', 'code' => '37001', 'parent' => $this->chamkaur], $this->me))->toThrow(StoppageRefused::class, 'already');
    $twin = $this->places->add('village', ['name' => 'Bela Test', 'code' => '37002', 'parent' => $this->chamkaur], $this->me);
    expect($twin)->toBeGreaterThan($this->bela);
    expect(fn () => $this->places->add('state', ['name' => 'Punjab Test', 'code' => '99'], $this->me))->toThrow(StoppageRefused::class, 'already');

    $this->places->update('village', $this->bela, ['name' => 'Bela Test', 'code' => '37001', 'parent' => $this->chamkaur], $this->me);
    expect(fn () => $this->places->update('village', $this->bela, ['name' => 'Bela Test', 'code' => '37002', 'parent' => $this->chamkaur], $this->me))
        ->toThrow(StoppageRefused::class, 'already');
    expect(fn () => $this->places->add('block', ['name' => 'X', 'code' => '1', 'parent' => 999999], $this->me))->toThrow(StoppageRefused::class, 'district');
});

it('moves a village to another block with its district and state, and switches places off and on', function () {
    $other = $this->places->add('district', ['name' => 'MOHALI TEST', 'code' => '52', 'parent' => $this->punjab], $this->me);
    $kharar = $this->places->add('block', ['name' => 'KHARAR TEST', 'code' => '0902', 'parent' => $other], $this->me);
    $this->places->update('village', $this->bela, ['name' => 'Bela Test', 'code' => '37001', 'parent' => $kharar], $this->me);
    expect(DB::table('village')->where('village_id', $this->bela)->first())->district_id->toEqual($other)->block_id->toEqual($kharar);

    $this->places->setActive('block', $kharar, false);
    expect(app(PlaceQuery::class)->choices('block', $other))->toBe([])
        ->and(app(PlaceQuery::class)->choices('block', $other, keep: $kharar))->toBe([$kharar => 'KHARAR TEST (off)']);
});

it('lists a kind with its parents\' names for those with the list slug; the village list waits for a block or a keyword', function () {
    placesSignIn('inspactor', ['district', 'village']);

    Livewire::test(PlaceList::class, ['kind' => 'district'])->set('search', 'ROPAR')->assertSee('ROPAR TEST')->assertSee('PUNJAB TEST');
    Livewire::test(PlaceList::class, ['kind' => 'village'])->assertSee('Choose a block or type a name')->assertDontSee('Bela Test')
        ->set('search', 'Bela T')->assertSee('Bela Test')->assertSee('CHAMKAUR TEST');
    $this->get(route('places.index', 'block'))->assertForbidden();
    Livewire::test(PlaceList::class, ['kind' => 'district'])->call('confirmToggle', $this->ropar)->assertForbidden();
});

it('adds and edits through the form with the add and update slugs, the parent chosen level by level', function () {
    placesSignIn('inspactor', ['block', 'add_block', 'updateblock']);

    Livewire::test(PlaceForm::class, ['kind' => 'block'])->set('stateId', $this->punjab)->set('districtId', $this->ropar)->set('name', 'MORINDA TEST')->set('code', '0903')
        ->call('save')->assertHasNoErrors()->assertRedirect(route('places.index', 'block'));
    expect(DB::table('block')->where('block_name', 'MORINDA TEST')->value('district_id'))->toEqual($this->ropar);

    Livewire::test(PlaceForm::class, ['kind' => 'block', 'id' => $this->chamkaur])->assertSet('districtId', $this->ropar)->set('name', 'CHAMKAUR SAHIB TEST')->call('save')
        ->assertHasNoErrors();
    expect(DB::table('block')->where('block_id', $this->chamkaur)->value('block_name'))->toBe('CHAMKAUR SAHIB TEST');
    $this->get(route('places.create', 'village'))->assertForbidden();
});

it('imports places from CI3\'s CSV for admins only: a preview first, then nothing added twice', function () {
    $csv = "State Code,State Name,District Code,District Name,Block Code,Block Name,Village Code,Village Name\n"
        ."03,PUNJAB TEST,51,ropar test,0901,CHAMKAUR TEST,37001,Bela Test\n"
        ."03,PUNJAB TEST,51,ropar test,0901,CHAMKAUR TEST,37010,Dhoot Test\n"
        ."03,PUNJAB TEST,60,new district test,0950,NEW BLOCK TEST,38000,New Village Test\n";
    placesSignIn('admin', ['village']);

    $page = Livewire::test(PlaceImport::class)->set('file', Uploads::file('places.csv', $csv))->call('preview')
        ->assertSee('Dhoot Test')->assertSee('NEW DISTRICT TEST');
    expect(DB::table('village')->where('village_name', 'Dhoot Test')->exists())->toBeFalse();
    $page->call('import')->assertDispatched('toast', tone: 'success');
    expect(DB::table('village')->where('village_name', 'Dhoot Test')->value('block_id'))->toEqual($this->chamkaur)
        ->and(DB::table('district')->where('district_name', 'NEW DISTRICT TEST')->value('state_id'))->toEqual($this->punjab)
        ->and(DB::table('village')->where('village_name', 'Bela Test')->count())->toBe(1);

    placesSignIn('inspactor', ['village', 'add_village']);
    $this->get(route('places.import'))->assertForbidden();
});

it('maps CI3\'s Route Management pages to the ported ones, in the Routes area', function () {
    expect(PortedPages::url('route/stoppage'))->toBe(route('stoppages.index'))
        ->and(PortedPages::url('route/assignstoppage'))->toBe(route('stoppages.assigned'))
        ->and(PortedPages::url('route/village'))->toBe(route('places.index', 'village'))
        ->and(PortedPages::url('route/add_block'))->toBe(route('places.create', 'block'));

    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($admin, 'stoppages.route')['current'])->toBe('routes');
});

it('review 6: a block moved to another district takes its villages and their stoppages with it', function () {
    $other = $this->places->add('district', ['name' => 'MOHALI TEST', 'code' => '52', 'parent' => $this->punjab], $this->me);
    $baru = Legacy::academyNamed('Baru Sahib');
    $stop = app(Stoppages::class)->add(['academy_id' => $baru, 'village_id' => $this->bela, 'stoppage_name' => 'Bela Chowk',
        'latitude' => '30.9', 'longitude' => '76.4', 'distance_from_academy' => ''], $this->me);

    $this->places->update('block', $this->chamkaur, ['name' => 'CHAMKAUR TEST', 'code' => '0901', 'parent' => $other], $this->me);
    expect(DB::table('village')->where('village_id', $this->bela)->value('district_id'))->toEqual($other)
        ->and(DB::table('stoppage')->where('stoppage_id', $stop)->value('district_id'))->toEqual($other);
});

it('review 5: keeps only the first errors of a bad file in the preview', function () {
    $csv = "h\n".str_repeat(",,,,,,,\n", 60);
    placesSignIn('admin', ['village']);

    $page = Livewire::test(PlaceImport::class)->set('file', Uploads::file('bad.csv', $csv))->call('preview');
    expect($page->get('preview')['error_count'])->toBe(60)->and(count($page->get('preview')['errors']))->toBe(PlacesImport::ERRORS_KEPT);
});

it('R2: a village moved to another block takes its stoppages along', function () {
    $other = $this->places->add('block', ['name' => 'MORINDA TEST', 'code' => '0903', 'parent' => $this->ropar], $this->me);
    $stop = app(Stoppages::class)->add(['academy_id' => Legacy::academyNamed('Baru Sahib'), 'village_id' => $this->bela, 'stoppage_name' => 'Bela Chowk',
        'latitude' => '30.9', 'longitude' => '76.4', 'distance_from_academy' => ''], $this->me);

    $this->places->update('village', $this->bela, ['name' => 'Bela Test', 'code' => '37001', 'parent' => $other], $this->me);
    expect(DB::table('stoppage')->where('stoppage_id', $stop)->value('block_id'))->toEqual($other);
});

it('R4: offers an inactive parent only when the place already had it', function () {
    placesSignIn('inspactor', ['block', 'add_block', 'updateblock']);
    $off = $this->places->add('district', ['name' => 'OFF TEST', 'code' => '59', 'parent' => $this->punjab], $this->me);
    $this->places->setActive('district', $off, false);

    Livewire::test(PlaceForm::class, ['kind' => 'block'])->set('stateId', $this->punjab)->set('districtId', $off)->set('name', 'X TEST')->set('code', '1')
        ->call('save')->assertHasErrors(['districtId']);
    $this->places->setActive('district', $this->ropar, false);
    Livewire::test(PlaceForm::class, ['kind' => 'block', 'id' => $this->chamkaur])->call('save')->assertHasNoErrors();
});
