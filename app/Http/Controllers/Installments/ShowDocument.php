<?php

namespace App\Http\Controllers\Installments;

use App\Livewire\Installments\AdvanceAccess;
use App\Queries\Installments\AdvanceQuery;
use App\Services\Installments\Advances;
use App\Support\LegacyUploads;

/** An advance's document from CI3's installment/installment_document folder (CI3 linked the public file): only advances the user may see. */
class ShowDocument
{
    public function __invoke(int $advance, AdvanceQuery $query, LegacyUploads $uploads)
    {
        AdvanceAccess::authorize('index');
        $row = $query->find($advance, AdvanceAccess::inspector()) ?? abort(404);

        return $uploads->response(Advances::FOLDER, basename((string) $row->installment_document), 'advance-'.$row->id.' document') ?? abort(404);
    }
}
