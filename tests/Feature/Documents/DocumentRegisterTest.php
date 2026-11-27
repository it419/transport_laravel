<?php

use App\Queries\Documents\DocumentQuery;
use App\Services\Documents\DocumentRegister;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    Storage::fake('legacy_uploads');
    Legacy::vehicleCategory(9, 'School Bus');
    $this->academy = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'vehicle_sub_type' => 9, 'academy_id' => $this->academy, 'permit_valid_upto' => '2026-10-01', 'fit_up_to' => '2027-05-01']);
    $this->row = Legacy::documentRow($this->bus, 9, ['rc_document' => 'At Office', 'permit_document' => 'Photocopy', 'fitness_document' => 'Not Applicable1']);
    $this->fresh = Legacy::vehicle(['rc_number' => 'PB65BUS002', 'vehicle_sub_type' => 9, 'academy_id' => $this->academy]);
    Legacy::vehicle(['rc_number' => 'PB65OFF003', 'vehicle_sub_type' => 9, 'status' => 0]);
    $this->query = app(DocumentQuery::class);
    $this->register = app(DocumentRegister::class);
    $this->loaded = fn () => collect($this->query->vehiclesForCategory(9))->mapWithKeys(fn ($v) => [$v->vehicle_id => ['rc' => $v->rc, 'permit' => $v->permit, 'fitness' => $v->fitness]])->all();
});
afterEach(fn () => Carbon::setTestNow());

it('lists a category\'s active vehicles with their papers and flags papers held after their expiry (DM6)', function () {
    $rows = collect($this->query->vehiclesForCategory(9))->keyBy('rc_number');

    expect($rows->keys()->all())->toBe(['PB65BUS001', 'PB65BUS002'])
        ->and($rows['PB65BUS001'])->toMatchArray(['row_id' => $this->row, 'rc' => 'At Office', 'permit' => 'Photocopy', 'fitness' => 'Not Applicable1', 'academy' => 'Baru Sahib'])
        ->and($rows['PB65BUS001']->expiry)->toBe(['permit' => '2026-10-01'])
        ->and($rows['PB65BUS002']->row_id)->toBeNull()
        ->and(DocumentQuery::statusLabel('Photocopy'))->toBe('Lost, photocopy available')
        ->and(DocumentQuery::statusLabel('Not Applicable1'))->toBe('Not applicable') // what CI3's fitness select posts
        ->and(DocumentQuery::statusLabel(''))->toBe('Not set');
});

it('uses one row per vehicle everywhere: its category\'s newest, else its newest (DM3)', function () {
    $older = Legacy::documentRow($this->fresh, 5, ['rc_document' => 'Lost']);
    $newer = Legacy::documentRow($this->fresh, 2, ['rc_document' => 'Photocopy']);

    expect(collect($this->query->vehiclesForCategory(9))->firstWhere('vehicle_id', $this->fresh))->toMatchArray(['row_id' => $newer, 'rc' => 'Photocopy', 'rows' => 2])
        ->and($this->query->currentRow($this->fresh)->id)->toBe($newer);

    $own = Legacy::documentRow($this->fresh, 9, ['rc_document' => 'At Office']);
    expect(collect($this->query->vehiclesForCategory(9))->firstWhere('vehicle_id', $this->fresh)->rc)->toBe('At Office')
        ->and($this->query->currentRow($this->fresh)->id)->toBe($own);
});

it('picks the same rows for many vehicles at once as for one (DM3), in two queries (performance P10)', function () {
    Legacy::documentRow($this->fresh, 5, ['rc_document' => 'Lost']);
    $newer = Legacy::documentRow($this->fresh, 2, ['rc_document' => 'Photocopy']);
    $none = Legacy::vehicle(['rc_number' => 'PB65NONE01', 'vehicle_sub_type' => 9]);

    DB::enableQueryLog();
    $rows = $this->query->currentRows([$this->bus, $this->fresh, $none]);
    expect(DB::getQueryLog())->toHaveCount(2);
    DB::disableQueryLog();

    expect($rows[$this->bus]->id)->toBe($this->row)->and($rows[$this->fresh]->id)->toBe($newer)
        ->and($rows)->not->toHaveKey($none)
        ->and($this->query->currentRows([]))->toBe([]);
});

it('lists papers out with the same number of queries however many vehicles have them (performance P10)', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->query->issuedOut();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    foreach (range(1, 2) as $i) {
        Legacy::documentRow(Legacy::vehicle(['rc_number' => 'PB65OUT00'.$i, 'vehicle_sub_type' => 9]), 9, ['rc_document' => 'Issued']);
    }
    $few = $count();
    foreach (range(3, 12) as $i) {
        Legacy::documentRow(Legacy::vehicle(['rc_number' => 'PB65OUT0'.$i, 'vehicle_sub_type' => 9]), 9, ['rc_document' => 'Issued']);
    }

    expect($count())->toBe($few)->and(count($this->query->issuedOut()))->toBe(12);
});

