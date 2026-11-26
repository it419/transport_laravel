<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Staff in Van CSV and printable report (CI3 Staffvan::staffvan_csv, staffvan_pdf; SV1). */
beforeEach(function () {
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $this->baru, 'vehicle_approval_status' => 1]);
    $stop = Legacy::stoppage('Gurdwara Chowk');
    DB::table('stoppage')->where('stoppage_id', $stop)->update(['academy_id' => $this->baru, 'distance_from_academy' => '12']);
    Legacy::staffVan($this->baru, $this->bus, $stop, ['emp_name' => '=HYPERLINK("x")', 'added_date' => '2026-11-10']);
    Legacy::staffVan($this->cheema, $this->bus, $stop, ['emp_name' => 'Cheema Teacher']);
});

it('downloads CI3\'s CSV columns for the user\'s academies, formula-safe, with the "staffvan" permission', function () {
    staffVanSignIn(['add_staffvan'], [$this->baru]);
    $this->get(route('staffvan.export'))->assertForbidden();

    staffVanSignIn(['staffvan'], [$this->baru], role: 24);
    $csv = $this->get(route('staffvan.export'))->assertOk()->streamedContent();

    expect($csv)->toContain('"Sr No.",Academy,"Staff Type","Staff Name","Vehicle Sub Type",Vehicle,State,District,Block,Village,Stoppage,"Distance From Academy","Added Date"')
        ->toContain("'=HYPERLINK")->toContain('"Gurdwara Chowk",12,2026-11-10')
        ->not->toContain('Cheema Teacher');
});

it('applies the list\'s academy and vehicle filters, ignoring an academy that is not the user\'s', function () {
    staffVanSignIn(admin: true);

    expect($this->get(route('staffvan.export', ['academy' => $this->cheema]))->streamedContent())->toContain('Cheema Teacher')->not->toContain('HYPERLINK');

    staffVanSignIn(['staffvan'], [$this->baru], role: 24);
    expect($this->get(route('staffvan.export', ['academy' => $this->cheema]))->streamedContent())->not->toContain('Cheema Teacher');
});

it('prints CI3\'s report: "Staff Travel in Student Van" with its 8 columns', function () {
    staffVanSignIn(['staffvan'], [$this->baru]);

    $this->get(route('staffvan.report'))->assertOk()
        ->assertSee('Staff Travel in Student Van')
        ->assertSeeInOrder(['SRNO', 'Academy', 'Staff Type', 'Staff Name', 'Vehicle', 'Stoppage', 'Distance From Academy', 'Added Date'])
        ->assertSee('PB65BUS001')->assertDontSee('Cheema Teacher');
});
