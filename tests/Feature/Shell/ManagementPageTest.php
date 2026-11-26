<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** A management's page: its pages as blocks (spec §3). */
beforeEach(function () {
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Last Parking Location APK', 'last_parking_list', 'parkinglocation');
    Legacy::menu(55, 'Old Report', 'old_report', 'parkinglocation');
});

function managementUser(int $roleId, array $permissions = []): void
{
    Legacy::role($roleId, $roleId === 1 ? 'admin' : 'r'.$roleId);
    if ($permissions !== []) {
        Legacy::rolePermissions($roleId, $permissions);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId])));
}

it('lists the management\'s pages as blocks: ported ones open Laravel, the rest the old system', function () {
    managementUser(1);
    Legacy::lastParking(Legacy::vehicle());

    $this->get(route('managements.show', '55'))->assertOk()
        ->assertSeeInOrder(['Home', 'Vehicle Parking', '1', 'reports to approve', 'Parking Locations', 'Last Parking Location APK', 'Old Report', 'old system'])
        ->assertSee(route('parking.locations.index'), false)
        ->assertSee(route('sso.to-legacy', ['path' => 'parkinglocation/old_report']), false);
});

it('lists only the pages the role holds', function () {
    managementUser(17, ['management_type_id' => [55], 'parking_location' => '1']);

    $this->get(route('managements.show', '55'))->assertOk()->assertSee('Parking Locations')->assertDontSee('Old Report');
});

it('answers 404 for a management the user cannot see, an unknown key, or text', function (string $key) {
    managementUser(17, ['management_type_id' => [55], 'parking_location' => '1']);

    $this->get('/managements/'.$key)->assertNotFound();
})->with(['999', 'abc', 'dashboard']);

it('keeps the charts dashboard at /dashboard', function () {
    managementUser(1);

    $this->get(route('dashboard'))->assertOk()->assertSee('Refresh');
});

it('shows its pages in the colour of its area, as on Home', function () {
    managementUser(1);

    // the block's icon tile (the sidebar on the same page uses the same classes, so look inside the block)
    expect($this->get(route('managements.show', '55'))->assertOk()->getContent())
        ->toMatch('/data-testid="page-block"[^>]*>\s*<span class="[^"]*'.preg_quote(\App\Shell\MenuArea::tone('fleet')['tile'], '/').'/');
});