it('saves only the papers changed since the page loaded, keeps old values, adds rows with new ids and skips empty ones', function () {
    $loaded = ($this->loaded)();
    DB::table('document_type')->where('id', $this->row)->update(['permit_document' => 'Lost']); // someone else, meanwhile

    $written = $this->register->save(9, [
        $this->bus => ['rc' => 'Issued', 'permit' => 'Photocopy', 'fitness' => 'Not Applicable1'],
        $this->fresh => ['rc' => '', 'permit' => '', 'fitness' => ''],
    ], $loaded, 42);

    expect($written)->toBe(1)
        ->and(DB::table('document_type')->where('id', $this->row)->first())->toMatchArray(['rc_document' => 'Issued', 'permit_document' => 'Lost', 'fitness_document' => 'Not Applicable1', 'created_by' => 42, 'added_date' => '2026-11-14'])
        ->and(DB::table('document_type')->where('vehicle_id', $this->fresh)->exists())->toBeFalse();

    $this->register->save(9, [$this->fresh => ['rc' => 'At Office', 'permit' => 'Not Applicable', 'fitness' => 'ExpiredOG']], ($this->loaded)(), 42);
    expect(DB::table('document_type')->where('vehicle_id', $this->fresh)->first())->toMatchArray(['id' => $this->row + 1, 'academy_id' => $this->academy, 'vehicle_sub_type' => 9, 'rc_document' => 'At Office', 'fitness_document' => 'ExpiredOG']);
});

it('checks every row before writing any (nothing half-saved), and refuses non-text values', function () {
    $other = Legacy::vehicle(['rc_number' => 'PB65CAR004', 'vehicle_sub_type' => 5]);

    expect(fn () => $this->register->save(9, [
        $this->bus => ['rc' => 'Lost'],
        $this->fresh => ['rc' => 'In my pocket'],
    ], ($this->loaded)(), 1))->toThrow(ValidationException::class)
        ->and(DB::table('document_type')->where('id', $this->row)->value('rc_document'))->toBe('At Office')
        ->and(fn () => $this->register->save(9, [$this->bus => ['rc' => ['Lost']]], ($this->loaded)(), 1))->toThrow(ValidationException::class)
        ->and($this->register->save(9, [$other => ['rc' => 'Lost']], ($this->loaded)(), 1))->toBe(0)
        ->and(DB::table('document_type')->where('vehicle_id', $other)->exists())->toBeFalse();
});

it('issues papers: they become Issued, CI3\'s issue record is written, the history keeps every issue (DM4)', function () {
    $issueId = $this->register->issue($this->bus, ['rc', 'permit'], ' Gurpreet Singh ', '9876500000', '2026-11-10', 'RTO renewal', Uploads::pdf('receipt.pdf'), 42);

    $row = DB::table('document_type')->where('id', $this->row)->first();
    expect($row)->toMatchArray(['rc_document' => 'Issued', 'permit_document' => 'Issued', 'fitness_document' => 'Not Applicable1', 'issued_name' => 'Gurpreet Singh', 'issued_date' => '2026-11-10'])
        ->and(Storage::disk('legacy_uploads')->exists('document/'.$row->issued_file))->toBeTrue()
        ->and($this->query->issue($issueId))->toMatchArray(['papers' => ['rc', 'permit'], 'issued_to' => 'Gurpreet Singh', 'issued_mobile' => '9876500000', 'purpose' => 'RTO renewal', 'issued_by' => 42, 'returned_on' => null])
        ->and(fn () => $this->register->issue($this->bus, ['rc'], 'Someone', null, '2026-11-11', null, null, 42))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toBe(['issuePapers' => ['RC is already out. Mark it returned first.']]));

    $entries = $this->query->issuedOut();
    expect($entries)->toHaveCount(1)->and($entries[0])->toMatchArray(['key' => 'i'.$issueId, 'papers' => ['rc', 'permit']]);
});

it('deletes the uploaded receipt when the issue is refused', function () {
    $this->register->issue($this->bus, ['rc'], 'First', null, '2026-11-10', null, null, 42);

    expect(fn () => $this->register->issue($this->bus, ['rc'], 'Second', null, '2026-11-11', null, Uploads::pdf('receipt.pdf'), 42))->toThrow(ValidationException::class)
        ->and(Storage::disk('legacy_uploads')->allFiles('document'))->toBe([]);
});

it('lists two open issues of one vehicle separately, each returnable', function () {
    $first = $this->register->issue($this->bus, ['rc'], 'First', null, '2026-11-10', null, null, 42);
    $second = $this->register->issue($this->bus, ['permit'], 'Second', null, '2026-11-11', null, null, 42);

    expect(array_column($this->query->issuedOut(), 'key'))->toBe(['i'.$first, 'i'.$second]);

    $this->register->markReturned($first, '2026-11-12', 43);
    expect(DB::table('document_type')->where('id', $this->row)->first())->toMatchArray(['rc_document' => 'At Office', 'permit_document' => 'Issued'])
        ->and(array_column($this->query->issuedOut(), 'key'))->toBe(['i'.$second]);
});

