<?php

use App\Queries\Agency\AgencyQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Agency Management reads (CI3 Agency::agency_listing, download_agency, add_agency's choices; AG2, AG3). */
beforeEach(function () {
    $this->q = app(AgencyQuery::class);
    $this->shop = Legacy::agencyType('Shop');
    $this->workshop = Legacy::agencyType('Workshop');
    Legacy::agencyType('Old type', status: 0);
    $this->older = Legacy::agency($this->shop, 'Baldev Suit Wala', ['mobile_number' => '9416020331', 'added_date' => '2026-07-01 00:00:00', 'agency_approval_status' => 1, 'gst_number' => '06ABBPR0950Q1ZB']);
    $this->newer = Legacy::agency($this->workshop, 'Saini Motor Works', ['mobile_number' => '8901279538', 'added_date' => '2026-08-04 00:00:00', 'branch_name' => 'Hanumangarh', 'yes_any_relative_working' => 'Brother=Harjit']);
});

it('lists every agency newest first with its type', function () {
    $rows = $this->q->listing()->get();

    expect($rows->pluck('agency_id')->all())->toBe([$this->newer, $this->older])
        ->and($rows->first()->agency_type)->toBe('Workshop');
});

it('filters by type, approval and a keyword over CI3\'s columns, typed text only', function () {
    expect($this->q->listing(type: $this->shop)->pluck('agency_id')->all())->toBe([$this->older])
        ->and($this->q->listing(approval: 0)->pluck('agency_id')->all())->toBe([$this->newer])
        ->and($this->q->listing(approval: 1)->pluck('agency_id')->all())->toBe([$this->older])
        ->and($this->q->listing(keyword: 'hanuman')->pluck('agency_id')->all())->toBe([$this->newer]) // branch
        ->and($this->q->listing(keyword: 'harjit')->pluck('agency_id')->all())->toBe([$this->newer])  // relative's name
        ->and($this->q->listing(keyword: '9416')->pluck('agency_id')->all())->toBe([$this->older])    // mobile
        ->and($this->q->listing(keyword: '%')->count())->toBe(0);
});

it('offers the active agency types and the banks by their stored alias', function () {
    Legacy::bank('State Bank of India');
    DB::table('banks')->where('bank_name', 'State Bank of India')->update(['bank_alias_name' => 'state_bank']);

    expect($this->q->typeChoices())->toBe([$this->shop => 'Shop', $this->workshop => 'Workshop'])
        ->and($this->q->bankChoices())->toBe(['state_bank' => 'State Bank of India']);
});

it('finds an agency with its type and the name of who added it', function () {
    $by = Legacy::staff(['first_name' => 'Gurpreet', 'last_name' => 'Kaur']);
    DB::table('agency')->where('agency_id', $this->newer)->update(['created_by' => $by]);

    $row = $this->q->find($this->newer);

    expect($row->agency_name)->toBe('Saini Motor Works')
        ->and($row->agency_type)->toBe('Workshop')
        ->and($row->creator_name)->toBe('Gurpreet Kaur')
        ->and($this->q->find(999999))->toBeNull();
});

it('builds CI3\'s CSV rows with its filters, in table order as CI3 (no ORDER BY)', function () {
    $rows = $this->q->exportRows(null, null);

    expect($rows)->toHaveCount(2)
        ->and($rows[0][1])->toBe('Baldev Suit Wala')
        ->and($rows[1])->toBe(['Workshop', 'Saini Motor Works', 'NA', '8901279538', 'ABCDE1234F', 'Main Bazar', 'state_bank', 'Hanumangarh', '123456', 'SBIN0001234', 'No', 'Brother=Harjit', 'No', '', 'Not Approved'])
        ->and(array_column($this->q->exportRows($this->shop, 1), 1))->toBe(['Baldev Suit Wala']);
});

it('says where an agency is used: bills, installments, deductions, Manual Audit by name (AG2)', function () {
    $next = (int) DB::table('generator_bill')->max('id'); // no AUTO_INCREMENT there
    DB::table('generator_bill')->insert([['id' => $next + 1, 'agency_id' => $this->older], ['id' => $next + 2, 'agency_id' => $this->older]]);
    DB::table('trust_vehicle')->insert(['agency_id' => (string) $this->older]);
    DB::table('installments')->insert(['agency_id' => $this->older]);
    DB::table('agency_advance_deduction')->insert(['agency_id' => $this->older]);
    DB::table('manual_audit_owned')->insert(['agency_name' => 'Baldev Suit Wala']);

    expect($this->q->uses($this->older))->toBe(['trust-vehicle bills' => 1, 'generator bills' => 2, 'installments' => 1, 'advance deductions' => 1, 'Manual Audit entries' => 1])
        ->and($this->q->uses($this->newer))->toBe([]);
});

it('finds another agency with the same name or mobile number (AG3)', function () {
    expect($this->q->duplicate('baldev suit wala', '9000000000')?->agency_id)->toBe($this->older) // names compare without case, as MySQL
        ->and($this->q->duplicate('New Shop', '8901279538')?->agency_id)->toBe($this->newer)
        ->and($this->q->duplicate('Saini Motor Works', '8901279538', exceptId: $this->newer))->toBeNull()
        ->and($this->q->duplicate('New Shop', '9000000000'))->toBeNull();
});

it('counts the Manual Audit entries that name an agency, and the agencies waiting for approval', function () {
    DB::table('manual_audit_owned')->insert([['agency_name' => 'Saini Motor Works'], ['agency_name' => 'Saini Motor Works']]);

    expect($this->q->manualAuditCount('Saini Motor Works'))->toBe(2)
        ->and($this->q->waitingCount())->toBe(1);
});
