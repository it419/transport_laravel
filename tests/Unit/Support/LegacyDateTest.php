<?php

use App\Support\LegacyDate;

/** Dates CI3 kept as typed text (vehicle_discontinued.discontinue_date, sold_date): the formats found in the real data. */
it('reads the date formats people typed into CI3', function (string $typed, string $date) {
    expect(LegacyDate::parse($typed))->toBe($date);
})->with([
    ['2023-02-05', '2023-02-05'],
    ['05-02-2023', '2023-02-05'],   // d-m-Y (190 rows)
    ['2023/02/21', '2023-02-21'],   // Y/m/d
    ['01/02/2023', '2023-02-01'],   // d/m/Y: day first, never 2 January
    ['28/02/23', '2023-02-28'],     // d/m/y
    ['31-01-23', '2023-01-31'],     // d-m-y
    ['1-11-2023', '2023-11-01'],    // one-digit day
    ['30/5/23', '2023-05-30'],      // one-digit month, two-digit year
    ['02-MAY-2023', '2023-05-02'],  // month name, capitals
    [' 2023-02-05 ', '2023-02-05'], // spaces
    ['8-04-2023', '2023-04-08'],    // one-digit day, two-digit month (a real row)
    ['05-2-2023', '2023-02-05'],    // two-digit day, one-digit month
    ['2-May-2023', '2023-05-02'],   // one-digit day, month name
]);

it('refuses typos and impossible dates instead of guessing', function (?string $typed) {
    expect(LegacyDate::parse($typed))->toBeNull();
})->with([
    ['20224-04-01'], ['12-06-20232'], ['05-121-2023'], ['30/11-23'], ['31-02-2023'], ['Date of Sold'], [''], [null], ['0000-00-00'],
    ['05-02-69'], ['2099-01-01'], // more than a year ahead: a typo, not a date
]);
