<?php

use App\Livewire\Tour\TourShow;
use App\Services\Tour\TourApprovals;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** One tour and its approval (CI3 Specialtour::view_tour + verify_tour; decision ST2: approval with a record). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 11:00:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->samagam = Legacy::tourType(3, 'SAMAGAM');
    $this->pnb = Legacy::bank('Punjab National Bank');
    $this->tour = Legacy::tour($this->baru, $this->samagam, ['vendor_bank_id' => (string) $this->pnb, 'from_date' => '08/15/2026', 'to_date' => '08/16/2026',
        'created_by' => Legacy::staff(['first_name' => 'Harpreet', 'last_name' => 'Kaur'])]);
});
afterEach(fn () => Carbon::setTestNow());

it('opens only with view_tour, within the staff member\'s academies, for active tours', function () {
    tourSignIn(['tour'], [$this->baru]);
    $this->get(route('tour.show', $this->tour))->assertForbidden();

    tourSignIn(['view_tour'], [$this->cheema], role: 10);
    $this->get(route('tour.show', $this->tour))->assertNotFound();

    tourSignIn(['view_tour'], [$this->baru], role: 11);
    $this->get(route('tour.show', $this->tour))->assertOk();
    $this->get(route('tour.show', Legacy::tour($this->baru, $this->samagam, ['status' => 0])))->assertNotFound();
});

it('shows the tour, the vendor with the bank\'s name, who entered it and the document', function () {
    tourSignIn(['view_tour'], [$this->baru]);
    Storage::fake('legacy_uploads')->put('tour_document/1788258163.jpg', Uploads::jpegBytes());

    Livewire::test(TourShow::class, ['tour' => $this->tour])
        ->assertSee('Baru Sahib')->assertSee('SAMAGAM')->assertSee('15 Aug 2026')->assertSee('16 Aug 2026')->assertSee('Amritsar')
        ->assertSee('Gill Travels')->assertSee('9876543210')->assertSee('Punjab National Bank')->assertSee('PUNB0123400')->assertSee('₹15,000')
        ->assertSee('Harpreet Kaur')->assertSee(route('tour.document', $this->tour))->assertSee('Waiting for approval');
});

it('lets verify_tour approve after confirming, recording who and when', function () {
    $staff = tourSignIn(['view_tour', 'verify_tour'], [$this->baru]);

    Livewire::test(TourShow::class, ['tour' => $this->tour])
        ->assertSeeHtml('wire:click="approve"')
        ->call('approve')->assertDispatched('toast', message: 'Tour approved.', tone: 'success')
        ->assertSee('Approved')->assertSee('Undo approval');

    expect(DB::table('tour')->where('tour_id', $this->tour)->value('approved'))->toBe(1)
        ->and((array) DB::table('lv_tour_approvals')->first())->toMatchArray(['tour_id' => $this->tour, 'approved' => 1, 'staff_id' => $staff, 'created_at' => '2026-11-19 11:00:00']);
});

it('lets verify_tour undo an approval, also recorded', function () {
    $staff = tourSignIn(['view_tour', 'verify_tour'], [$this->baru]);
    DB::table('tour')->where('tour_id', $this->tour)->update(['approved' => 1]);

    Livewire::test(TourShow::class, ['tour' => $this->tour])
        ->call('undo')->assertDispatched('toast', message: 'Approval undone; the tour can be edited again.', tone: 'success');

    expect(DB::table('tour')->where('tour_id', $this->tour)->value('approved'))->toBe(0)
        ->and(DB::table('lv_tour_approvals')->where('tour_id', $this->tour)->pluck('approved')->all())->toBe([0]);
});

it('says so when the document is missing', function () {
    tourSignIn(['view_tour'], [$this->baru]);
    Storage::fake('legacy_uploads');

    Livewire::test(TourShow::class, ['tour' => $this->tour])->assertDontSee(route('tour.document', $this->tour))->assertSee('1788258163.jpg is missing from the file store');
});

it('shows the approval history newest first', function () {
    tourSignIn(['view_tour'], [$this->baru]);
    $manjit = Legacy::staff(['first_name' => 'Manjit', 'last_name' => 'Singh']);
    DB::table('lv_tour_approvals')->insert([
        ['tour_id' => $this->tour, 'approved' => 1, 'staff_id' => $manjit, 'created_at' => '2026-11-18 09:00:00'],
        ['tour_id' => $this->tour, 'approved' => 0, 'staff_id' => $manjit, 'created_at' => '2026-11-18 10:00:00'],
    ]);

    Livewire::test(TourShow::class, ['tour' => $this->tour])->assertSeeInOrder(['Approval undone', 'Manjit Singh', '18 Nov 2026, 10:00', 'Approved', 'Manjit Singh', '18 Nov 2026, 09:00']);
});

it('does not let others approve or undo, and shows them no buttons', function () {
    tourSignIn(['view_tour', 'update_tour'], [$this->baru]);

    Livewire::test(TourShow::class, ['tour' => $this->tour])->assertDontSeeHtml('wire:click="approve"')->assertSee(route('tour.edit', $this->tour))
        ->call('approve')->assertForbidden();
    expect(DB::table('tour')->where('tour_id', $this->tour)->value('approved'))->toBe(0);
});

it('does not approve twice when someone else approved meanwhile', function () {
    tourSignIn(['view_tour', 'verify_tour'], [$this->baru]);

    $page = Livewire::test(TourShow::class, ['tour' => $this->tour]);
    DB::table('tour')->where('tour_id', $this->tour)->update(['approved' => 1]);
    $page->call('approve')->assertDispatched('toast', message: 'This tour was already approved.', tone: 'info');

    expect(DB::table('lv_tour_approvals')->count())->toBe(0);
});

it('approves in one transaction with the record, and refuses a removed tour', function () {
    $approvals = app(TourApprovals::class);
    $removed = Legacy::tour($this->baru, $this->samagam, ['status' => 0]);

    $approvals->set($this->tour, true, 7);
    expect(fn () => $approvals->set($this->tour, true, 7))->toThrow(RecordNotFoundException::class)
        ->and(fn () => $approvals->set($removed, true, 7))->toThrow(RecordNotFoundException::class)
        ->and(DB::table('lv_tour_approvals')->count())->toBe(1);
});

it('hides the edit link once approved', function () {
    tourSignIn(['view_tour', 'update_tour'], [$this->baru]);
    DB::table('tour')->where('tour_id', $this->tour)->update(['approved' => 1]);

    Livewire::test(TourShow::class, ['tour' => $this->tour])->assertDontSee(route('tour.edit', $this->tour))->assertSee('Approved');
});
