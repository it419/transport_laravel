<?php

use App\Support\LegacyIds;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

it('gives the next id after the highest, ignoring gaps and a row at 0', function () {
    Legacy::interviewCandidate(['int_id' => 0]);
    Legacy::interviewCandidate(['int_id' => 40]);

    $id = LegacyIds::insert('interview_candidate', 'int_id', fn (int $id) => DB::table('interview_candidate')->insert(['int_id' => $id, 'name' => 'x']));

    expect($id)->toBe(41)
        ->and(DB::table('interview_candidate')->where('int_id', 41)->value('name'))->toBe('x');
});

it('starts at 1 on an empty table', function () {
    $id = LegacyIds::insert('format_document', 'format_id', fn (int $id) => DB::table('format_document')->insert(['format_id' => $id, 'format_name' => 'x']));

    expect($id)->toBe(1);
});

it('refuses table or column names that are not plain identifiers', function () {
    LegacyIds::insert('format_document; DROP TABLE x', 'format_id', fn () => null);
})->throws(InvalidArgumentException::class);

it('retries once with a fresh id when the old system inserts the same id at the same moment', function () {
    $attempts = [];

    $id = LegacyIds::insert('format_document', 'format_id', function (int $id) use (&$attempts) {
        $attempts[] = $id;
        if (count($attempts) === 1) {
            // CI3 does not take the lock: simulate its insert landing between our MAX() and our INSERT.
            DB::table('format_document')->insert(['format_id' => $id, 'format_name' => 'from CI3']);
        }
        DB::table('format_document')->insert(['format_id' => $id, 'format_name' => 'from Laravel']);
    });

    expect($attempts)->toBe([1, 2])->and($id)->toBe(2)
        ->and(DB::table('format_document')->where('format_id', 2)->value('format_name'))->toBe('from Laravel');
});
