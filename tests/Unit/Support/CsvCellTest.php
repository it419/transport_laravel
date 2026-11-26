<?php

use App\Support\CsvCell;

/** CSV cells a spreadsheet would run as a formula are made text (a leading apostrophe). */
it('makes formula-looking text safe and leaves the rest alone', function (mixed $value, string $cell) {
    expect(CsvCell::safe($value))->toBe($cell);
})->with([
    'equals' => ['=HYPERLINK("x")', "'=HYPERLINK(\"x\")"],
    'plus, minus, at' => ['+1', "'+1"],
    'tab' => ["\t=1", "'\t=1"],
    'spaces before equals' => ['   =1+1', "'   =1+1"],
    'full-width equals' => ['＝1+1', "'＝1+1"],
    'full-width plus' => ['＋1', "'＋1"],
    'plain text' => ['Late twice', 'Late twice'],
    'number' => [-5, '-5'],
    'null' => [null, ''],
    'empty' => ['', ''],
]);
