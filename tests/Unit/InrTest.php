<?php

use App\Support\Inr;

it('shortens rupee amounts to crore and lakh', function (float $amount, string $short) {
    expect(Inr::short($amount))->toBe($short);
})->with([
    [45_699_351, '₹4.57 Cr'],
    [10_000_000, '₹1 Cr'],
    [2_670_692, '₹26.7 L'],
    [100_000, '₹1 L'],
    [12_345, '₹12,345'],
    [999, '₹999'],
    [0, '₹0'],
]);

it('groups digits the Indian way', function (float $amount, string $full) {
    expect(Inr::full($amount))->toBe($full);
})->with([
    [45_699_351, '₹4,56,99,351'],
    [2_670_692, '₹26,70,692'],
    [123_456, '₹1,23,456'],
    [12_345, '₹12,345'],
    [345, '₹345'],
]);
