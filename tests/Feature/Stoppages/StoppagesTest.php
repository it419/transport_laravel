<?php

use App\Livewire\Stoppages\StoppageForm;
use App\Livewire\Stoppages\StoppageList;
use App\Services\Stoppages\Places;
use App\Services\Stoppages\StoppageRefused;
use App\Services\Stoppages\Stoppages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Route Management: stoppages (CI3 Route::add_stoppage, savestoppage, updatestoppage, stoppage_listing, csv_download; RM1, RM5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00:00');
    config(['services.google_maps.key' => 'test-key', 'services.google_maps.server_key' => null]);
    if (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    $p = app(Places::class);
    $me = Legacy::staff();
    $this->punjab = $p->add('state', ['name' => 'PUNJAB TEST', 'code' => '03'], $me);
    $this->ropar = $p->add('district', ['name' => 'ROPAR TEST', 'code' => '51', 'parent' => $this->punjab], $me);
    $this->chamkaur = $p->add('block', ['name' => 'CHAMKAUR TEST', 'code' => '0901', 'parent' => $this->ropar], $me);
    $this->bela = $p->add('village', ['name' => 'Bela Test', 'code' => '37001', 'parent' => $this->chamkaur], $me);
    $this->dhoot = $p->add('village', ['name' => 'Dhoot Test', 'code' => '37002', 'parent' => $this->chamkaur], $me);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    DB::table('academy')->where('academy_id', $this->baru)->update(['latitude' => '30.90', 'longitude' => '76.50']);
    $this->stoppages = app(Stoppages::class);
    $this->f = fn (array $over = []) => array_merge(['academy_id' => $this->baru, 'village_id' => $this->bela, 'stoppage_name' => 'Bela Chowk',
        'latitude' => '30.95', 'longitude' => '76.40', 'distance_from_academy' => '12.5'], $over);
    $this->chowk = $this->stoppages->add(($this->f)(), $me);
    $this->far = $this->stoppages->add(($this->f)(['academy_id' => $this->cheema, 'stoppage_name' => 'Cheema Gate']), $me);
});

function stoppageSignIn(array $slugs, array $academies): int
{
    $roleId = max(200, (int) DB::table('roles')->max('id') + 1);
    Legacy::role($roleId, 'inspactor');
    Legacy::rolePermissions($roleId, ['management_type_id' => [24]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId, 'first_name' => 'Test']);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('adds a stoppage in CI3\'s row shape with the village\'s block, district and state; one name once in an academy\'s village', function () {
    expect(DB::table('stoppage')->where('stoppage_id', $this->chowk)->first())->academy_id->toEqual($this->baru)->state_id->toEqual($this->punjab)
        ->district_id->toEqual($this->ropar)->block_id->toEqual($this->chamkaur)->village_id->toEqual($this->bela)->stoppage_name->toBe('Bela Chowk')
        ->latitude->toBe('30.95')->longitude->toBe('76.40')->distance_from_academy->toBe('12.5')->status->toEqual(1)->added_date->toBe('2026-11-28 10:00:00');

    expect(fn () => $this->stoppages->add(($this->f)(['stoppage_name' => 'bela chowk']), 1))->toThrow(StoppageRefused::class, 'already')
        ->and($this->stoppages->add(($this->f)(['village_id' => $this->dhoot]), 1))->toBeInt();
    $this->stoppages->update($this->chowk, ($this->f)(['latitude' => '30.96']), 1);
    expect(DB::table('stoppage')->where('stoppage_id', $this->chowk)->value('latitude'))->toBe('30.96');
});

it('lists the stoppages of the user\'s academies with place names, filtered level by level and by name', function () {
    stoppageSignIn(['stoppage'], [$this->baru]);

    Livewire::test(StoppageList::class)->assertSee('Bela Chowk')->assertSee('CHAMKAUR TEST')->assertSee('Bela Test')->assertDontSee('Cheema Gate')
        ->set('stateId', $this->punjab)->set('districtId', $this->ropar)->set('blockId', $this->chamkaur)->set('villageId', $this->dhoot)->assertDontSee('Bela Chowk')
        ->set('villageId', null)->set('search', 'chowk')->assertSee('Bela Chowk');
    $this->get(route('stoppages.edit', $this->far))->assertForbidden();
});

it('adds through the form, checks the coordinates, and calculates the road distance from the academy on the server (RM1)', function () {
    stoppageSignIn(['stoppage', 'add_stoppage'], [$this->baru]);
    Http::fake(['*/distancematrix/*' => Http::response(['status' => 'OK', 'rows' => [['elements' => [['status' => 'OK', 'distance' => ['value' => 14250]]]]]])]);

    $form = Livewire::test(StoppageForm::class)->set('academyId', $this->baru)->set('stateId', $this->punjab)->set('districtId', $this->ropar)
        ->set('blockId', $this->chamkaur)->set('villageId', $this->dhoot)->set('name', 'Dhoot Adda')->set('latitude', '95')->set('longitude', '76.41');
    $form->call('save')->assertHasErrors(['latitude']);
    $form->set('latitude', '30.97')->call('calculate')->assertSet('distance', '14.25')->call('save')->assertHasNoErrors()->assertRedirect(route('stoppages.index'));
    expect(DB::table('stoppage')->where('stoppage_name', 'Dhoot Adda')->first())->distance_from_academy->toBe('14.25')->village_id->toEqual($this->dhoot);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'origins=30.9%2C76.5') && ! str_contains((string) $r->body(), 'test-key'));
});

it('edits with updatestoppage, switches a stoppage off, and downloads CI3\'s CSV for the user\'s academies', function () {
    stoppageSignIn(['stoppage', 'updatestoppage'], [$this->baru]);

    Livewire::test(StoppageForm::class, ['id' => $this->chowk])->assertSet('villageId', $this->bela)->set('name', 'Bela Bus Stand')->call('save')->assertHasNoErrors();
    Livewire::test(StoppageList::class)->call('toggle', $this->chowk)->assertDispatched('toast', tone: 'success');
    expect(DB::table('stoppage')->where('stoppage_id', $this->chowk)->first())->stoppage_name->toBe('Bela Bus Stand')->status->toEqual(0);

    $csv = $this->get(route('stoppages.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('SRNO,Academy,State,District,Block,Village,Stoppage,Lat/Lang,"Distance from Academy","Added Date"')
        ->toContain('Bela Bus Stand')->toContain('30.95/76.40')->not->toContain('Cheema Gate');
});

it('review 4: limits the road-distance lookups per person, counted before the call', function () {
    $me = stoppageSignIn(['stoppage', 'add_stoppage'], [$this->baru]);
    Http::fake(['*/distancematrix/*' => Http::response(['status' => 'OK', 'rows' => [['elements' => [['status' => 'OK', 'distance' => ['value' => 1000]]]]]])]);
    foreach (range(1, Stoppages::DISTANCE_LIMIT) as $i) {
        RateLimiter::hit('stoppage-distance:'.$me, 3600);
    }

    Livewire::test(StoppageForm::class)->set('academyId', $this->baru)->set('latitude', '30.97')->set('longitude', '76.41')->call('calculate')->assertHasErrors(['distance']);
    Http::assertNothingSent();
});
