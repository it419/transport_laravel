<?php

namespace App\Http\Controllers\Formats;

use App\Queries\Formats\FormatDocumentQuery;
use App\Services\Formats\FormatDocuments;
use App\Support\LegacyUploads;
use Illuminate\Support\Facades\Gate;

/**
 * Opens a format's file from CI3's upload folder (decision F3). CI3 linked the file's public URL; here it is
 * served only to staff with the list permission, with its type fixed by the extension allow-list; PDFs and
 * images open in the browser, Word and Excel files download.
 */
class ShowDocument
{
    public function __invoke(int $format, FormatDocumentQuery $query, FormatDocuments $formats)
    {
        Gate::authorize('menu', 'formats');

        $row = $query->find($format) ?? abort(404);
        $formats->documentPath($row) ?? abort(404); // the module's own, stricter name rule first

        return app(LegacyUploads::class)->response(FormatDocuments::FOLDER, $row->format_doc_document, (string) $row->format_name) ?? abort(404);
    }
}
