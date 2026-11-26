<?php

namespace App\Queries\Interview;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Interview Management. Base rule copied from CI3 Interview::interview_listing (L163-235):
 * status = 1, optional role filter, ORDER BY added_date DESC. Added (D7): search and a fixed sort list.
 */
final class InterviewCandidateQuery
{
    public const PER_PAGE = 25;

    public const SORTS = ['added_date', 'name'];

    public function listing(?int $roleId = null, string $search = '', string $sort = 'added_date', string $direction = 'desc'): Builder
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'added_date';
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $like = '%'.addcslashes(trim($search), '%_\\').'%';

        return DB::table('interview_candidate as ic')
            ->leftJoin('roles as r', 'r.id', '=', 'ic.role_id')
            ->where('ic.status', 1)
            ->when($roleId !== null, fn ($q) => $q->where('ic.role_id', $roleId))
            ->when(trim($search) !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('ic.name', 'like', $like)
                ->orWhere('ic.mobile_no', 'like', $like)))
            ->orderBy('ic.'.$sort, $direction)
            ->orderBy('ic.int_id', 'desc') // ties (added_date is a DATE): newest id first
            ->select(['ic.*', 'r.role_name']);
    }

    public function exportRows(?int $roleId = null, string $search = ''): Collection
    {
        return $this->listing($roleId, $search)->get();
    }

    public function find(int $id): ?object
    {
        return DB::table('interview_candidate as ic')
            ->leftJoin('roles as r', 'r.id', '=', 'ic.role_id')
            ->where('ic.int_id', $id)
            ->where('ic.status', 1) // status 0 is CI3's delete
            ->first(['ic.*', 'r.role_name']);
    }

    /**
     * For the form's side panel: candidates added this calendar month (and how many of them are approved), and the
     * latest few with their role.
     *
     * @return array{month: int, approved: int, latest: list<object>}
     */
    public function recentSummary(int $latest = 5): array
    {
        $month = DB::table('interview_candidate')->where('status', 1)
            ->whereBetween('added_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);

        return [
            'month' => (clone $month)->count(),
            'approved' => (clone $month)->where('int_approval_status', 1)->count(),
            'latest' => $this->listing()->limit($latest)->get()->all(),
        ];
    }

    /** Active candidates with exactly this mobile number (newest first), for the form's duplicate check. */
    public function withMobile(string $mobile, ?int $exceptId = null): array
    {
        return DB::table('interview_candidate as ic')
            ->leftJoin('roles as r', 'r.id', '=', 'ic.role_id')
            ->where('ic.status', 1)->where('ic.mobile_no', trim($mobile))
            ->when($exceptId !== null, fn ($q) => $q->where('ic.int_id', '!=', $exceptId))
            ->orderByDesc('ic.added_date')->orderByDesc('ic.int_id')
            ->get(['ic.int_id', 'ic.name', 'ic.added_date', 'ic.int_approval_status', 'r.role_name'])->all();
    }

    /** @return array<int, string> */
    public function roleOptions(): array
    {
        return DB::table('roles')->where('status', 1)->orderBy('id')->pluck('role_name', 'id')->all();
    }

    /** @return array<int, string> all academies, as CI3 Academy_model::get_all_academies */
    public function academyOptions(): array
    {
        return DB::table('academy')->orderBy('academy_id')->pluck('academy', 'academy_id')->all();
    }
}
