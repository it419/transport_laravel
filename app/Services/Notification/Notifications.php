<?php

namespace App\Services\Notification;

use App\Support\LegacyIds;
use App\Support\LegacyUploads;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Notices to a role in CI3's `notification` table, in the shape CI3's savenotification / updatenotification write:
 * no AUTO_INCREMENT (ids from LegacyIds), notification_document '' when none, status 1 on create, updated_date on edit.
 * A replaced document is deleted, as CI3 does. Deleting removes the row (CI3's delete_row), but only a notice (NT6).
 */
final class Notifications
{
    public const DOCUMENTS = 'notification/notification_document';

    public function __construct(private readonly LegacyUploads $uploads) {}

    public function create(int $roleId, string $description, ?UploadedFile $document): int
    {
        $stored = $document ? $this->uploads->store($document, self::DOCUMENTS) : null;

        return $this->keepFileOnlyIfSaved($stored, fn () => LegacyIds::insert('notification', 'notification_id', fn (int $id) => DB::table('notification')->insert([
            'notification_id' => $id, 'role_id' => $roleId, 'description' => $description,
            'notification_document' => $stored ?? '', 'added_date' => now()->format('Y-m-d H:i:s'), 'status' => 1,
        ])));
    }

    public function update(int $id, int $roleId, string $description, ?UploadedFile $document): void
    {
        $old = DB::table('notification')->where('notification_id', $id)->value('notification_document');
        if ($old === null && ! DB::table('notification')->where('notification_id', $id)->exists()) {
            throw new RecordNotFoundException("Notice {$id} does not exist.");
        }
        $stored = $document ? $this->uploads->store($document, self::DOCUMENTS) : null;

        $this->keepFileOnlyIfSaved($stored, fn () => DB::table('notification')->where('notification_id', $id)->update([
            'role_id' => $roleId, 'description' => $description, 'updated_date' => now()->format('Y-m-d H:i:s'),
        ] + ($stored !== null ? ['notification_document' => $stored] : [])));

        if ($stored !== null && is_string($old) && trim($old) !== '' && LegacyUploads::safeName($old)) {
            $this->uploads->delete(self::DOCUMENTS, $old);
        }
    }

    /** @return int the new status (CI3's change_status: 1 active, 0 inactive) */
    public function toggle(int $id): int
    {
        return DB::transaction(function () use ($id) {
            $status = DB::table('notification')->where('notification_id', $id)->lockForUpdate()->value('status')
                ?? throw new RecordNotFoundException("Notice {$id} does not exist.");
            $new = (int) $status === 1 ? 0 : 1;
            DB::table('notification')->where('notification_id', $id)->update(['status' => $new]);

            return $new;
        });
    }

    public function delete(int $id): void
    {
        DB::table('notification')->where('notification_id', $id)->delete() > 0
            || throw new RecordNotFoundException("Notice {$id} does not exist.");
    }

    /**
     * "OK, I've read it" on the dashboard: CI3's disable_notification row (staff, role, notice, viewed 1, now), written
     * once per staff member and notice (NT2). Only an active notice of the staff member's own role, never role 1's.
     *
     * @return bool whether a row was written (false when already seen)
     */
    public function markSeen(int $id, int $staffId, int $roleId): bool
    {
        $ok = $roleId !== 1 && DB::table('notification')->where('notification_id', $id)->where('status', 1)->where('role_id', $roleId)->exists();
        $ok || throw new RecordNotFoundException("Notice {$id} is not for this staff member.");

        try {
            return $this->writeSeen($id, $staffId, $roleId);
        } catch (LockTimeoutException) {
            return false; // the same person's other OK is writing the row right now
        }
    }

    private function writeSeen(int $id, int $staffId, int $roleId): bool
    {
        return Cache::lock("notification-seen:{$id}:{$staffId}", 10)->block(5, function () use ($id, $staffId, $roleId) {
            if (DB::table('display_notification')->where('notification_id', $id)->where('staff_id', $staffId)->where('viewed', 1)->exists()) {
                return false;
            }
            LegacyIds::insert('display_notification', 'display_notification_id', fn (int $rowId) => DB::table('display_notification')->insert([
                'display_notification_id' => $rowId, 'staff_id' => $staffId, 'role_id' => $roleId, 'notification_id' => $id,
                'viewed' => 1, 'added_date' => now()->format('Y-m-d H:i:s'),
            ]));

            return true;
        });
    }

    /** A stored file is removed again when the database write fails, so no orphan is left behind. */
    private function keepFileOnlyIfSaved(?string $stored, callable $write): mixed
    {
        try {
            return $write();
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->delete(self::DOCUMENTS, $stored);
            }

            throw $e;
        }
    }
}