it('marks papers returned: the issue closes and papers still Issued go back to At Office; not before the issue date', function () {
    $issueId = $this->register->issue($this->bus, ['rc', 'permit'], 'Gurpreet Singh', null, '2026-11-10', null, null, 42);

    expect(fn () => $this->register->markReturned($issueId, '2026-11-01', 43))->toThrow(ValidationException::class);
    $this->register->markReturned($issueId, '2026-11-14', 43);

    expect(DB::table('document_type')->where('id', $this->row)->first())->toMatchArray(['rc_document' => 'At Office', 'permit_document' => 'At Office'])
        ->and($this->query->issue($issueId))->toMatchArray(['returned_on' => '2026-11-14', 'returned_by' => 43])
        ->and(fn () => $this->register->markReturned($issueId, '2026-11-14', 43))->toThrow(RecordNotFoundException::class)
        ->and($this->query->issuedOut())->toBe([]);
});

it('closes an open issue when its papers get another status on the documents page, so they can be issued again', function () {
    $issueId = $this->register->issue($this->bus, ['rc', 'permit'], 'Gurpreet Singh', null, '2026-11-10', null, null, 42);

    $this->register->save(9, [$this->bus => ['rc' => 'At Office']], ($this->loaded)(), 43); // the paper came back, set on the page
    expect($this->query->issue($issueId))->toMatchArray(['papers' => ['permit'], 'returned_on' => null]);

    DB::table('document_type')->where('id', $this->row)->update(['permit_document' => 'Lost']); // in CI3
    expect($this->query->issuedOut())->toBe([]) // hidden at once, without writing anything
        ->and($this->query->issue($issueId)->returned_on)->toBeNull();

    $again = $this->register->issue($this->bus, ['rc'], 'Harjit', null, '2026-11-14', null, null, 42); // the next write closes it
    expect($this->query->issue($issueId))->toMatchArray(['returned_on' => '2026-11-14', 'returned_by' => null, 'note' => 'Closed: the papers were given another status on the documents page.'])
        ->and($this->query->issue($again)->returned_on)->toBeNull();
});

it('returns papers issued in the old system with what CI3 kept, never invented, and refuses issuing them again first', function () {
    DB::table('document_type')->where('id', $this->row)->update(['fitness_document' => 'Issued', 'issued_name' => 'Old driver', 'issued_date' => null]);

    $entry = $this->query->issuedOut()[0];
    expect($entry)->toMatchArray(['key' => 'v'.$this->bus, 'papers' => ['fitness'], 'issue' => null])
        ->and(fn () => $this->register->issue($this->bus, ['fitness'], 'Someone', null, '2026-11-14', null, null, 42))->toThrow(ValidationException::class);

    $this->register->returnUntracked($this->bus, '2026-11-14', 43);

    expect(DB::table('document_type')->where('id', $this->row)->value('fitness_document'))->toBe('At Office')
        ->and($this->query->history($this->bus)[0])->toMatchArray(['issued_to' => 'Old driver', 'issued_on' => null, 'issued_by' => null, 'returned_on' => '2026-11-14', 'papers' => ['fitness']])
        ->and(fn () => $this->register->returnUntracked($this->bus, '2026-11-14', 43))->toThrow(RecordNotFoundException::class);
});

it('refuses an old-system return dated before its issue date', function () {
    DB::table('document_type')->where('id', $this->row)->update(['rc_document' => 'Issued', 'issued_date' => '2026-11-10']);

    expect(fn () => $this->register->returnUntracked($this->bus, '2026-01-01', 43))->toThrow(ValidationException::class)
        ->and(DB::table('document_type')->where('id', $this->row)->value('rc_document'))->toBe('Issued');
});

it('gives a vehicle with no row one when its papers are issued', function () {
    $this->register->issue($this->fresh, ['rc'], 'Harjit', null, '2026-11-12', null, null, 42);

    expect(DB::table('document_type')->where('vehicle_id', $this->fresh)->first())->toMatchArray(['rc_document' => 'Issued', 'issued_name' => 'Harjit', 'academy_id' => $this->academy]);
});

it('keeps an old-system issue\'s details in the history when another paper of the vehicle is issued', function () {
    DB::table('document_type')->where('id', $this->row)->update(['fitness_document' => 'Issued', 'issued_name' => 'Old driver', 'issued_date' => '2025-12-01', 'issued_file' => 'old.pdf']);

    $rc = $this->register->issue($this->bus, ['rc'], 'Harjit', null, '2026-11-14', null, null, 42);

    $entries = collect($this->query->issuedOut())->keyBy(fn ($e) => implode(',', $e->papers));
    expect(DB::table('document_type')->where('id', $this->row)->value('issued_name'))->toBe('Harjit') // CI3 shows the latest
        ->and($entries['rc']->issue->id)->toBe($rc)
        ->and($entries['fitness']->issue)->toMatchArray(['issued_to' => 'Old driver', 'issued_on' => '2025-12-01', 'file' => 'old.pdf', 'issued_by' => null]);

    $this->register->markReturned($entries['fitness']->issue->id, '2026-11-14', 43);
    expect(DB::table('document_type')->where('id', $this->row)->first())->toMatchArray(['fitness_document' => 'At Office', 'rc_document' => 'Issued']);
});
