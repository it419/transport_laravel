<?php

namespace App\Queries\Notification;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Notification Management reads (CI3 Notification). Notices go to a role; CI3 lists every notice to anyone with the
 * `notification` permission (no academy limit). "Seen" (decision NT1): a display_notification row with viewed = 1,
 * written by CI3's staff dashboard OK button (Staffdashboard::disable_notification) and by Laravel's (NT2). The
 * audience of a notice is the active, approved staff of its role.
 */
final class NotificationQuery
{
    public const PER_PAGE = 25;

    /** Every notice (any status, as CI3's list), newest first, with its role name, seen and audience counts. */
    public function listing(?int $roleId = null, string $search = ''): Builder
    {
        $search = trim($search);

        return DB::table('notification as n')
            ->leftJoin('roles as r', 'r.id', '=', 'n.role_id')
            ->select(['n.notification_id', 'n.role_id', 'n.description', 'n.notification_document', 'n.added_date', 'n.updated_date', 'n.status', 'r.role_name'])
            ->selectSub(fn ($q) => $this->audience($q->from('staff as a'), 'n.role_id', 'a')
                ->whereExists(fn ($e) => $e->from('display_notification as d')->whereColumn('d.staff_id', 'a.staff_id')
                    ->whereColumn('d.notification_id', 'n.notification_id')->where('d.viewed', 1))
                ->selectRaw('COUNT(*)'), 'seen_count')
            ->selectSub(fn ($q) => $this->audience($q->from('staff as a'), 'n.role_id', 'a')->selectRaw('COUNT(*)'), 'audience_count')
            ->when($roleId !== null, fn ($q) => $q->where('n.role_id', $roleId))
            ->when($search !== '', fn ($q) => $q->where('n.description', 'like', '%'.addcslashes($search, '\\%_').'%'))
            ->orderByDesc('n.added_date')->orderByDesc('n.notification_id');
    }

    public function find(int $id): ?object
    {
        return DB::table('notification as n')->leftJoin('roles as r', 'r.id', '=', 'n.role_id')
            ->where('n.notification_id', $id)
            ->first(['n.notification_id', 'n.role_id', 'n.description', 'n.notification_document', 'n.added_date', 'n.updated_date', 'n.status', 'r.role_name']);
    }

    /** @return array<int, string> every active role but admin, in CI3's order (id) */
    public function roles(): array
    {
        return DB::table('roles')->where('status', 1)->where('slug', '<>', 'admin')->orderBy('id')
            ->pluck('role_name', 'id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return Collection<int, object{staff_id: int, name: string, mobile_number: ?string}> the active, approved staff of a role, by name */
    public function audienceOf(int $roleId): Collection
    {
        return $this->audience(DB::table('staff as a'), $roleId, 'a')
            ->orderBy('a.first_name')->orderBy('a.last_name')
            ->get(['a.staff_id', DB::raw("TRIM(CONCAT(COALESCE(a.first_name, ''), ' ', COALESCE(a.last_name, ''))) as name"), 'a.mobile_number']);
    }

    /** @return Collection<int, object{staff_id: int, name: string, seen_at: string}> everyone who has seen it (first time), earliest first */
    public function seen(int $notificationId): Collection
    {
        return DB::table('display_notification as d')->join('staff as s', 's.staff_id', '=', 'd.staff_id')
            ->where('d.notification_id', $notificationId)->where('d.viewed', 1)
            ->groupBy('d.staff_id', 's.first_name', 's.last_name')
            ->orderBy('seen_at')
            ->get(['d.staff_id', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as name"), DB::raw('MIN(d.added_date) as seen_at')]);
    }

    /** @return Collection<int, object{staff_id: int, name: string, mobile_number: ?string}> the notice's audience who have not seen it yet */
    public function notSeen(int $notificationId): Collection
    {
        $roleId = (int) DB::table('notification')->where('notification_id', $notificationId)->value('role_id');

        return $this->audience(DB::table('staff as a'), $roleId, 'a')
            ->whereNotExists(fn ($e) => $e->from('display_notification as d')->whereColumn('d.staff_id', 'a.staff_id')
                ->where('d.notification_id', $notificationId)->where('d.viewed', 1))
            ->orderBy('a.first_name')->orderBy('a.last_name')
            ->get(['a.staff_id', DB::raw("TRIM(CONCAT(COALESCE(a.first_name, ''), ' ', COALESCE(a.last_name, ''))) as name"), 'a.mobile_number']);
    }

    /** Active, approved staff of a role (a role id, or a column holding it). */
    private function audience(Builder $q, int|string $role, string $alias): Builder
    {
        return $q->where("$alias.status", 1)->where("$alias.staff_approval_status", 1)
            ->when(is_int($role), fn ($q) => $q->where("$alias.role_id", $role), fn ($q) => $q->whereColumn("$alias.role_id", $role));
    }
}
