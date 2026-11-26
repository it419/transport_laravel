<?php

use App\Livewire\Tour\TourForm;
use App\Livewire\Tour\TourShow;
use App\Queries\Tour\TourQuery;
use App\Services\Tour\Tours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Special Tour/Trip against bad input, old half-entries, double submits and failed writes. */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 16:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->samagam = Legacy::tourType(3, 'SAMAGAM');
    $this->pnb = Legacy::bank('Punjab National Bank');
    $this->tour = Legacy::tour($this->baru, $this->samagam, ['vendor_bank_id' => (string) $this->pnb]);
});
afterEach(fn () => Carbon::setTestNow());

it('answers malformed list and export addresses without an error', function (string $query) {
    tourSignIn(admin: true);

    $this->get('/special-tours?'.$query)->assertOk();
    $this->get('/special-tours/export.csv?'.$query)->assertOk();
    $this->get('/special-tours/report?'.$query)->assertOk();
})->with([
    'text numbers' => ['year=abc&month=x&academy=foo&page=zz'],
    'arrays' => ['approval[]=x&academy[]=1&year[]=2026&month[]=1'],
    'out of range' => ['year=99999999999&month=0&academy=-5&page=-1'],
    'huge page' => ['page=999999'],
]);

it('reads CI3 dates written with a 2-digit year', function () {
    tourSignIn(['update_tour'], [$this->baru]);
    DB::table('tour')->where('tour_id', $this->tour)->update(['from_date' => '05/14/25', 'to_date' => '05/15/25']);

    expect(TourQuery::tourDate('05/14/25'))->toBe('14 May 2025');
    Livewire::test(TourForm::class, ['tour' => $this->tour])->assertSet('fromDate', '2025-05-14')->assertSet('toDate', '2025-05-15');
});

it('shows an old tour saved without its document as having none, and asks for one when it is edited', function () {
    tourSignIn(['view_tour', 'update_tour'], [$this->baru]);
    DB::table('tour')->where('tour_id', $this->tour)->update(['tour_document' => '0']); // CI3 stored false when the upload failed

    Livewire::test(TourShow::class, ['tour' => $this->tour])->assertSee('No document was uploaded')->assertDontSee('0 is missing');
    Livewire::test(TourForm::class, ['tour' => $this->tour])->assertSet('currentDocument', null)
        ->call('save')->assertHasErrors(['document' => 'required']);
});

it('saves a tour only once when Save is pressed twice', function () {
    tourSignIn(['add_tour'], [$this->baru]);

    $form = Livewire::test(TourForm::class)->set('academyId', $this->baru)->set('fromDate', '2026-11-25')->set('toDate', '2026-11-25')->set('typeId', $this->samagam)
        ->set('vehicleNo', 'PB65AA1111')->set('fromTour', 'A')->set('toTour', 'B')->set('distance', '10')->set('seatCapacity', '10')->set('vendor', 'V')
        ->set('vendorContact', '9876543210')->set('vendorBankId', $this->pnb)->set('vendorAccount', '1')->set('vendorIfsc', 'PUNB0123400')->set('vendorBranch', 'X')
        ->set('amount', '1')->set('remarks', 'R')->set('document', Uploads::pdf());
    $form->call('save');
    $form->call('save');

    expect(DB::table('tour')->where('status', 1)->count())->toBe(2); // the fixture tour and one new tour
});

it('leaves no file behind when the new tour cannot be written', function () {
    $tours = app(Tours::class);
    $fields = ['academy_id' => $this->baru, 'from_date' => '2026-11-25', 'to_date' => '2026-11-25', 'type_id' => $this->samagam, 'from_tour' => 'A', 'to_tour' => 'B',
        'distance' => '10', 'vehicle_no' => 'X', 'seat_capacity' => '1', 'vendor' => 'V', 'vendor_contact' => '9876543210', 'vendor_bank_id' => $this->pnb,
        'vendor_account' => '1', 'vendor_ifsc' => 'PUNB0123400', 'vendor_branch' => 'X', 'amount' => '1', 'remarks' => 'R'];
    DB::listen(function ($query) {
        if (str_starts_with($query->sql, 'insert into `tour`')) {
            throw new RuntimeException('database down');
        }
    });

    expect(fn () => $tours->create($fields, Uploads::pdf(), 1))->toThrow(RuntimeException::class)
        ->and($this->disk->allFiles('tour_document'))->toBe([]);
});

it('leaves no new file behind when an edit cannot be written', function () {
    $fields = (array) DB::table('tour')->where('tour_id', $this->tour)->first(['academy_id', 'type_id', 'from_tour', 'to_tour', 'distance', 'vehicle_no', 'seat_capacity', 'vendor',
        'vendor_contact', 'vendor_bank_id', 'vendor_account', 'vendor_ifsc', 'vendor_branch', 'amount', 'remarks']) + ['from_date' => '2026-11-25', 'to_date' => '2026-11-25'];
    DB::listen(function ($query) {
        if (str_starts_with($query->sql, 'update `tour`')) {
            throw new RuntimeException('database down');
        }
    });

    expect(fn () => app(Tours::class)->update($this->tour, $fields, Uploads::pdf()))->toThrow(RuntimeException::class)
        ->and($this->disk->allFiles('tour_document'))->toBe([]);
});

it('shows a staff member with no academies no tours, not even ones saved without an academy', function () {
    Legacy::tourType(1, 'Tour');
    Legacy::tour(0, 1, ['vendor' => 'No academy']);

    expect(app(TourQuery::class)->listing([], null, null, null, '')->count())->toBe(0);
});
