<?php

use App\Livewire\Tour\TourForm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Add / edit a tour (CI3 Specialtour::add_tour + save_tour + update_tour; decisions ST3, ST4, ST5, ST6, ST10, ST11). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 10:30:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->samagam = Legacy::tourType(3, 'SAMAGAM');
    $this->pnb = Legacy::bank('Punjab National Bank');
});
afterEach(fn () => Carbon::setTestNow());

function tourFormFill($component, array $values = [])
{
    $values += [
        'academyId' => test()->baru, 'fromDate' => '2026-11-25', 'toDate' => '2026-11-26', 'typeId' => test()->samagam,
        'vehicleNo' => 'PB65AA1111', 'fromTour' => 'Baru Sahib', 'toTour' => 'Amritsar', 'distance' => '320', 'seatCapacity' => '32',
        'vendor' => 'Gill Travels', 'vendorContact' => '9876543210', 'vendorBankId' => test()->pnb, 'vendorAccount' => '123456789012',
        'vendorIfsc' => 'punb0123400', 'vendorBranch' => 'Rajgarh', 'amount' => '15000.50', 'remarks' => 'Samagam at Amritsar',
    ];
    foreach ($values as $property => $value) {
        $component->set($property, $value);
    }

    return $component;
}

it('needs add_tour to add and update_tour to edit', function () {
    tourSignIn(['tour'], [$this->baru]);
    $tour = Legacy::tour($this->baru, $this->samagam);

    $this->get(route('tour.create'))->assertForbidden();
    $this->get(route('tour.edit', $tour))->assertForbidden();

    tourSignIn(['tour', 'add_tour'], [$this->baru], role: 10);
    $this->get(route('tour.create'))->assertOk()->assertSee('Add a tour');
    $this->get(route('tour.edit', $tour))->assertForbidden();
});

it('saves a new tour as CI3 writes it: dates as mm/dd/yyyy, the creator, today, waiting for approval', function () {
    $staff = tourSignIn(['tour', 'add_tour'], [$this->baru]);

    tourFormFill(Livewire::test(TourForm::class))->set('document', Uploads::pdf('bill.pdf'))
        ->call('save')->assertHasNoErrors()->assertRedirect(route('tour.index'));

    expect((array) DB::table('tour')->first())->toMatchArray([
        'academy_id' => $this->baru, 'from_date' => '11/25/2026', 'to_date' => '11/26/2026', 'type_id' => $this->samagam,
        'from_tour' => 'Baru Sahib', 'to_tour' => 'Amritsar', 'distance' => '320', 'vehicle_no' => 'PB65AA1111', 'seat_capacity' => '32',
        'vendor' => 'Gill Travels', 'vendor_contact' => '9876543210', 'vendor_bank_id' => (string) $this->pnb, 'vendor_account' => '123456789012',
        'vendor_ifsc' => 'PUNB0123400', 'vendor_branch' => 'Rajgarh', 'amount' => '15000.50', 'remarks' => 'Samagam at Amritsar',
        'tour_document' => '1795064400.pdf', 'created_by' => $staff, 'added_date' => '2026-11-19', 'status' => 1, 'approved' => 0,
    ])->and(session('toast'))->toMatchArray(['message' => 'Record saved successfully']);
    $this->disk->assertExists('tour_document/1795064400.pdf');
});

it('needs a document when adding, and takes only JPG, PNG or PDF', function () {
    tourSignIn(['tour', 'add_tour'], [$this->baru]);

    tourFormFill(Livewire::test(TourForm::class))->call('save')->assertHasErrors(['document' => 'required']);
    tourFormFill(Livewire::test(TourForm::class))->set('document', Uploads::xlsx('bill.xlsx'))->call('save')->assertHasErrors('document');
    tourFormFill(Livewire::test(TourForm::class))->set('document', Uploads::file('bill.jpg', Uploads::jpegBytes()))->call('save')->assertHasNoErrors();
});

it('checks the vendor details: 10-digit mobile, IFSC, numeric amount and distance, a bank from the Banks list', function (string $field, string $value) {
    tourSignIn(['tour', 'add_tour'], [$this->baru]);

    tourFormFill(Livewire::test(TourForm::class), [$field => $value])->set('document', Uploads::pdf())->call('save')->assertHasErrors($field);
    expect(DB::table('tour')->count())->toBe(0);
})->with([
    'mobile NA' => ['vendorContact', 'NA'],
    'mobile short' => ['vendorContact', '98765'],
    'mobile 11 digits' => ['vendorContact', '987654321012'],
    'IFSC NA' => ['vendorIfsc', 'NA'],
    'IFSC wrong 5th letter' => ['vendorIfsc', 'PUNB1123400'],
    'amount text' => ['amount', 'fifteen thousand'],
    'amount negative' => ['amount', '-5'],
    'amount 3 decimals' => ['amount', '10.555'],
    'distance text' => ['distance', '10 km'],
    'distance zero' => ['distance', '0'],
    'seats zero' => ['seatCapacity', '0'],
    'seats text' => ['seatCapacity', 'bus'],
    'remarks too long' => ['remarks', str_repeat('x', 112)],
]);

it('refuses a bank not in the Banks list, an inactive type, an academy that is not the staff member\'s, and a to date before the from date', function () {
    tourSignIn(['tour', 'add_tour'], [$this->baru]);
    $oldType = Legacy::tourType(11, 'Old', status: 0);

    tourFormFill(Livewire::test(TourForm::class), ['vendorBankId' => 999])->call('save')->assertHasErrors('vendorBankId');
    tourFormFill(Livewire::test(TourForm::class), ['typeId' => $oldType])->call('save')->assertHasErrors('typeId');
    tourFormFill(Livewire::test(TourForm::class), ['academyId' => $this->cheema])->call('save')->assertHasErrors('academyId');
    tourFormFill(Livewire::test(TourForm::class), ['toDate' => '2026-11-24'])->call('save')->assertHasErrors('toDate');
});

