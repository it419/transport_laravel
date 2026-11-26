<?php

namespace App\Auth;

use Illuminate\Support\Facades\DB;

/**
 * The CI3 session payload `admininfo`, built exactly like Adminlogin::verifyUser_2
 * (legacy/application/controllers/Adminlogin.php L157-194). The CI3 SSO patch
 * (Sso_token::build_admininfo) must produce the same array; LegacyPatchTest checks this.
 */
final class AdminInfo
{
    public static function fromRows(object $staff, ?object $role): array
    {
        return [
            'id' => $staff->staff_id,
            'first_name' => $staff->first_name,
            'last_name' => $staff->last_name,
            'username' => $staff->username,
            'email' => $staff->email_id,
            'image' => $staff->filename,
            'last_login' => $staff->last_login,
            'logged_in' => true,
            'role' => trim($role !== null ? (string) $role->slug : 'Unknown'),
            'role_id' => $role !== null ? $role->id : 0,
            'staff_id' => $staff->staff_id,
        ];
    }

    public static function forStaffId(int $staffId): ?array
    {
        $staff = DB::table('staff')
            ->select(['staff_id', 'first_name', 'last_name', 'username', 'email_id', 'filename', 'last_login', 'role_id'])
            ->where('staff_id', $staffId)
            ->first();

        if ($staff === null) {
            return null;
        }

        return self::fromRows($staff, self::roleRow((int) $staff->role_id));
    }

    public static function roleRow(int $roleId): ?object
    {
        return DB::table('roles')->select(['id', 'slug'])->where('id', $roleId)->first();
    }
}
