<?php

namespace App\Services\Tour;

use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Approves a tour or undoes its approval (CI3 Specialtour::verify_tour) and records who did it and when (decision ST2).
 * The history table is Laravel's (lv_ prefix) but lives in the same database, so it is written through the legacy
 * connection by its full name: tour.approved and the record change in one transaction, with the tour row locked.
 * An approval is of the details the approver saw: if the tour changed since, it is refused (review M2).
 */
final class TourApprovals
{
    private const HISTORY = 'lv_tour_approvals';

    /** The columns an edit can change. */
    public const DETAILS = ['academy_id', 'from_date', 'to_date', 'type_id', 'from_tour', 'to_tour', 'distance', 'vehicle_no', 'seat_capacity', 'vendor',
        'vendor_contact', 'vendor_bank_id', 'vendor_account', 'vendor_ifsc', 'vendor_branch', 'amount', 'remarks', 'tour_document'];

    /** A fingerprint of a tour's details, to know they did not change between showing and approving. */
    public static function fingerprint(object $row): string
    {
        return md5(json_encode(array_map(fn (string $column) => (string) ($row->{$column} ?? ''), self::DETAILS)));
    }

    /**
     * @param  string|null  $seen  the fingerprint of the details shown to the approver (null = not checked)
     *
     * @throws RecordNotFoundException when the tour is removed or already in that state
     * @throws RuntimeException when its details changed since they were shown
     */
    public function set(int $tourId, bool $approve, int $staffId, ?string $seen = null): void
    {
        DB::transaction(function () use ($tourId, $approve, $staffId, $seen) {
            $row = DB::table('tour')->where('tour_id', $tourId)->where('status', 1)->lockForUpdate()->first(['approved', ...self::DETAILS]);
            if ($row === null || (int) $row->approved === ($approve ? 1 : 0)) {
                throw new RecordNotFoundException("Tour {$tourId} is removed or already ".($approve ? 'approved' : 'not approved').'.');
            }
            if ($seen !== null && ! hash_equals(self::fingerprint($row), $seen)) {
                throw new RuntimeException("Tour {$tourId} changed after it was shown.");
            }

            DB::table('tour')->where('tour_id', $tourId)->update(['approved' => $approve ? 1 : 0]);
            DB::table(self::HISTORY)->insert(['tour_id' => $tourId, 'approved' => $approve, 'staff_id' => $staffId, 'created_at' => now()->format('Y-m-d H:i:s')]);
        });
    }
}
