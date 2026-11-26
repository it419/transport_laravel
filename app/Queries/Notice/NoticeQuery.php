<?php

namespace App\Queries\Notice;

use App\Queries\AcademyRows;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Issue Notice reads (CI3 Issuenotice). Who sees which notice (decision IN1): admins (`$allowed` null) every active
 * notice; others the notices of a staff member with a staff_academy row in one of their academies or of a vendor of one
 * of them, never a notice to a CTS (role 6) staff member. One row per notice.
 */
final class NoticeQuery
{
    public const PER_PAGE = 25;

    /** CI3's notice types (issue_notice.php): stored key => label. */
    public const TYPES = ['puntuality' => 'Punctuality', 'misbehave' => 'Misbehave', 'regarding work' => 'Regarding Work',
        'fake doc/data' => 'Any Fake Document/Data Submitted', 'other' => 'Any Other'];

    public const KINDS = ['Staff' => 'Staff', 'Vendor' => 'Vendor'];

    /** CI3 hides notices to this role from everyone but admins. */
    public const CTS_ROLE = 6;

    /**
     * @param  array<int>|null  $allowed  the staff member's academies, null for admins
     * @param  array{year?: ?int, month?: ?int, type?: ?string, kind?: ?string, academy?: ?int}  $filters
     */
    public function listing(?array $allowed, array $filters = []): Builder
    {
        $year = $filters['year'] ?? null;
        $month = $filters['month'] ?? null;

        return $this->base($allowed)
            ->when($year !== null, fn ($q) => $q->whereYear('i.added_date', $year))
            ->when($month !== null, fn ($q) => $q->whereMonth('i.added_date', $month))
            ->when(($filters['type'] ?? null) !== null, fn ($q) => $q->where('i.notice_type', $filters['type']))
            ->when(($filters['kind'] ?? null) !== null, fn ($q) => $q->where('i.staff_type', $filters['kind']))
            ->when(($filters['academy'] ?? null) !== null, fn ($q) => $this->inAcademies($q, [(int) $filters['academy']]))
            ->orderByDesc('i.added_date')->orderByDesc('i.notice_id');
    }

    public function find(int $id, ?array $allowed): ?object
    {
        return $this->base($allowed)->where('i.notice_id', $id)
            ->addSelect(['i.created_by', 'i.updated_date', DB::raw("TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) as created_by_name"),
                's.mobile_number as staff_mobile', 'v.mobile_no as vendor_mobile'])
            ->leftJoin('staff as c', 'c.staff_id', '=', 'i.created_by')->first();
    }

    /** @return array<int, string> active, approved staff of these academies: "Name (username) · role" (IN2) */
    public function staffChoices(?array $allowed): array
    {
        return DB::table('staff as s')->leftJoin('roles as r', 'r.id', '=', 's.role_id')
            ->where('s.status', 1)->where('s.staff_approval_status', 1)
            ->when($allowed !== null, fn ($q) => $q->where('s.role_id', '<>', self::CTS_ROLE)
                ->whereExists(fn ($e) => $e->from('staff_academy as sa')->whereColumn('sa.staff_id', 's.staff_id')->whereIn('sa.academy_id', $allowed)))
            ->orderBy('s.first_name')->orderBy('s.last_name')->orderBy('s.staff_id')
            ->get(['s.staff_id', 's.first_name', 's.last_name', 's.username', 'r.role_name'])
            ->mapWithKeys(fn ($s) => [(int) $s->staff_id => trim(trim((string) $s->first_name).' '.trim((string) $s->last_name))
                .(trim((string) $s->username) !== '' ? ' ('.trim((string) $s->username).')' : '').($s->role_name ? ' · '.trim((string) $s->role_name) : '')])->all();
    }

