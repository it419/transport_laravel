<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** CSV (CI3 Specialtour::csv_download), the printable report (pdf_download, decision ST7) and the tour document (ST6). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 12:00:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->samagam = Legacy::tourType(3, 'SAMAGAM');
    $this->pnb = Legacy::bank('Punjab National Bank');
    $this->sept = Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-09-01', 'vendor_bank_id' => (string) $this->pnb, 'to_tour' => 'Amritsar']);
    $this->oct = Legacy::tour($this->baru, 999, ['added_date' => '2026-10-02', 'approved' => 1, 'to_tour' => 'Anandpur', 'vendor' => '=HYPERLINK("x")']);
    $this->theirs = Legacy::tour($this->cheema, $this->samagam, ['to_tour' => 'Delhi']);
});
afterEach(fn () => Carbon::setTestNow());

function tourCsv($response): array
{
    $text = ltrim($response->streamedContent(), "\u{FEFF}");

    return array_map(str_getcsv(...), array_values(array_filter(explode("\n", $text))));
}

it('needs the Tour Listing permission for the exports', function () {
    tourSignIn(['add_tour'], [$this->baru]);

    $this->get(route('tour.export.csv'))->assertForbidden();
    $this->get(route('tour.export.report'))->assertForbidden();
});

it('exports CI3\'s 19 columns, newest entered first, only the staff member\'s academies, formula-safe', function () {
    tourSignIn(['tour'], [$this->baru]);

    $response = $this->get(route('tour.export.csv'))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $rows = tourCsv($response);

    expect($rows[0])->toBe(['SRNO', 'Academy', 'Tour From', 'Tour To', 'Tour Type', 'From Date', 'To Date', 'Vehicle No', 'Distance', 'Seat Capacity', 'Vendor',
        'Vendor Contact', 'Vendor Bank', 'Vendor Account', 'Vendor IFSC', 'Vendor Bank Branch', 'Amount', 'Added Date', 'Approval Status'])
        ->and(count($rows))->toBe(3)
        ->and($rows[1])->toBe(['1', 'Baru Sahib', 'Baru Sahib', 'Anandpur', 'NA', '09/10/2026', '09/11/2026', 'PB65AA1111', '320', '32', "'=HYPERLINK(\"x\")",
            '9876543210', 'NA', '123456789012', 'PUNB0123400', 'Rajgarh', '15000', '2026-10-02', 'Approved'])
        ->and($rows[2][3])->toBe('Amritsar')->and($rows[2][12])->toBe('Punjab National Bank')->and($rows[2][18])->toBe('Not Approved')
        ->and($response->headers->get('content-disposition'))->toContain('tour-report-2026-11-19.csv');
});

it('exports with the list\'s filters, ignoring an academy outside the staff member\'s', function () {
    tourSignIn(['tour'], [$this->baru]);

    expect(count(tourCsv($this->get(route('tour.export.csv', ['year' => 2026, 'month' => 9])))))->toBe(2)
        ->and(count(tourCsv($this->get(route('tour.export.csv', ['academy' => $this->cheema])))))->toBe(3);

    tourSignIn(admin: true);
    expect(array_column(array_slice(tourCsv($this->get(route('tour.export.csv', ['academy' => $this->cheema]))), 1), 3))->toBe(['Delhi']);
});

it('prints the report with a fixed title, CI3\'s columns and escaped names', function () {
    tourSignIn(['tour'], [$this->baru]);
    Legacy::tour($this->baru, $this->samagam, ['vendor' => '<script>alert(1)</script>']);

    $this->get(route('tour.export.report', ['year' => 2026, 'month' => 10]))->assertOk()
        ->assertSee('Special Tour Report')->assertDontSee('Extra KM')->assertSee('October 2026')
        ->assertSeeInOrder(['SRNO', 'Academy', 'Tour From', 'Tour To', 'Tour Type', 'From', 'To', 'Vehicle', 'Distance', 'Seat Capacity', 'Vendor', 'Vendor Contact', 'Bank', 'Account', 'IFSC Code', 'Bank Branch', 'Amount', 'Added Date', 'Approval Status'])
        ->assertSee('Anandpur')->assertDontSee('Amritsar')->assertDontSee('Delhi');

    $this->get(route('tour.export.report'))->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
});

it('serves the tour document to view_tour within the staff member\'s academies', function () {
    Storage::fake('legacy_uploads')->put('tour_document/1788258163.jpg', Uploads::jpegBytes());

    tourSignIn(['tour'], [$this->baru]);
    $this->get(route('tour.document', $this->sept))->assertForbidden();

    tourSignIn(['view_tour'], [$this->baru], role: 10);
    $this->get(route('tour.document', $this->sept))->assertOk()->assertHeader('content-type', 'image/jpeg');
    $this->get(route('tour.document', $this->theirs))->assertNotFound();

    Storage::disk('legacy_uploads')->delete('tour_document/1788258163.jpg');
    $this->get(route('tour.document', $this->sept))->assertNotFound();
});
