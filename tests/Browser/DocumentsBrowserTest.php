<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Document Management in a real browser: set a paper for the whole category, issue papers and mark them returned. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    Legacy::vehicleCategory(9, 'School Bus');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65DOC001', 'vehicle_sub_type' => 9, 'permit_valid_upto' => '2020-01-01']);
    Legacy::documentRow($this->bus, 9, ['permit_document' => 'At Office']);
    $this->fresh = Legacy::vehicle(['rc_number' => 'PB65DOC002', 'vehicle_sub_type' => 9]);
});

it('sets the RC of every vehicle in the category at once, then saves', function () {
    visit('/documents')
        ->select('#categoryId', '9')
        ->waitForText('PB65DOC002')
        ->assertSee('Expired on 01-01-2020')
        ->select('select[aria-label="Status for every vehicle: RC"]', 'At Office')
        ->click('button[wire\:click="applyToAll(\'rc\')"]')
        ->wait(1)
        ->assertValue('select[aria-label="PB65DOC002: RC"]', 'At Office')
        ->click('Save documents')
        ->waitForText('Documents saved for 2 vehicles.')
        ->assertNoJavaScriptErrors();

    expect(DB::table('document_type')->whereIn('vehicle_id', [$this->bus, $this->fresh])->pluck('rc_document')->unique()->values()->all())->toBe(['At Office']);
});

it('issues papers and marks them returned', function () {
    visit('/documents/issued')
        ->assertSee('No papers out')
        ->select('#vehicleId', (string) $this->bus)
        ->check('input[value="permit"]')
        ->type('#issuedTo', 'Gurpreet Singh')
        ->type('#mobile', '9876500000')
        ->click('form[wire\:submit="issue"] button[type="submit"]')
        ->waitForText('Papers issued.')
        ->assertSee('Gurpreet Singh')
        ->click('@return-i'.\Illuminate\Support\Facades\DB::table('lv_document_issues')->where('vehicle_id', $this->bus)->value('id'))
        ->waitForText('go back to')
        ->click('button[wire\:click="markReturned"]')
        ->waitForText('Marked returned')
        ->assertSee('No papers out')
        ->assertNoJavaScriptErrors();

    expect(DB::table('document_type')->where('vehicle_id', $this->bus)->value('permit_document'))->toBe('At Office');
});

it('works on a phone and in dark mode', function () {
    visit('/documents?category=9')->on()->mobile()->inDarkMode()
        ->assertSee('PB65DOC001')
        ->assertNoJavaScriptErrors();
});
