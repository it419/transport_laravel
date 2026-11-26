<?php

namespace App\Services\StaffVan;

use App\Support\LegacyIds;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Staff in Van rows in CI3's `staffvan` table, in the shape CI3's save_staffvan / update_staffvan write: no AUTO_INCREMENT
 * (ids from LegacyIds), vehicle_id as text, added_date a date, approval 1 and status 1 on create, updated_date on edit.
 * Editing keeps the creator (CI3 overwrote created_by with the editor, SV2). Approval and removal act only on a staffvan
 * row (CI3's verify_staffvan / change_status took the table from the URL).
 */
final class StaffVans
{
    /** @param array{academy_id: int, staff_type: string, employee_id: string, emp_name: string, vehicle_id: int, stoppage_id: int} $f */
    public function create(array $f, int $staffId): int
    {
        return LegacyIds::insert('staffvan', 'staffvan_id', fn (int $id) => DB::table('staffvan')->insert(self::columns($f) + [
            'staffvan_id' => $id, 'added_date' => now()->toDateString(), 'created_by' => $staffId,
            'staff_approval_status' => 1, 'status' => 1,
        ]));
    }

    public function update(int $id, array $f): void
    {
        $this->active($id);
        DB::table('staffvan')->where('staffvan_id', $id)->update(self::columns($f) + ['updated_date' => now()->toDateString()]);
    }

    /** CI3's verify_staffvan: sets the approval asked for (not a toggle, so two approvers cannot undo each other). */
    public function setApproval(int $id, bool $approved): void
    {
        $this->active($id);
        DB::table('staffvan')->where('staffvan_id', $id)->update(['staff_approval_status' => $approved ? 1 : 0]);
    }

    /** CI3's change_status to 0: the row stays, out of every list. */
    public function remove(int $id): void
    {
        $this->active($id);
        DB::table('staffvan')->where('staffvan_id', $id)->update(['status' => 0]);
    }

    private function active(int $id): object
    {
        return DB::table('staffvan')->where('staffvan_id', $id)->where('status', 1)->first()
            ?? throw new RecordNotFoundException("Staff in Van entry {$id} is not active.");
    }

    private static function columns(array $f): array
    {
        return [
            'academy_id' => $f['academy_id'], 'staff_type' => $f['staff_type'], 'employee_id' => $f['employee_id'],
            'emp_name' => $f['emp_name'], 'vehicle_id' => (string) $f['vehicle_id'], 'stoppage_id' => $f['stoppage_id'],
        ];
    }
}
