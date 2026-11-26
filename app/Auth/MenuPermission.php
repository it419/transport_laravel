<?php

namespace App\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Port of CommonModel::accessauth (legacy/application/models/CommonModel.php L1165-1207).
 * Reads the same tables, so Laravel and CI3 always agree. Bound scoped: one memo per request.
 */
final class MenuPermission
{
    /** @var array<string, array|null> */
    private array $memo = [];

    public function allows(int $staffId, int $roleId, string $menu): bool
    {
        if ($roleId === 1) {
            return true;
        }

        $data = $this->permissionData($staffId, $roleId);

        // CI3 throws a TypeError here on PHP 8 (warning + deny on 7.4): see modules.md § Legacy bugs #5.
        if ($data === null || $data === []) {
            return false;
        }

        // Loose comparison on purpose: CI3 uses in_array() without strict.
        return in_array($menu, array_keys($data));
    }

    /**
     * The slug AND its menu group (management_type_id) granted. CI3 keys permissions by slug alone, so a slug several
     * modules share ("index": Task, Installments, Attendance, Service Schedule, Service Request) granted for one of them
     * opens all of them by URL; the group says which module the role really has, as CI3's own sidebar does.
     */
    public function allowsInGroup(int $staffId, int $roleId, string $menu, int $group): bool
    {
        if ($roleId === 1) {
            return true;
        }
        if (! $this->allows($staffId, $roleId, $menu)) {
            return false;
        }

        $groups = $this->permissionData($staffId, $roleId)['management_type_id'] ?? [];

        return in_array($group, array_map('intval', is_array($groups) ? $groups : []), true);
    }

    /** The decoded permission_data CI3 would use for this user, or null when there is none or it is unreadable. */
    public function permissionData(int $staffId, int $roleId): ?array
    {
        $key = $staffId.':'.$roleId;

        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $this->load($staffId, $roleId);
        }

        return $this->memo[$key];
    }

    private function load(int $staffId, int $roleId): ?array
    {
        if ($roleId === 14) {
            $office = DB::table('office_staff_permission')
                ->where('staff_id', $staffId)
                ->orderBy('id')
                ->value('permission_data');

            if ($office !== null) {
                return $this->decode((string) $office, 'office_staff_permission', $staffId);
            }
        }

        $role = DB::table('staff_permission')
            ->where('role_id', $roleId)
            ->orderBy('staff_permission_id')
            ->value('permission_data');

        return $role === null ? null : $this->decode((string) $role, 'staff_permission', $roleId);
    }

    private function decode(string $raw, string $table, int $id): ?array
    {
        $value = @unserialize($raw, ['allowed_classes' => false]);

        if (! is_array($value)) {
            Log::warning('Unreadable permission_data', ['table' => $table, 'id' => $id]);

            return null;
        }

        return $value;
    }
}
