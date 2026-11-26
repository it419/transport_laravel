<?php

namespace App\Models;

use App\Auth\AdminInfo;
use App\Support\Name;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Maps the legacy `staff` table. Only the auth columns are loaded (see StaffUserProvider::COLUMNS). */
class Staff extends Model implements AuthenticatableContract
{
    use Authenticatable;

    protected $table = 'staff';

    protected $primaryKey = 'staff_id';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = ['password', 'login_otp'];

    private ?array $adminInfoCache = null;

    private ?string $roleLabelCache = null;

    /** No remember-token column exists; an empty name makes Laravel skip remember tokens. */
    public function getRememberTokenName()
    {
        return '';
    }

    public function adminInfo(): array
    {
        return $this->adminInfoCache ??= AdminInfo::fromRows($this, AdminInfo::roleRow((int) $this->role_id));
    }

    /** role_id as CI3 stores it in admininfo: roles.id, or 0 when the role row is missing. */
    public function legacyRoleId(): int
    {
        return (int) $this->adminInfo()['role_id'];
    }

    public function legacyRole(): string
    {
        return (string) $this->adminInfo()['role'];
    }

    /** First name for display ("PARGAT" -> "Pargat"); the stored value is untouched. */
    public function displayFirstName(): string
    {
        return Name::display($this->first_name);
    }

    /** Full name for display ("PARGAT SINGH" -> "Pargat Singh"). */
    public function displayName(): string
    {
        return Name::display(trim($this->first_name.' '.$this->last_name));
    }

    /** The role's human label from roles.role_name ("CTS", "Store Incharge"), else the slug made readable. */
    public function roleLabel(): string
    {
        return $this->roleLabelCache ??= (function (): string {
            $name = trim((string) DB::table('roles')->where('id', $this->legacyRoleId())->value('role_name'));

            return $name !== '' ? $name : ucwords(str_replace('_', ' ', $this->legacyRole()));
        })();
    }
}
