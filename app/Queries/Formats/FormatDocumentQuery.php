<?php

namespace App\Queries\Formats;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Formats and Documents. Rule copied from CI3 Formats::formats_listing: status = 1, optional name search,
 * ORDER BY added_date DESC (ties: newest id first). Deactivated rows (status 0) are deleted as far as staff can see.
 */
final class FormatDocumentQuery
{
    public const PER_PAGE = 25;

    public function listing(string $search = ''): Builder
    {
        $search = trim($search);

        return DB::table('format_document')
            ->where('status', '1')
            ->when($search !== '', fn ($q) => $q->where('format_name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderByDesc('added_date')
            ->orderByDesc('format_id');
    }

    public function find(int $id): ?object
    {
        return DB::table('format_document')->where('format_id', $id)->where('status', '1')->first();
    }
}
