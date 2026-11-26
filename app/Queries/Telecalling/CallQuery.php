<?php

namespace App\Queries\Telecalling;

use App\Queries\AcademyRows;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Telecalling. Listing rule copied from CI3 Telecalling::telecalling_listing (decision TC1): status = 1, the
 * staff member's academies (a call without an academy only for admins, as CI3's academy_id IN (...)), month entered
 * (only with year and month), resolved / open; newest entered first (ties: newest id). "My calls" (TC2): the calls
 * assigned to a staff member, whatever their academy.
 */
final class CallQuery
{
    public const PER_PAGE = 25;

    public const NATURE = ['information' => 'Information', 'complaint' => 'Complaint', 'suggestion' => 'Suggestion'];

    public const MODE = ['urgent' => 'Urgent', 'normal' => 'Normal'];

    public const FROM = ['katebaa_staff' => 'Katebaa Staff', 'parents' => 'Parents', 'public' => 'Public', 'academy_staff' => 'Academy Staff'];

    public const FIRST_YEAR = 2024;

    /**
     * @param  list<int>|null  $allowed  the staff member's academies (null = all)
     * @param  int|null  $mine  only the calls assigned to this staff member (then academies do not matter)
     */
    public function listing(?array $allowed, ?int $mine, ?int $year, ?int $month, string $state, ?int $assignee): Builder
    {
        return $this->base()
            ->when($mine !== null, fn ($q) => $q->where('t.staff_id', (string) $mine), fn ($q) => $q->when($allowed !== null, fn ($w) => $w->whereIn('t.academy_id', self::asText($allowed))))
            ->when($year !== null && $month !== null, function ($q) use ($year, $month) {
                $start = Carbon::create($year, $month, 1);

                return $q->whereBetween('t.added_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
            })
            ->when($state === 'open', fn ($q) => $q->where('t.resolve', 0))
            ->when($state === 'resolved', fn ($q) => $q->where('t.resolve', 1))
            ->when($assignee !== null, fn ($q) => $q->where('t.staff_id', (string) $assignee))
            ->orderByDesc('t.added_date')->orderByDesc('t.call_id');
    }

    /** One active call the user may see: in their academies, or assigned to them. */
    public function find(int $id, ?array $allowed, int $viewerId): ?object
    {
        return $this->base()
            ->leftJoin('staff as c', 'c.staff_id', '=', 't.created_by')
            ->where('t.call_id', $id)
            // staff_id is text: compared as text, and only for a real viewer ('' or 'abc' would equal 0 otherwise; review M1).
            ->where(fn ($q) => $q->when($viewerId > 0, fn ($w) => $w->where('t.staff_id', (string) $viewerId))
                ->when($allowed !== null, fn ($w) => $w->orWhereIn('t.academy_id', self::asText($allowed)), fn ($w) => $w->orWhereRaw('1 = 1')))
            ->addSelect(DB::raw("TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) as added_by_name"))
            ->first();
    }

    /** @return array<int, string> active roles by name */
    public function roleOptions(): array
    {
        return DB::table('roles')->where('status', '1')->orderBy('role_name')->pluck('role_name', 'id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return array<int, string> active staff of a role, "Name (username)" */
    public function staffOptions(?int $roleId): array
    {
        if ($roleId === null) {
            return [];
        }

        return DB::table('staff')->where('role_id', $roleId)->where('status', 1)->orderBy('first_name')->orderBy('last_name')
            ->get(['staff_id', 'first_name', 'last_name', 'username'])
            ->mapWithKeys(fn ($s) => [(int) $s->staff_id => trim(trim($s->first_name.' '.$s->last_name).' ('.$s->username.')')])->all();
    }

    /** @return array<int, string> active academies (within the staff member's) by name */
    public function academyOptions(?array $allowed): array
    {
        return DB::table('academy')->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('academy')->pluck('academy', 'academy_id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return array<int, string> staff with calls assigned, for the "assigned to" filter */
    public function assigneeOptions(?array $allowed): array
    {
        return $this->listing($allowed, null, null, null, '', null)->reorder()
            ->select(['t.staff_id', 's.first_name', 's.last_name'])->distinct()->get()
            ->mapWithKeys(fn ($r) => [(int) $r->staff_id => trim($r->first_name.' '.$r->last_name) ?: 'Staff '.$r->staff_id])->sort()->all();
    }

    /** @return array<int, int> CI3's year list */
    public function yearOptions(): array
    {
        $years = range(self::FIRST_YEAR, (int) now()->year);

        return array_combine($years, $years);
    }

    /** Open calls in the user's academies (Home figure). */
    public function openCount(?array $allowed): int
    {
        return $this->listing($allowed, null, null, null, 'open', null)->count();
    }

    public function assignedOpenCount(int $staffId): int
    {
        return $this->listing(null, $staffId, null, null, 'open', null)->count();
    }

    public function assignedCount(int $staffId): int
    {
        return DB::table('telecalling')->where('status', 1)->where('staff_id', (string) $staffId)->count();
    }

    /** @return list<array{resolved: bool, note: string, by: string, at: string}> newest first */
    public function resolutions(int $callId): array
    {
        return DB::table('lv_call_resolutions as r')->leftJoin('staff as s', 's.staff_id', '=', 'r.staff_id')
            ->where('r.call_id', $callId)->orderByDesc('r.created_at')->orderByDesc('r.id')
            ->get(['r.resolved', 'r.note', 'r.created_at', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as name")])
            ->map(fn ($r) => ['resolved' => (bool) $r->resolved, 'note' => (string) $r->note, 'by' => (string) $r->name, 'at' => (string) $r->created_at])->all();
    }

    /** @return list<array{purpose: string, recipient: string, mobile: string, sent: bool, at: string}> newest first */
    public function messages(int $callId): array
    {
        return DB::table('lv_call_messages')->where('call_id', $callId)->orderByDesc('created_at')->orderByDesc('id')
            ->get(['purpose', 'recipient', 'mobile', 'sent', 'created_at'])
            ->map(fn ($m) => ['purpose' => (string) $m->purpose, 'recipient' => (string) $m->recipient, 'mobile' => (string) $m->mobile, 'sent' => (bool) $m->sent, 'at' => (string) $m->created_at])->all();
    }

    /**
     * telecalling.academy_id is text: compared with numbers, '' would equal 0 (and 'abc' too), so ids are compared as
     * text; no academies matches nothing.
     *
     * @param  list<int>  $ids
     * @return list<string>
     */
    private static function asText(array $ids): array
    {
        return $ids === [] ? ['-'] : array_map('strval', $ids);
    }

    private function base(): Builder
    {
        return DB::table('telecalling as t')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 't.academy_id')
            ->leftJoin('staff as s', 's.staff_id', '=', 't.staff_id')
            ->leftJoin('roles as r', 'r.id', '=', 't.id')
            ->where('t.status', 1)
            ->select(['t.*', 'a.academy as academy_name', 'r.role_name', 's.mobile_number as staff_mobile', 's.username as staff_username',
                DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as staff_name")]);
    }
}
