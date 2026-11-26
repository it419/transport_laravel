<?php

namespace App\Http\Controllers\Documents;

use App\Auth\StaffAcademies;
use App\Livewire\Documents\DocumentPage;
use App\Queries\Documents\DocumentQuery;
use App\Services\Documents\DocumentRegister;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The receiving document of an issue: from the history (issue id) or, for issues made in the old system, from
 * document_type.issued_file (row id). CI3 linked the file's public URL; here it follows the issued page's permission,
 * and only for vehicles of the user's academies (another academy's file: 404, H7).
 */
class ShowIssueFile
{
    public function issue(int $issue, Request $request, DocumentQuery $query, LegacyUploads $uploads)
    {
        Gate::authorize('menu', ['document_log', DocumentPage::GROUP]);
        $name = $query->issue($issue, StaffAcademies::of($request->user()))?->file ?? abort(404);

        return $uploads->response(DocumentRegister::FOLDER, $name, 'Issue '.$issue) ?? abort(404);
    }

    public function row(int $row, Request $request, DocumentQuery $query, LegacyUploads $uploads)
    {
        Gate::authorize('menu', ['document_log', DocumentPage::GROUP]);
        $name = $query->rowFile($row, StaffAcademies::of($request->user())) ?? abort(404);

        return $uploads->response(DocumentRegister::FOLDER, $name, 'Issue '.$row) ?? abort(404);
    }
}