it('offers only the staff member\'s academies', function () {
    tourSignIn(['add_tour'], [$this->baru]);

    Livewire::test(TourForm::class)->assertViewHas('academies', [$this->baru => 'Baru Sahib']);
});

it('opens an edit with the stored values, dates and bank included (CI3 lost the bank)', function () {
    tourSignIn(['update_tour'], [$this->baru]);
    $tour = Legacy::tour($this->baru, $this->samagam, ['from_date' => '08/15/2026', 'to_date' => '08/16/2026', 'vendor_bank_id' => (string) $this->pnb]);

    Livewire::test(TourForm::class, ['tour' => $tour])
        ->assertSet('fromDate', '2026-08-15')->assertSet('toDate', '2026-08-16')->assertSet('vendorBankId', $this->pnb)
        ->assertSet('vendorIfsc', 'PUNB0123400')->assertSet('currentDocument', '1788258163.jpg')->assertSee('Edit tour');
});

it('saves an edit with its dates, keeps the creator, the bank and the document, and sets the update date', function () {
    tourSignIn(['update_tour'], [$this->baru]);
    $creator = Legacy::staff(['first_name' => 'Creator']);
    $tour = Legacy::tour($this->baru, $this->samagam, ['created_by' => $creator, 'vendor_bank_id' => (string) $this->pnb]);

    Livewire::test(TourForm::class, ['tour' => $tour])->set('fromDate', '2026-09-12')->set('toDate', '2026-09-13')->set('amount', '16000')
        ->call('save')->assertHasNoErrors()->assertRedirect(route('tour.index'));

    expect((array) DB::table('tour')->where('tour_id', $tour)->first())->toMatchArray([
        'from_date' => '09/12/2026', 'to_date' => '09/13/2026', 'amount' => '16000', 'created_by' => $creator,
        'vendor_bank_id' => (string) $this->pnb, 'tour_document' => '1788258163.jpg', 'updated_date' => '2026-11-19', 'added_date' => '2026-09-01',
    ])->and(session('toast'))->toMatchArray(['message' => 'Record updated successfully']);
});

it('replaces the document on edit and keeps the old file', function () {
    tourSignIn(['update_tour'], [$this->baru]);
    $this->disk->put('tour_document/1788258163.jpg', Uploads::jpegBytes());
    $tour = Legacy::tour($this->baru, $this->samagam, ['vendor_bank_id' => (string) $this->pnb]);

    Livewire::test(TourForm::class, ['tour' => $tour])->set('document', Uploads::pdf('new.pdf'))->call('save')->assertHasNoErrors();

    expect(DB::table('tour')->where('tour_id', $tour)->value('tour_document'))->toBe('1795064400.pdf');
    $this->disk->assertExists('tour_document/1788258163.jpg');
});

it('asks for valid vendor details when an old tour with NA values is edited', function () {
    tourSignIn(['update_tour'], [$this->baru]);
    $tour = Legacy::tour($this->baru, $this->samagam, ['vendor_contact' => 'NA ', 'vendor_ifsc' => 'NA', 'vendor_bank_id' => '']);

    Livewire::test(TourForm::class, ['tour' => $tour])->assertSet('vendorContact', 'NA')
        ->call('save')->assertHasErrors(['vendorContact', 'vendorIfsc', 'vendorBankId']);
});

it('does not open a tour of another academy, a removed tour or an approved tour for editing', function () {
    tourSignIn(['update_tour'], [$this->baru]);
    $theirs = Legacy::tour($this->cheema, $this->samagam);
    $removed = Legacy::tour($this->baru, $this->samagam, ['status' => 0]);
    $approved = Legacy::tour($this->baru, $this->samagam, ['approved' => 1]);

    $this->get(route('tour.edit', $theirs))->assertNotFound();
    $this->get(route('tour.edit', $removed))->assertNotFound();
    $this->get(route('tour.edit', $approved))->assertRedirect(route('tour.show', $approved));
});

it('does not save an edit when the tour was approved meanwhile', function () {
    tourSignIn(['update_tour'], [$this->baru]);
    $tour = Legacy::tour($this->baru, $this->samagam, ['vendor_bank_id' => (string) $this->pnb]);

    $form = Livewire::test(TourForm::class, ['tour' => $tour])->set('amount', '99999');
    DB::table('tour')->where('tour_id', $tour)->update(['approved' => 1]);
    $form->call('save')->assertRedirect(route('tour.show', $tour));

    expect(DB::table('tour')->where('tour_id', $tour)->value('amount'))->toBe('15000')
        ->and(session('toast'))->toMatchArray(['message' => 'This tour was approved meanwhile; it can no longer be edited.']);
});

it('shows the academy\'s tours this year and warns about a possible duplicate in the side panel', function () {
    tourSignIn(['add_tour'], [$this->baru]);
    $dup = Legacy::tour($this->baru, $this->samagam, ['vehicle_no' => 'PB 65 AA 1111', 'from_date' => '11/25/2026', 'added_date' => '2026-11-02', 'distance' => '100', 'amount' => '2000']);

    tourFormFill(Livewire::test(TourForm::class))
        ->assertViewHas('summary', fn ($s) => $s['tours'] === 1 && $s['km'] === 100.0)
        ->assertViewHas('duplicates', fn ($d) => array_column($d, 'tour_id') === [$dup])
        ->assertSee('Possible duplicate');
});
