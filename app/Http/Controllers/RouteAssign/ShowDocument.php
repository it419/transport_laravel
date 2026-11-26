<?php

namespace App\Http\Controllers\RouteAssign;

use App\Auth\StaffAcademies;
use App\Livewire\RouteAssign\RouteList;
use App\Queries\RouteAssign\RouteAssignQuery;
use App\Services\RouteAssign\RouteRecords;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** A route's document from CI3's routes/documents folder: the route permission, the staff member's academies, allowed types only. */
class ShowDocument
{
    public function __invoke(Request $request, int $route, RouteAssignQuery $query, LegacyUploads $uploads)
    {
        Gate::authorize('menu', ['index', RouteList::GROUP]);
        $row = $query->find($route, StaffAcademies::of($request->user())) ?? abort(404);

        return $uploads->response(RouteRecords::DOCUMENTS, $row->route_document, 'Route '.$route.' document') ?? abort(404);
    }
}
