<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Service Schedule in a real browser: the category table, apply-to-all + save, and the due list filters. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    Legacy::vehicleCategory(9, 'School Bus');
    $this->academy = Legacy::academyNamed('Baru Sahib');
    $this->late = Legacy::vehicle(['rc_number' => 'PB65LATE01', 'academy_id' => $this->academy, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($this->late, ['service_interval_km' => 5000, 'service_interval_days' => 30]);
    Legacy::trustBill($this->late, 1, 10000, Carbon::now()->subDays(60)->toDateString());
    Legacy::trustBill($this->late, 18, 16000, Carbon::now()->subDays(2)->toDateString());
    $this->fresh = Legacy::vehicle(['rc_number' => 'PB65NEW002', 'academy_id' => $this->academy, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
});

it('fills washing days for the whole category, then saves', function () {
    visit('/service-schedule')
        ->assertSee('Choose a vehicle category')
        ->select('#categoryId', '9')
        ->waitForText('PB65NEW002')
        ->assertSee('Not set')
        ->type('input[aria-label="Value for every vehicle: washing interval days"]', '15')
        ->click('button[wire\:click="applyToAll(\'washing_interval_days\')"]')
        ->wait(1)
        ->assertValue('input[aria-label="PB65NEW002: washing interval days"]', '15')
        ->click('Save schedule')
        ->waitForText('Service schedule saved for 2 vehicles.')
        ->assertNoJavaScriptErrors();

    expect(DB::table('vehicle_service_schedule')->whereIn('vehicle_id', [$this->late, $this->fresh])->pluck('washing_interval_days')->all())->toBe([15, 15]);
});

it('narrows the due list to overdue vehicles from its summary card', function () {
    $fine = Legacy::vehicle(['rc_number' => 'PB10FINE02', 'academy_id' => $this->academy, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($fine, ['service_interval_km' => 10000, 'service_interval_days' => 365]);
    Legacy::trustBill($fine, 1, 50000, Carbon::now()->subDays(5)->toDateString());

    visit('/service-schedule/due/service')
        ->assertSee('PB65LATE01')->assertSee('PB10FINE02')
        ->click('@overdue-card') // by test id: the word "overdue" also appears in a hidden <option>
        ->waitForText('1–1 of 1')
        ->assertSee('PB65LATE01')->assertDontSee('PB10FINE02')
        ->assertQueryStringHas('due', 'overdue')
        ->assertSee('+1,000 km')
        ->assertNoJavaScriptErrors();
});

it('works on a phone and in dark mode', function () {
    visit('/service-schedule/due/service')->on()->mobile()->inDarkMode()
        ->assertSee('PB65LATE01')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('asks before switching category with unsaved changes, and stays when the user cancels', function () {
    Legacy::vehicleCategory(5, 'Management Cars');
    Legacy::vehicle(['rc_number' => 'PB65CAR005', 'academy_id' => $this->academy, 'vehicle_sub_type' => 5, 'vehicle_approval_status' => 1]);

    visit('/service-schedule?category=9')
        ->assertSee('PB65NEW002')
        ->type('input[aria-label="PB65NEW002: washing interval days"]', '12')
        ->select('#categoryId', '5') // the browser dismisses the confirm: the switch is cancelled
        ->wait(1)
        ->assertSee('PB65NEW002')->assertDontSee('PB65CAR005')
        ->assertValue('input[aria-label="PB65NEW002: washing interval days"]', '12')
        ->assertNoJavaScriptErrors();
});
