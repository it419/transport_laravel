<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Generator Management in a real browser: adding a bill, the inspector's approval after confirming, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $baru = Legacy::academyNamed('Baru Sahib');
    $north = Legacy::zonesRow('North');
    $this->gen = Legacy::generatorRow($north, $baru, Legacy::generatorKva('62.5'), Legacy::generatorMaker('Kirloskar'), 'ENG-1');
    $this->service = Legacy::workType('Service');
    $this->agency = Legacy::agency(Legacy::agencyType('Workshop'), 'Baldev Motors', ['status' => 1]);
    $this->diesel = Legacy::material('Diesel', Legacy::materialType('Fuel'), Legacy::materialUnit('Litre'));
    $this->bill = Legacy::generatorBill($this->gen, ['work_type_id' => $this->service, 'agency_id' => $this->agency, 'bill_number' => 'INV-77']);
    Legacy::generatorLine($this->bill, $this->diesel, 10, '90.00', '900.00');
});

it('adds a bill with a line; the rate and total are worked out', function () {
    visit('/generators/bills/create')
        ->select('#generatorId', (string) $this->gen)
        ->select('#workTypeId', (string) $this->service)
        ->select('#agencyId', (string) $this->agency)
        ->type('#billNumber', 'INV-90')
        ->type('#estimateTitle', 'Service')
        ->select('#material-0', (string) $this->diesel)
        ->type('#qty-0', '34.29')
        ->type('#amount-0', '3000.38')
        ->assertSee('87.50')
        ->assertSee('Rs. 3,000.38')
        ->click('form[wire\:submit="save"] button[type="submit"]')
        ->assertSee('Bill added. It waits for the inspector.')
        ->assertNoJavaScriptErrors();
    expect(DB::table('generator_bill')->where('bill_number', 'INV-90')->value('total_amount'))->toEqual('3000.38');
});

it('approves a bill as inspector after confirming', function () {
    visit('/generators/bills/'.$this->bill)
        ->click('Approve as inspector')
        ->assertSee('Approve this bill as inspector?')
        ->click('[role="dialog"] button:has-text("Approve")')
        ->assertSee('Approved for the inspector.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('generator_bill')->where('id', $this->bill)->value('approved_by_inspactor'))->toBe(1);
});

dataset('generator screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every generator page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/generators', '/generators/'.$this->gen, '/generators/create', '/generators/bills', '/generators/bills/'.$this->bill,
        '/generators/bills/'.$this->bill.'/edit'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('generator screens');
