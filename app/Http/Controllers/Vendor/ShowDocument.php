<?php

namespace App\Http\Controllers\Vendor;

use App\Auth\StaffAcademies;
use App\Livewire\Vendor\VendorList;
use App\Queries\Vendor\VendorQuery;
use App\Services\Vendor\Vendors;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** A vendor's document from CI3's vendor/<kind> folders (CI3 linked its public assets): only with view_vendor, only vendors of the user's academies. */
class ShowDocument
{
    public function __invoke(Request $request, int $vendor, string $kind, VendorQuery $query, LegacyUploads $uploads)
    {
        Gate::authorize('menu', ['view_vendor', VendorList::GROUP]);
        abort_unless(in_array($kind, Vendors::DOCUMENTS, true), 404);
        $row = $query->find($vendor, StaffAcademies::of($request->user())) ?? abort(404);

        return $uploads->response(Vendors::folder($kind), basename((string) $row->{$kind}), $row->vendor_name.' '.str_replace('_', ' ', $kind)) ?? abort(404);
    }
}
