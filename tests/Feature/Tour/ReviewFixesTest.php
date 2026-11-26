<?php

use App\Livewire\Tour\TourForm;
use App\Livewire\Tour\TourList;
use App\Livewire\Tour\TourShow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fixes from the final review of Special Tour/Trip. */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 15:00:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->samagam = Legacy::tourType(3, 'SAMAGAM');
    $this->pnb = Legacy::bank('Punjab National Bank');
    $this->tour = Legacy::tour($this->baru, $this->samagam, ['vendor_bank_id' => (string) $this->pnb]);
});
afterEach(fn () => Carbon::setTestNow());

it('refuses emoji in text fields instead of storing ???? (the connection is utf8)', function () {
    tourSignIn(['update_tour'], [$this->baru]);

    Livewire::test(TourForm::class, ['tour' => $this->tour])->set('remarks', 'Samagam 🙏')->call('save')->assertHasErrors('remarks');
    expect(DB::table('tour')->where('tour_id', $this->tour)->value('remarks'))->toBe('Samagam');
});

it('refuses a seat count with a sign', function () {
    tourSignIn(['update_tour'], [$this->baru]);

    Livewire::test(TourForm::class, ['tour' => $this->tour])->set('seatCapacity', '+5')->call('save')->assertHasErrors('seatCapacity');
});

it('saves an edit of a tour whose academy was closed since, keeping that academy', function () {
    tourSignIn(['update_tour'], [$this->baru]);
    DB::table('academy')->where('academy_id', $this->baru)->update(['status' => 0]);

    Livewire::test(TourForm::class, ['tour' => $this->tour])->set('amount', '16000')->call('save')->assertHasNoErrors();
    expect(DB::table('tour')->where('tour_id', $this->tour)->value('amount'))->toBe('16000');
});

it('does not approve a tour that was edited after the approver opened it', function () {
    tourSignIn(['view_tour', 'verify_tour'], [$this->baru]);

    $page = Livewire::test(TourShow::class, ['tour' => $this->tour]);
    DB::table('tour')->where('tour_id', $this->tour)->update(['amount' => '99000']);
    $page->call('approve')->assertDispatched('toast', message: 'This tour was changed after you opened it. Check the new details, then approve.', tone: 'info');

    expect(DB::table('tour')->where('tour_id', $this->tour)->value('approved'))->toBe(0)->and(DB::table('lv_tour_approvals')->count())->toBe(0);
    $page->call('approve')->assertDispatched('toast', message: 'Tour approved.', tone: 'success'); // seen now
});

it('says when the approval was changed in the old system after the last recorded action', function () {
    tourSignIn(['view_tour'], [$this->baru]);
    DB::table('lv_tour_approvals')->insert(['tour_id' => $this->tour, 'approved' => 1, 'staff_id' => 1, 'created_at' => '2026-11-18 09:00:00']);

    Livewire::test(TourShow::class, ['tour' => $this->tour])->assertSee('Waiting for approval')->assertSee('changed in the old system since');
});

it('passes the approval filter to the exports too', function () {
    tourSignIn(['tour'], [$this->baru]);
    Legacy::tour($this->baru, $this->samagam, ['approved' => 1, 'to_tour' => 'Patiala']);

    Livewire::withQueryParams(['approval' => 'approved'])->test(TourList::class)
        ->assertSee(route('tour.export.csv', ['approval' => 'approved']));
    $csv = $this->get(route('tour.export.csv', ['approval' => 'approved']))->streamedContent();
    expect($csv)->toContain('Patiala')->not->toContain('Amritsar');
    $this->get(route('tour.export.report', ['approval' => 'waiting']))->assertSee('Amritsar')->assertDontSee('Patiala')->assertSee('Waiting for approval');
});
