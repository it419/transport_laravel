<?php

namespace App\Http\Controllers\Notice;

use App\Auth\StaffAcademies;
use App\Queries\Notice\NoticeQuery;
use App\Services\Notice\Notices;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** A notice's document from CI3's issuenotice/notice_document folder: the listing permission, the staff member's academies, allowed types only. */
class ShowDocument
{
    public function __invoke(Request $request, int $notice, NoticeQuery $query, LegacyUploads $uploads)
    {
        Gate::authorize('menu', 'issuenotice');
        $row = $query->find($notice, StaffAcademies::of($request->user())) ?? abort(404);

        return $uploads->response(Notices::DOCUMENTS, $row->notice_document, 'Notice '.$notice.' document') ?? abort(404);
    }
}
