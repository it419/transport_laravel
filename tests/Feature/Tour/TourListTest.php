<?php

use App\Livewire\Tour\TourList;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Tour Listing (CI3 Specialtour::tour + tour_listing + change_status). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 10:00:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->samagam = Legacy::tourType(3, 'SAMAGAM');
    $this->mine = Legacy::tour($this->baru, $this->samagam, ['to_tour' => 'Amritsar', 'vendor' => 'Gill Travels']);
    $this->theirs = Legacy::tour($this->cheema, $this->samagam, ['to_tour' => 'Delhi', 'vendor' => 'Other Travels']);
});
afterEach(fn () => Carbon::setTestNow());

it('opens only with the Tour Listing permission', function () {
    tourSignIn(['add_tour'], [$this->baru]);
    $this->get(route('tour.index'))->assertForbidden();

    tourSignIn(['tour'], [$this->baru], role: 10);
    $this->get(route('tour.index'))->assertOk()->assertSee('Special tours');
});

it('shows only the staff member\'s academies, in the rows and in the academy filter', function () {
    tourSignIn(['tour'], [$this->baru]);

    Livewire::test(TourList::class)
        ->assertSee('Amritsar')->assertSee('Gill Travels')->assertDontSee('Other Travels')
        ->assertViewHas('academies', [$this->baru => 'Baru Sahib']);
});

it('shows every academy to an admin and filters by academy, month entered and approval through the address', function () {
    tourSignIn(admin: true);
    $september = Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-09-15', 'to_tour' => 'Patiala']);
    DB::table('tour')->where('tour_id', $this->mine)->update(['added_date' => '2026-10-02', 'approved' => 1]);

    Livewire::test(TourList::class)->assertSee('Amritsar')->assertSee('Delhi')->assertSee('Patiala');
    Livewire::withQueryParams(['academy' => $this->cheema])->test(TourList::class)->assertSee('Delhi')->assertDontSee('Amritsar');
    Livewire::withQueryParams(['year' => 2026, 'month' => 9])->test(TourList::class)->assertSee('Patiala')->assertDontSee('Amritsar');
    Livewire::withQueryParams(['approval' => 'approved'])->test(TourList::class)->assertSee('Amritsar')->assertDontSee('Patiala');
    Livewire::test(TourList::class)->set('approval', 'waiting')->assertDontSee('Amritsar')->assertSee('Patiala');
});

it('ignores an academy outside the staff member\'s and unknown filter values', function () {
    tourSignIn(['tour'], [$this->baru]);

    Livewire::withQueryParams(['academy' => $this->cheema, 'month' => 13, 'approval' => 'bogus'])->test(TourList::class)
        ->assertDontSee('Delhi')->assertSee('Amritsar');
});

it('links view, edit and remove by permission; approved tours cannot be edited or removed', function () {
    tourSignIn(['tour', 'view_tour', 'update_tour'], [$this->baru]);
    $approved = Legacy::tour($this->baru, $this->samagam, ['approved' => 1]);

    Livewire::test(TourList::class)
        ->assertSee(route('tour.show', $this->mine))->assertSee(route('tour.edit', $this->mine))
        ->assertSee(route('tour.show', $approved))->assertDontSee(route('tour.edit', $approved))
        ->assertDontSeeHtml('wire:click="confirmRemove');
});

it('lets an admin remove a tour waiting for approval, as CI3 (status 0), after confirming', function () {
    tourSignIn(admin: true);
    $approved = Legacy::tour($this->baru, $this->samagam, ['approved' => 1]);

    Livewire::test(TourList::class)
        ->call('confirmRemove', $this->mine)->assertSet('removingId', $this->mine)
        ->call('remove')->assertDispatched('toast', message: 'Tour removed.', tone: 'success');
    expect(DB::table('tour')->where('tour_id', $this->mine)->value('status'))->toBe(0);

    Livewire::test(TourList::class)->call('confirmRemove', $approved)->assertSet('removingId', null)
        ->assertDispatched('toast', message: 'Approved tours cannot be removed.', tone: 'info');
    expect(DB::table('tour')->where('tour_id', $approved)->value('status'))->toBe(1);
});

it('refuses removal without delete_tour or outside the staff member\'s academies', function () {
    tourSignIn(['tour'], [$this->baru]);
    Livewire::test(TourList::class)->call('confirmRemove', $this->mine)->assertForbidden();

    tourSignIn(['tour', 'delete_tour'], [$this->baru], role: 11);
    Livewire::test(TourList::class)->call('confirmRemove', $this->theirs)->assertNotFound();
});

it('passes the filters to the CSV and the printable report', function () {
    tourSignIn(['tour'], [$this->baru]);

    Livewire::withQueryParams(['academy' => $this->baru, 'year' => 2026, 'month' => 9])->test(TourList::class)
        ->assertSee(route('tour.export.csv', ['academy' => $this->baru, 'year' => 2026, 'month' => 9]))
        ->assertSee(route('tour.export.report', ['academy' => $this->baru, 'year' => 2026, 'month' => 9]));
});
