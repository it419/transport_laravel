<?php

namespace App\Services\Notice;

use App\Queries\Notice\NoticeQuery;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Notices in CI3's issuenotice table, in the shape CI3's save_issue_notice writes: a staff notice has the staff
 * member's role in `id` and vendor_id 0; a vendor notice has `id` and staff_id 0; updated_date is left to MySQL (CI3).
 * Edits keep the creator and the document unless a new one is given, and are recorded field by field in
 * lv_notice_changes (IN4); deleting sets status 0 and is recorded too (IN5).
 */
final class Notices
{
    public const DOCUMENTS = 'issuenotice/notice_document';

    private const CHANGES = 'lv_notice_changes';

    public function __construct(private readonly LegacyUploads $uploads) {}

    /** @param array{kind: string, person_id: int, notice_type: string, description: string} $f */
    public function create(array $f, UploadedFile $document, int $staffId): int
    {
        $stored = $this->uploads->store($document, self::DOCUMENTS);

        return $this->keepFileOnlyIfSaved($stored, fn () => (int) DB::table('issuenotice')->insertGetId(self::columns($f) + [
            'notice_document' => $stored, 'added_date' => now()->format('Y-m-d'), 'created_by' => $staffId, 'status' => 1,
        ], 'notice_id'));
    }

    /** @return bool whether anything changed (nothing is written or recorded otherwise) */
    public function update(int $id, array $f, ?UploadedFile $document, int $staffId): bool
    {
        $stored = $document ? $this->uploads->store($document, self::DOCUMENTS) : null;

        return $this->keepFileOnlyIfSaved($stored, fn () => DB::transaction(function () use ($id, $f, $stored, $staffId) {
            $old = $this->active($id);
            $new = self::columns($f) + ($stored !== null ? ['notice_document' => $stored] : []);
            $changes = $this->changes($old, $new);
            if ($changes === []) {
                return false;
            }
            DB::table('issuenotice')->where('notice_id', $id)->update($new + ['updated_date' => now()->format('Y-m-d')]);
            $this->record($id, 'edited', $changes, null, $staffId);

            return true;
        }));
    }

    public function delete(int $id, int $staffId, ?string $remarks): void
    {
        DB::transaction(function () use ($id, $staffId, $remarks) {
            $this->active($id);
            DB::table('issuenotice')->where('notice_id', $id)->update(['status' => 0, 'updated_date' => now()->format('Y-m-d')]);
            $this->record($id, 'deleted', null, $remarks, $staffId);
        });
    }

    private function active(int $id): object
    {
        return DB::table('issuenotice')->where('notice_id', $id)->where('status', 1)->lockForUpdate()->first()
            ?? throw new RecordNotFoundException("Notice {$id} is not active.");
    }

    private static function columns(array $f): array
    {
        $staff = $f['kind'] === 'Staff';

        return [
            'staff_type' => $staff ? 'Staff' : 'Vendor',
            'id' => $staff ? (int) DB::table('staff')->where('staff_id', $f['person_id'])->value('role_id') : 0,
            'staff_id' => $staff ? (int) $f['person_id'] : 0,
            'vendor_id' => $staff ? 0 : (int) $f['person_id'],
            'notice_type' => $f['notice_type'],
            'description' => trim($f['description']),
        ];
    }

    /** @return array<string, array{0: string, 1: string}> label => [old, new], as people read them */
    private function changes(object $old, array $new): array
    {
        $changes = [];
        // Compared by id (two people can share a name); recorded with the username or PAN that tells them apart.
        $person = function (string $type, int $staff, int $vendor): string {
            if ($type === 'Vendor') {
                $v = DB::table('vendor')->where('vendor_id', $vendor)->first(['vendor_name', 'pan_no']);

                return 'Vendor: '.trim((string) $v?->vendor_name).(trim((string) $v?->pan_no) !== '' ? ' ('.trim($v->pan_no).')' : '');
            }
            $s = DB::table('staff')->where('staff_id', $staff)->first(['first_name', 'last_name', 'username']);

            return 'Staff: '.trim(trim((string) $s?->first_name).' '.trim((string) $s?->last_name)).(trim((string) $s?->username) !== '' ? ' ('.trim($s->username).')' : '');
        };
        if ((string) $old->staff_type !== $new['staff_type'] || (int) $old->staff_id !== $new['staff_id'] || (int) $old->vendor_id !== $new['vendor_id']) {
            $changes['Issued to'] = [$person((string) $old->staff_type, (int) $old->staff_id, (int) $old->vendor_id), $person($new['staff_type'], $new['staff_id'], $new['vendor_id'])];
        }
        if ((string) $old->notice_type !== $new['notice_type']) {
            $changes['Notice type'] = [NoticeQuery::TYPES[$old->notice_type] ?? (string) $old->notice_type, NoticeQuery::TYPES[$new['notice_type']] ?? $new['notice_type']];
        }
        if (trim((string) $old->description) !== $new['description']) {
            $changes['Description'] = [trim((string) $old->description), $new['description']];
        }
        if (isset($new['notice_document'])) {
            $changes['Document'] = [(string) $old->notice_document !== '' ? 'the previous file' : 'none', 'a new file'];
        }

        return $changes;
    }

    private function record(int $id, string $action, ?array $changes, ?string $remarks, int $staffId): void
    {
        $remarks = trim((string) $remarks);
        DB::table(self::CHANGES)->insert(['notice_id' => $id, 'action' => $action, 'changes' => $changes === null ? null : json_encode($changes, JSON_UNESCAPED_UNICODE),
            'remarks' => $remarks === '' ? null : mb_substr($remarks, 0, 500), 'staff_id' => $staffId, 'created_at' => now()->format('Y-m-d H:i:s')]);
    }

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
