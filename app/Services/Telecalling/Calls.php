<?php

namespace App\Services\Telecalling;

use App\Support\LegacyIds;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Writes to telecalling, ported from CI3 Telecalling::save_telecalling / update_telecalling / verify_telecalling.
 * call_id has no AUTO_INCREMENT, so ids come from LegacyIds; the ticket (ym of the day + the id padded to at least 6
 * digits, CI3's rule) is written in the same insert. Resolving and reopening are recorded in lv_call_resolutions in
 * the same transaction as telecalling.resolve (decision TC3).
 *
 * $fields: caller_name, caller_no, call_nature, call_mode, call_from, role_id, staff_id, academy_id, description
 * (+ remarks on update), already validated.
 */
final class Calls
{
    private const HISTORY = 'lv_call_resolutions';

    public function create(array $fields, int $staffId): int
    {
        return LegacyIds::insert('telecalling', 'call_id', fn (int $id) => DB::table('telecalling')->insert(self::columns($fields) + [
            'call_id' => $id,
            'ticket_no' => now()->format('ym').sprintf('%0'.max(6, strlen((string) $id)).'d', $id),
            'remarks' => '',
            'resolve' => 0,
            'added_date' => now()->toDateString(),
            'created_by' => (string) $staffId,
            'status' => 1,
        ]));
    }

    /** Unlike CI3, the creator is kept (CI3 overwrote it with the editor) and the academy can be corrected. */
    public function update(int $id, array $fields): void
    {
        $changed = DB::table('telecalling')->where('call_id', $id)->where('status', 1)
            ->update(self::columns($fields) + ['remarks' => trim((string) ($fields['remarks'] ?? '')), 'updated_date' => now()->toDateString()]);
        if ($changed === 0 && ! DB::table('telecalling')->where('call_id', $id)->where('status', 1)->exists()) {
            throw new RecordNotFoundException("Call {$id} is removed.");
        }
    }

    /** @throws RecordNotFoundException when the call is removed or already in that state */
    public function resolve(int $id, bool $resolved, string $note, int $staffId): void
    {
        DB::transaction(function () use ($id, $resolved, $note, $staffId) {
            $row = DB::table('telecalling')->where('call_id', $id)->where('status', 1)->lockForUpdate()->first(['resolve']);
            if ($row === null || (int) $row->resolve === ($resolved ? 1 : 0)) {
                throw new RecordNotFoundException("Call {$id} is removed or already ".($resolved ? 'resolved' : 'open').'.');
            }

            DB::table('telecalling')->where('call_id', $id)->update(['resolve' => $resolved ? 1 : 0]);
            DB::table(self::HISTORY)->insert(['call_id' => $id, 'resolved' => $resolved, 'note' => trim($note), 'staff_id' => $staffId, 'created_at' => now()->format('Y-m-d H:i:s')]);
        });
    }

    private static function columns(array $f): array
    {
        return [
            'caller_name' => trim($f['caller_name']),
            'caller_no' => trim($f['caller_no']),
            'call_nature' => $f['call_nature'],
            'call_mode' => $f['call_mode'],
            'call_from' => $f['call_from'],
            'id' => (string) (int) $f['role_id'],
            'staff_id' => (string) (int) $f['staff_id'],
            'academy_id' => (string) (int) $f['academy_id'],
            'description' => trim($f['description']),
        ];
    }
}
