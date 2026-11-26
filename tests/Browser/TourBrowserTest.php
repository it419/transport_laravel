<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Special Tour/Trip in a real browser: filters, the edit form with its checks and side panel, approval with confirm. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->admin = Legacy::staff(['role_id' => 1, 'first_name' => 'Manjit', 'last_name' => 'Singh']);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($this->admin));
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->samagam = Legacy::tourType(3, 'SAMAGAM');
    $this->pnb = Legacy::bank('Punjab National Bank');
    $this->tour = Legacy::tour($this->baru, $this->samagam, ['to_tour' => 'Amritsar', 'vendor_bank_id' => (string) $this->pnb, 'added_date' => now()->toDateString()]);
    Legacy::tour($this->cheema, $this->samagam, ['to_tour' => 'Delhi', 'added_date' => now()->toDateString()]);
});

it('filters the list by academy and approval', function () {
    visit('/special-tours')
        ->assertSee('Amritsar')->assertSee('Delhi')
        ->select('select[aria-label="Academy"]', (string) $this->cheema)
        ->waitForText('1–1 of 1')
        ->assertSee('Delhi')->assertDontSee('Amritsar')
        ->select('select[aria-label="Approval"]', 'approved')
        ->waitForText('No tours found')
        ->assertNoJavaScriptErrors();
});

it('edits a tour, refusing a bad IFSC until it is fixed', function () {
    visit('/special-tours/'.$this->tour.'/edit')
        ->assertSee('This financial year')
        ->clear('#vendorIfsc')->type('#vendorIfsc', 'PUNB123')
        ->press('Save changes')
        ->waitForText('An IFSC has 11 characters')
        ->clear('#vendorIfsc')->type('#vendorIfsc', 'sbin0001234')
        ->press('Save changes')
        ->waitForText('Record updated successfully')
        ->assertPathIs('/special-tours')
        ->assertNoJavaScriptErrors();

    expect(DB::table('tour')->where('tour_id', $this->tour)->value('vendor_ifsc'))->toBe('SBIN0001234');
});

it('approves after confirming, records who did it, and locks the tour', function () {
    visit('/special-tours/'.$this->tour)
        ->assertSee('Waiting for approval')
        ->click('Approve')
        ->waitForText('Approve this tour?')
        ->click('button[wire\\:click="approve"]')
        ->waitForText('Tour approved.')
        ->assertSee('Undo approval')->assertSee('Manjit Singh')->assertDontSee('Edit')
        ->assertNoJavaScriptErrors();

    expect(DB::table('tour')->where('tour_id', $this->tour)->value('approved'))->toBe(1)
        ->and(DB::table('lv_tour_approvals')->where('tour_id', $this->tour)->value('staff_id'))->toBe($this->admin);
});

it('works on a phone and in dark mode', function () {
    visit('/special-tours')->on()->mobile()->inDarkMode()
        ->assertSee('Amritsar')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('prints from the report page\'s button (no inline handler: the CSP blocks those)', function () {
    $page = visit('/special-tours/report');
    $page->script('window.print = () => { window.__printed = true; }');
    $page->click('Print or save as PDF')
        ->assertScript('window.__printed === true', true)
        ->assertNoJavaScriptErrors();
});
