<?php

use App\Support\Name;

it('shows all-capital names in title case and leaves mixed-case names alone', function (?string $raw, string $shown) {
    expect(Name::display($raw))->toBe($shown);
})->with([
    ['PARGAT SINGH', 'Pargat Singh'],
    ['  ABHIJEET   SINGH ', 'Abhijeet Singh'],
    ['Abhijeet Singh', 'Abhijeet Singh'],
    ['McDonald', 'McDonald'],
    ['K.S. GILL', 'K.S. Gill'],
    ["O'BRIEN KAUR-SIDHU", "O'Brien Kaur-Sidhu"],
    [null, ''],
    ['', ''],
]);
