<?php

namespace App\Http\Controllers\Strike;

use App\Auth\StaffAcademies;
use App\Queries\Strike\StrikeSettlementQuery;
use App\Services\Strike\StrikeSettlements;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A strike's document or settlement document from CI3's upload folders (decision S3): only for staff with the list
 * permission, only for active strikes of the staff member's academies (H7), only allowed types (old CI3 uploads of
 * other types are never served).
 */
class ShowDocument
{
    public function __invoke(Request $request, int $settlement, string $file, StrikeSettlementQuery $query, LegacyUploads $uploads)
    {
        Gate::authorize('menu', 'strike_settlement');

        $row = $query->find($settlement, StaffAcademies::of($request->user())) ?? abort(404);
        [$folder, $name, $label] = $file === 'document'
            ? [StrikeSettlements::DOCUMENTS, $row->document, 'Strike '.$settlement.' document']
            : [StrikeSettlements::SETTLEMENTS, $row->settlement_document, 'Strike '.$settlement.' settlement'];

        return $uploads->response($folder, $name, $label) ?? abort(404);
    }
}
