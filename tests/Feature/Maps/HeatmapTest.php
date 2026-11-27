<?php

use App\Livewire\Maps\Heatmap;
use App\Queries\Maps\HeatmapQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Student's Heatmap (CI3 Map::academy_heatmap / academy_heatmap_data / academy_heatmap_students / get_saved_schools). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    Http::fake();
    $this->zone = Legacy::zone('Malwa');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
    DB::table('academy')->where('academy_id', $this->baru)->update(['latitude' => '30.50', 'longitude' => '77.00']);
    $this->other = Legacy::academyNamed('Other Academy', zoneId: Legacy::zone('Doaba'));
    DB::table('academy')->where('academy_id', $this->other)->update(['latitude' => '31.00', 'longitude' => '76.00']);
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => $this->baru]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65BB2222', 'academy_id' => $this->baru]);
    $this->amrit = Legacy::student('Amrit Kaur', 'A-101', $this->baru);
    $busRoute = Legacy::routeApk($this->bus, $this->baru, '2026-06-01');
    $vanRoute = Legacy::routeApk($this->van, $this->baru, '2026-06-01');
    // "Village One" is served by both vehicles: one pin, counts summed. The master stoppage table has its true spot.
    $this->s1 = Legacy::routeStop($busRoute, $this->bus, $this->baru, 'Village One', 30.41, 76.91, [['A-101', $this->amrit, $this->baru, 1], ['A-102', 0, $this->baru, 2]]);
    $this->s2 = Legacy::routeStop($vanRoute, $this->van, $this->baru, ' village one', 30.411, 76.911, [['A-103', 0, $this->baru, 3]]);
    Legacy::routeStop($busRoute, $this->bus, $this->baru, 'Empty Stop', 30.42, 76.92, []);
    Legacy::routeStop($busRoute, $this->bus, $this->baru, 'Far Away', 33.50, 77.00, [['A-104', 0, $this->baru, 4]]); // over 100 km
    Legacy::assignStop($this->bus, $this->baru, 'Village One', 30.4105, 76.9105, 1);
    $otherRoute = Legacy::routeApk(Legacy::vehicle(['academy_id' => $this->other]), $this->other, '2026-06-01');
    Legacy::routeStop($otherRoute, 0, $this->other, 'Other Village', 31.01, 76.01, [['O-1', 0, $this->other, 9]]);
    Legacy::student('Self Rider', 'A-200', $this->baru, ['lattitude' => '30.45', 'longitude' => '76.95', 'father_name' => 'Father Rider', 'mobile_no' => '9811111111']);
    Legacy::student('Other Rider', 'O-200', $this->other, ['lattitude' => '31.05', 'longitude' => '76.05']);
});
afterEach(fn () => Carbon::setTestNow());

it('opens only with academy_heatmap', function () {
    mapsSignIn(['map']);
    $this->get(route('maps.heatmap'))->assertForbidden();

    mapsSignIn(['academy_heatmap'], admin: true);
    $this->get(route('maps.heatmap'))->assertOk()->assertSee('Choose academies or zones');
});

it('merges a stop served by several vehicles into one pin, with summed students, at the master stoppage\'s spot', function () {
    $data = app(HeatmapQuery::class)->data([$this->baru], [], null);

    expect($data['stoppages'])->toHaveCount(1)
        ->and($data['stoppages'][0])->toMatchArray(['stoppage_name' => 'Village One', 'student_count' => 3, 'rc_number' => 'PB65AA1111, PB65BB2222',
            'latitude' => 30.4105, 'longitude' => 76.9105])
        ->and($data['stoppages'][0]['st_rt_ids'])->toBe([$this->s1, $this->s2])
        ->and($data['academies'])->toBe([['academy_id' => $this->baru, 'academy' => 'Baru Sahib', 'latitude' => 30.5, 'longitude' => 77.0, 'student_count' => 3]]);
});

it('takes self-transport students with home coordinates from the chosen academies', function () {
    $data = app(HeatmapQuery::class)->data([$this->baru], [], null);

    expect(array_column($data['self_students'], 'student_name'))->toBe(['Self Rider'])
        ->and($data['self_students'][0]['father_name'])->toBe('Father Rider');
});

it('looks up master stoppages only in the academies shown, not the whole table (performance P8)', function (string $by) {
    DB::flushQueryLog();
    DB::enableQueryLog();
    $data = $by === 'academy' ? app(HeatmapQuery::class)->data([$this->baru], [], null) : app(HeatmapQuery::class)->data([], [$this->zone], null);
    $sql = collect(DB::getQueryLog())->pluck('query')->first(fn ($q) => str_contains($q, 'name_key'));
    DB::disableQueryLog();

    // The master lookup (grouped by name) carries the academy limit inside it, so MySQL groups one academy's stops.
    expect($sql)->toMatch('/from `stoppage` where `status` = \? and `academy_id` in /')
        ->and(collect($data['stoppages'])->firstWhere('stoppage_name', 'Village One')['student_count'])->toBe(3);
})->with(['academy', 'zone']);

it('filters by zone', function () {
    expect(array_column(app(HeatmapQuery::class)->data([], [$this->zone], null)['academies'], 'academy_id'))->toBe([$this->baru]);
});

it('never shows academies the staff member does not hold, whatever is chosen (CI3 showed them all once academies were sent)', function () {
    mapsSignIn(['academy_heatmap'], academies: [$this->baru]);

    Livewire::test(Heatmap::class)
        ->assertViewHas('academyOptions', fn ($o) => array_keys($o) === [$this->baru])
        ->set('academies', [$this->baru, $this->other])
        ->assertViewHas('data', fn ($d) => array_column($d['academies'], 'academy_id') === [$this->baru]
            && array_column($d['self_students'], 'student_name') === ['Self Rider']);
});

it('lists a stop\'s students on request, only for the staff member\'s academies', function () {
    mapsSignIn(['academy_heatmap'], academies: [$this->baru]);

    Livewire::test(Heatmap::class)->set('academies', [$this->baru])
        ->call('showStop', 'Village One|'.$this->baru)
        ->assertViewHas('stopStudents', fn ($s) => array_column($s, 'admission_no') === ['A-101', 'A-102', 'A-103'] && $s[0]['name'] === 'Amrit Kaur')
        ->call('showStop', 'Other Village|'.$this->other)->assertNotFound();
});

it('draws the layers chosen: stops sized by students, academies, heat, boundaries, schools and self-transport students', function () {
    DB::table('nearby_schools')->insert(['school_name' => 'City School', 'latitude' => 30.46, 'longitude' => 76.96, 'affiliated_board' => 'CBSE', 'status' => 1]);
    Legacy::routeStop(Legacy::routeApk($this->bus, $this->baru, '2026-07-01'), $this->bus, $this->baru, 'Village Three', 30.43, 76.99, [['A-105', 0, $this->baru, 5]]);
    mapsSignIn(admin: true);
    $map = fn (array $layers) => Livewire::test(Heatmap::class)->set('academies', [$this->baru])->set('layers', $layers)->viewData('map');

    expect(collect($map(['stops'])['points'])->where('state', 'stop')->count())->toBeGreaterThan(0)
        ->and(collect($map(['academies'])['points'])->pluck('state')->unique()->values()->all())->toBe(['academy'])
        ->and($map(['heat'])['circles'])->not->toBe([])
        ->and(collect($map(['schools'])['points'])->pluck('title')->all())->toBe(['City School'])
        ->and(collect($map(['self'])['points'])->pluck('title')->all())->toBe(['Self Rider']);
});
