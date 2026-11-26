<?php

use App\Queries\Strike\StrikeSettlementQuery;
use App\Services\Strike\StrikeSettlements;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

beforeEach(function () {
    Carbon::setTestNow('2026-11-12 10:30:00'); // 1794459600
    $this->disk = Storage::fake('legacy_uploads');
    $this->service = app(StrikeSettlements::class);
    $this->query = app(StrikeSettlementQuery::class);
    $this->zone = Legacy::zone('Ropar');
    $this->academy = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
});
afterEach(fn () => Carbon::setTestNow());

function strikeRow(int $id): object
{
    return DB::table('strike_settlement')->where('settlement_id', $id)->first();
}

it('records a strike like CI3, storing its document in CI3\'s folder', function () {
    $id = $this->service->create($this->zone, $this->academy, '2026-11-10', "  Drivers stopped work\nat 9 am ", Uploads::pdf('Strike Notice.pdf'), staffId: 221);

    expect(strikeRow($id))->toMatchArray([
        'zone_id' => $this->zone, 'academy_id' => $this->academy, 'incident_date' => '2026-11-10', 'description' => "Drivers stopped work\nat 9 am",
        'document' => '1794459600_StrikeNotice.pdf', 'resolved_status' => 0, 'status' => 1, 'added_date' => '2026-11-12 10:30:00', 'created_by' => 221,
    ]);
    $this->disk->assertExists('strikesettlement/document/1794459600_StrikeNotice.pdf');
});

it('records a strike without a document as NULL, like CI3', function () {
    $id = $this->service->create($this->zone, $this->academy, '2026-11-10', 'x', null, 221);

    expect(strikeRow($id)->document)->toBeNull();
});

it('edits a pending strike, keeping the document unless a new one is given', function () {
    $id = Legacy::strike($this->zone, $this->academy, ['document' => 'old.pdf', 'created_by' => 7]);

    $this->service->update($id, $this->zone, $this->academy, '2026-11-09', 'Updated', null);
    expect(strikeRow($id))->toMatchArray(['description' => 'Updated', 'incident_date' => '2026-11-09', 'document' => 'old.pdf', 'created_by' => 7, 'updated_date' => '2026-11-12 10:30:00']);

    $this->service->update($id, $this->zone, $this->academy, '2026-11-09', 'Updated', Uploads::pdf('new.pdf'));
    expect(strikeRow($id)->document)->toBe('1794459600_new.pdf');
});

it('resolves a pending strike with remarks and a settlement document', function () {
    $id = Legacy::strike($this->zone, $this->academy);

    $this->service->resolve($id, ' Agreed to new duty roster ', Uploads::pdf('Settlement.pdf'), staffId: 221);

    expect(strikeRow($id))->toMatchArray([
        'resolved_status' => 1, 'resolved_remarks' => 'Agreed to new duty roster', 'settlement_document' => '1794459600_Settlement.pdf',
        'resolved_date' => '2026-11-12 10:30:00', 'resolved_by' => 221,
    ]);
    $this->disk->assertExists('strikesettlement/settlement_document/1794459600_Settlement.pdf');
});

it('keeps resolved strikes read-only (S6)', function () {
    $id = Legacy::strike($this->zone, $this->academy, ['resolved_status' => 1]);

    expect(fn () => $this->service->update($id, $this->zone, $this->academy, '2026-11-09', 'x', null))->toThrow(RecordNotFoundException::class);
    expect(fn () => $this->service->resolve($id, 'again', Uploads::pdf(), 221))->toThrow(RecordNotFoundException::class);
    $this->disk->assertDirectoryEmpty('/');
});

it('lists active strikes newest first with zone and academy names, filtered', function () {
    $other = Legacy::zone('Patiala');
    $otherAcademy = Legacy::academyNamed('Cheema', zoneId: $other);
    $old = Legacy::strike($this->zone, $this->academy, ['added_date' => '2026-10-01 09:00:00']);
    $new = Legacy::strike($other, $otherAcademy, ['added_date' => '2026-11-05 09:00:00', 'resolved_status' => 1]);
    Legacy::strike($this->zone, $this->academy, ['status' => 0]);

    $rows = $this->query->listing(null)->get();
    expect($rows->pluck('settlement_id')->map(fn ($id) => (int) $id)->all())->toBe([$new, $old])
        ->and($rows[0]->zone_name)->toBe('Patiala')->and($rows[0]->academy_name)->toBe('Cheema')
        ->and($this->query->listing(null, zoneId: $this->zone)->pluck('settlement_id')->map(fn ($id) => (int) $id)->all())->toBe([$old])
        ->and($this->query->listing(null, academyId: $otherAcademy)->count())->toBe(1)
        ->and($this->query->listing(null, resolved: false)->pluck('settlement_id')->map(fn ($id) => (int) $id)->all())->toBe([$old])
        ->and($this->query->pendingCount(null))->toBe(1);
});

it('offers active zones, and active academies of a zone, by name', function () {
    Legacy::zone('Amritsar');
    Legacy::zone('Closed', status: 0);
    Legacy::academyNamed('Akal Academy', zoneId: $this->zone);
    Legacy::academyNamed('Shut', status: 0, zoneId: $this->zone);

    expect(array_values($this->query->zoneOptions(null)))->toBe(['Amritsar', 'Ropar'])
        ->and(array_values($this->query->academyOptions(null, $this->zone)))->toBe(['Akal Academy', 'Baru Sahib'])
        ->and($this->query->academyOptions(null, 999))->toBe([]);
});

it('finds one strike with the names of who added and resolved it', function () {
    Legacy::role(1, 'admin');
    $adder = Legacy::staff(['first_name' => 'PARGAT', 'last_name' => 'SINGH']);
    $id = Legacy::strike($this->zone, $this->academy, ['created_by' => $adder, 'resolved_by' => $adder, 'resolved_status' => 1]);

    $row = $this->query->find($id, null);
    expect($row->zone_name)->toBe('Ropar')->and($row->added_by_name)->toBe('PARGAT SINGH')->and($row->resolved_by_name)->toBe('PARGAT SINGH')
        ->and($this->query->find(Legacy::strike($this->zone, $this->academy, ['status' => 0]), null))->toBeNull();
});

it('summarises an academy\'s and a zone\'s strike history for the form', function () {
    $other = Legacy::academyNamed('Cheema', zoneId: $this->zone);
    Legacy::strike($this->zone, $this->academy, ['incident_date' => '2026-10-20']);
    Legacy::strike($this->zone, $this->academy, ['incident_date' => '2026-03-02', 'resolved_status' => 1]);
    Legacy::strike($this->zone, $other);
    Legacy::strike($this->zone, $this->academy, ['status' => 0]);

    $academy = $this->query->history(null, academyId: $this->academy);
    $zone = $this->query->history(null, zoneId: $this->zone);

    expect($academy['total'])->toBe(2)->and($academy['pending'])->toBe(1)
        ->and(array_column($academy['recent'], 'incident_date'))->toBe(['2026-10-20', '2026-03-02'])
        ->and($zone['total'])->toBe(3)->and($zone['pending'])->toBe(2);
});
