<?php

namespace App\Http\Controllers\Tour;

use App\Auth\StaffAcademies;
use App\Queries\Tour\TourQuery;
use App\Services\Tour\Tours;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** A tour's document from CI3's tour_document folder (ST6): view_tour, the staff member's academies, active tours, allowed types only. */
class ShowDocument
{
    public function __invoke(Request $request, int $tour, TourQuery $query, LegacyUploads $uploads)
    {
        Gate::authorize('menu', 'view_tour');
        $row = $query->find($tour, StaffAcademies::of($request->user())) ?? abort(404);

        return $uploads->response(Tours::DOCUMENTS, $row->tour_document, 'Tour '.$tour.' document') ?? abort(404);
    }
}
