<?php

namespace App\Services\Telecalling;

use App\Auth\StaffAcademies;
use App\Models\Staff;
use App\Queries\Telecalling\CallQuery;
use Illuminate\Support\Facades\Gate;

/**
 * Who sees and resolves which call (decisions TC1–TC3): the menu permissions within the staff member's academies, and
 * the staff member a call is assigned to, for that call ("my open calls"), whatever their permissions.
 */
final class CallAccess
{
    public function __construct(private readonly CallQuery $calls) {}

    /** @return list<int>|null the user's academies (null = all) */
    public function academies(Staff $user): ?array
    {
        return StaffAcademies::of($user);
    }

    /** The full list (Telecalling Listing), or null when the user only has their own calls, or abort 403. */
    public function canListAll(Staff $user): bool
    {
        if (Gate::forUser($user)->allows('menu', 'telecalling')) {
            return true;
        }
        abort_if($this->calls->assignedCount((int) $user->getAuthIdentifier()) === 0, 403);

        return false;
    }

    /** The call when the user may see it (view_telecalling in their academies, or assigned to them); else 403/404. */
    public function viewable(Staff $user, int $callId): object
    {
        $me = (int) $user->getAuthIdentifier();
        if (Gate::forUser($user)->allows('menu', 'view_telecalling')) {
            return $this->calls->find($callId, $this->academies($user), $me) ?? abort(404);
        }
        abort_if($this->calls->assignedCount($me) === 0, 403);

        return $this->calls->find($callId, [], $me) ?? abort(404);
    }

    /** Resolving and reopening: verify_telecalling in the user's academies, or the assignee. */
    public function canResolve(Staff $user, object $call): bool
    {
        if ((int) $call->staff_id === (int) $user->getAuthIdentifier()) {
            return true;
        }
        $academies = $this->academies($user);

        return Gate::forUser($user)->allows('menu', 'verify_telecalling')
            && ($academies === null || in_array((int) $call->academy_id, $academies, true) && trim((string) $call->academy_id) !== '');
    }
}
