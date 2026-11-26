<?php

namespace App\Services\Parking;

use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Decisions on last-parking reports (CI3 Parkinglocation_model approve_last_parking / reject_last_parking /
 * archive_last_parking). Only live reports (status 1) can be decided or archived (decision VP9); the caller checks
 * that the user may see the report (VP8).
 */
final class LastParkingReports
{
    public function approve(int $id, int $staffId, ?string $remarks): void
    {
        $this->decide($id, ['is_approved' => 1, 'is_rejected' => 0], $staffId, $remarks);
    }

    public function reject(int $id, int $staffId, ?string $remarks): void
    {
        $this->decide($id, ['is_approved' => 0, 'is_rejected' => 1], $staffId, $remarks);
    }

    /** Moves the report to the archive (CI3 "delete": status 0; nothing is removed). */
    public function archive(int $id): void
    {
        $this->liveOrFail(DB::table('last_parking_apk')->where('park_id', $id)->where('status', 1)->update(['status' => 0]), $id);
    }

    private function decide(int $id, array $state, int $staffId, ?string $remarks): void
    {
        $remarks = $remarks === null || trim($remarks) === '' ? null : trim($remarks);

        $this->liveOrFail(DB::table('last_parking_apk')->where('park_id', $id)->where('status', 1)->update($state + [
            'approved_by' => $staffId,
            'approved_date' => now()->format('Y-m-d H:i:s'),
            'remarks' => $remarks,
        ]), $id);
    }

    private function liveOrFail(int $changed, int $id): void
    {
        if ($changed === 0 && ! DB::table('last_parking_apk')->where('park_id', $id)->where('status', 1)->exists()) {
            throw new RecordNotFoundException('This report is archived or no longer exists.');
        }
    }
}
