<?php

namespace App\Http\Controllers\Generators;

use App\Livewire\Generators\GeneratorAccess;
use App\Queries\Generators\GeneratorQuery;
use App\Services\Generators\GeneratorBills;
use App\Services\Generators\Generators;
use App\Support\LegacyUploads;

/** A generator's or a bill's document from CI3's generator/<kind> folders (CI3 linked the public files): only within the user's academies, with the page's slug. */
class ShowDocument
{
    public function generator(int $generator, string $kind, GeneratorQuery $query, LegacyUploads $uploads)
    {
        GeneratorAccess::authorize('view_generator');
        abort_unless(in_array($kind, Generators::FILES, true), 404);
        $row = $query->findGenerator($generator, GeneratorAccess::academies()) ?? abort(404);

        return $uploads->response('generator/'.$kind, basename((string) $row->{$kind}), 'generator '.$row->engine_no.' '.str_replace('_', ' ', $kind)) ?? abort(404);
    }

    public function bill(int $bill, string $kind, GeneratorQuery $query, LegacyUploads $uploads)
    {
        GeneratorAccess::authorize('view_generator_bill');
        abort_unless(in_array($kind, GeneratorBills::FILES, true), 404);
        $row = $query->findBill($bill, GeneratorAccess::academies()) ?? abort(404);

        return $uploads->response('generator/'.$kind, basename((string) $row->{$kind}), 'bill '.$row->bill_number.' '.str_replace('_', ' ', $kind)) ?? abort(404);
    }
}
