<?php

namespace App\Services\Interview;

use App\Models\InterviewCandidate;
use App\Models\Staff;
use App\Support\LegacyIds;
use Illuminate\Support\Facades\DB;

/**
 * Writes to interview_candidate, ported from CI3 Interview::save_interview / update_interview /
 * save_approve_candidate / save_unapprove_candidate. Columns CI3 leaves out on insert are left out here
 * too (the mysql connection is non-strict like CI3), so the row looks the same. Differences from CI3 are
 * the plan's decisions D1, D3, D8 and D9 (docs/superpowers/plans/2026-11-11-interview-management-pilot.md).
 */
final class InterviewCandidates
{
    /** aadhar_number is not written: its int(12) column cannot hold a 12-digit Aadhaar (decision D2, revised after review). */
    private const FIELDS = ['role_id', 'name', 'mobile_no', 'qualification', 'experience', 'prev_salary', 'prev_emp', 'int_info', 'reference'];

    public function create(array $fields, int $staffId): int
    {
        // D8: the local table has no AUTO_INCREMENT (App\Support\LegacyIds).
        return LegacyIds::insert('interview_candidate', 'int_id', fn (int $id) => DB::table('interview_candidate')->insert(
            ['int_id' => $id] + $this->clean($fields) + [
                'created_by' => $staffId,
                'added_date' => now()->toDateString(),
                'status' => 1,
            ],
        ));
    }

    public function update(int $id, array $fields): void
    {
        InterviewCandidate::query()->where('status', 1)->findOrFail($id);

        // D1: keep added_date and created_by; record the edit date.
        DB::table('interview_candidate')->where('int_id', $id)->update($this->clean($fields) + ['updated_date' => now()->toDateString()]);
    }

    /** @return bool false when the candidate was already approved (nothing is overwritten, hardening H8) */
    public function approve(int $id, string $remarks, ?int $salary, ?int $academyId): bool
    {
        InterviewCandidate::query()->where('status', 1)->findOrFail($id);

        return DB::table('interview_candidate')->where('int_id', $id)->where('int_approval_status', 0)->update([
            'remarks' => $remarks,
            'salary' => $salary ?? 0,
            'academy_id' => $academyId ?? 0,
            'int_approval_status' => 1,
            'approval_date' => now()->toDateString(), // D3, like Staff_api::approve_interview_candidate
        ]) === 1;
    }

    /** @return bool false when the candidate is not approved (nothing changes) */
    public function unapprove(int $id, ?int $reason, string $remarks): bool
    {
        InterviewCandidate::query()->where('status', 1)->findOrFail($id);

        return DB::table('interview_candidate')->where('int_id', $id)->where('int_approval_status', 1)->update([
            'unapprove_reason' => $reason ?? 0,
            'unapprove_remarks' => $remarks,
            'int_approval_status' => 0,
        ]) === 1;
    }

    public static function canApprove(Staff $user): bool
    {
        return in_array($user->legacyRole(), InterviewLists::APPROVER_ROLES, true);
    }

    /** @return array<string, mixed> only the form columns; reference kept only for the Reference platform (D9) */
    private function clean(array $fields): array
    {
        $row = [];
        foreach (self::FIELDS as $field) {
            $value = $fields[$field] ?? '';
            $row[$field] = is_string($value) ? trim($value) : $value;
        }
        if ((int) $row['int_info'] !== InterviewLists::PLATFORM_REFERENCE) {
            $row['reference'] = '';
        }

        return $row;
    }
}