    /** @return array<int, string> active, approved vendors of these academies: "Name (PAN)" */
    public function vendorChoices(?array $allowed): array
    {
        return DB::table('vendor')->where('status', '1')->where('vendor_approval_status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('vendor_name')->orderBy('vendor_id')->get(['vendor_id', 'vendor_name', 'pan_no'])
            ->mapWithKeys(fn ($v) => [(int) $v->vendor_id => trim((string) $v->vendor_name).(trim((string) $v->pan_no) !== '' ? ' ('.trim((string) $v->pan_no).')' : '')])->all();
    }

    /** @return list<int> */
    public function years(?array $allowed): array
    {
        return $this->visible(DB::table('issuenotice as i')->leftJoin('staff as s', 's.staff_id', '=', 'i.staff_id')->leftJoin('vendor as v', 'v.vendor_id', '=', 'i.vendor_id'), $allowed)
            ->where('i.status', 1)->where('i.added_date', '>', '1000-01-01')
            ->selectRaw('DISTINCT YEAR(i.added_date) as y')->orderByDesc('y')->pluck('y')->map(fn ($y) => (int) $y)->all();
    }

    /** @return array<int, string> */
    public function academyOptions(?array $allowed): array
    {
        return DB::query()->fromSub(AcademyRows::one(), 'a')
            ->join('academy as ac', fn ($j) => $j->on('ac.academy_id', '=', 'a.academy_id')->where('ac.status', 1))
            ->when($allowed !== null, fn ($q) => $q->whereIn('a.academy_id', $allowed))
            ->orderBy('a.academy')->distinct()->pluck('a.academy', 'a.academy_id')->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    public function messages(int $id): Collection
    {
        return DB::table('lv_notice_messages as m')->leftJoin('staff as s', 's.staff_id', '=', 'm.staff_id')->where('m.notice_id', $id)
            ->orderBy('m.id')->get(['m.*', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as staff_name")]);
    }

    public function changes(int $id): Collection
    {
        return DB::table('lv_notice_changes as c')->leftJoin('staff as s', 's.staff_id', '=', 'c.staff_id')->where('c.notice_id', $id)
            ->orderBy('c.id')->get(['c.*', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as staff_name")]);
    }

    private function base(?array $allowed): Builder
    {
        $academies = DB::table('staff_academy as sa')->joinSub(AcademyRows::one(), 'sa_a', 'sa_a.academy_id', '=', 'sa.academy_id')
            ->whereColumn('sa.staff_id', 'i.staff_id')->where('sa.status', 1)
            ->selectRaw("GROUP_CONCAT(DISTINCT TRIM(sa_a.academy) ORDER BY TRIM(sa_a.academy) SEPARATOR ', ')");

        $q = DB::table('issuenotice as i')
            ->leftJoin('staff as s', 's.staff_id', '=', 'i.staff_id')
            ->leftJoin('roles as r', 'r.id', '=', 's.role_id')
            ->leftJoin('vendor as v', 'v.vendor_id', '=', 'i.vendor_id')
            ->leftJoinSub(AcademyRows::one(), 'va', 'va.academy_id', '=', 'v.academy_id')
            ->where('i.status', 1)
            ->select(['i.notice_id', 'i.staff_type', 'i.staff_id', 'i.vendor_id', 'i.notice_type', 'i.description', 'i.notice_document', 'i.added_date', 'r.role_name'])
            ->selectRaw("CASE WHEN i.staff_type = 'Vendor' THEN TRIM(v.vendor_name) ELSE TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) END as person_name")
            ->selectRaw("CASE WHEN i.staff_type = 'Vendor' THEN TRIM(v.pan_no) ELSE TRIM(s.username) END as person_detail")
            // safe-sql: the subquery is the query builder's own SQL with "?" placeholders; its values are bound here.
            ->selectRaw("CASE WHEN i.staff_type = 'Vendor' THEN TRIM(va.academy) ELSE (".$academies->toSql().') END as academy_names', $academies->getBindings());

        return $this->visible($q, $allowed);
    }

    /** CI3's limit: a person of the staff member's academies, and no CTS notices (IN1); none for admins. */
    private function visible(Builder $q, ?array $allowed): Builder
    {
        if ($allowed === null) {
            return $q;
        }

        return $this->inAcademies($q, $allowed)
            ->where(fn ($w) => $w->where('i.staff_type', 'Vendor')->orWhere('s.role_id', '<>', self::CTS_ROLE));
    }

    /** CI3: a staff_academy row of the notice's staff member (any status), or the notice's vendor, in these academies. */
    private function inAcademies(Builder $q, array $academies): Builder
    {

        return $q->where(fn ($w) => $w->whereExists(fn ($e) => $e->from('staff_academy as sx')->whereColumn('sx.staff_id', 'i.staff_id')->whereIn('sx.academy_id', $academies))
            ->orWhereIn('v.academy_id', $academies));
    }
}
