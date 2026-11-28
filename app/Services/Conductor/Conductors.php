<?php

namespace App\Services\Conductor;

use App\Services\Continue\ContinueRequests;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Conductor writes in CI3's row shapes (CI3 Conductor: saveconductor, updateconductor, save_conductor_discontinue,
 * delete_conductor_status): one Aadhaar number once among conductors not deleted (CI3 checked on add only; an edit may
 * keep its own), documents kept unless replaced, discontinue with a reason, delete only marks (CN4). CI3's stored seat
 * counts are not written (CN3).
 */
class Conductors
{
    /** The person fields a form sends (CI3's columns). */
    public const FIELDS = ['zone_id', 'academy_id', 'conductor_adhaar_number', 'conductor_name', 'conductor_father_name', 'conductor_age', 'gender',
        'conductor_mobile_number', 'conductor_address'];

    public function __construct(private readonly ContinueRequests $continue) {}

    /**
     * @param  array<string, mixed>  $f  FIELDS
     * @param  array<string, string>  $files  document column => stored file name
     */
    public function add(array $f, array $files, int $by): int
    {
        return $this->withAadhaarLock(fn () => DB::transaction(function () use ($f, $files, $by) {
            $this->refuseTakenAadhaar((string) $f['conductor_adhaar_number'], null);

            return (int) DB::table('conductor')->insertGetId($this->values($f) + $files
                + ['character_certificate' => '', 'conductor_performa' => '', 'gate_entry' => '', 'conductor_adhaar_document' => '']
                + ['assign_conductor' => 0, 'conductor_approval_status' => 0, 'created_by' => $by, 'added_date' => now()->format('Y-m-d H:i:s'), 'status' => 1], 'conductor_id');
        }));
    }

    /** @param array<string, string> $files only the documents replaced */
    public function update(int $id, array $f, array $files): void
    {
        $this->withAadhaarLock(fn () => DB::transaction(function () use ($id, $f, $files) {
            $row = $this->locked($id);
            if ((int) $row->is_deleted === 1) {
                throw new ConductorRefused('This conductor is deleted.');
            }
            if (trim((string) $f['conductor_adhaar_number']) !== trim((string) $row->conductor_adhaar_number)) {
                $this->refuseTakenAadhaar((string) $f['conductor_adhaar_number'], $id);
            }
            DB::table('conductor')->where('conductor_id', $id)->update($this->values($f) + $files);
        }));
    }

    /** CI3 save_conductor_discontinue: status 0 with the reason and date; a pending continue request can no longer apply. CI3 keeps the vehicle link. */
    public function discontinue(int $id, string $reason, int $by): void
    {
        DB::transaction(function () use ($id, $reason) {
            $row = $this->locked($id);
            if ((int) $row->status !== 1 || (int) $row->is_deleted === 1) {
                throw new ConductorRefused('Only an active conductor can be discontinued.');
            }
            DB::table('conductor')->where('conductor_id', $id)->update(['status' => 0, 'discontinue_reason' => mb_substr(trim($reason), 0, 100),
                'discontinue_date' => now()->format('Y-m-d H:i:s')]);
            $this->continue->cancelPending('conductor', $id);
        });
    }

    /**
     * CN4: an unapproved conductor is marked deleted with the remark (and discontinued, so CI3's active list no longer
     * shows him); every contract vehicle that has him is freed and logged.
     */
    public function delete(int $id, string $remark, int $by): void
    {
        DB::transaction(function () use ($id, $remark, $by) {
            $row = $this->locked($id);
            if ((int) $row->is_deleted === 1) {
                throw new ConductorRefused('This conductor is already deleted.');
            }
            if ((int) $row->conductor_approval_status === 1) {
                throw new ConductorRefused('An approved conductor cannot be deleted; discontinue him instead.');
            }
            $now = now()->format('Y-m-d H:i:s');
            DB::table('conductor')->where('conductor_id', $id)->update(['is_deleted' => 1, 'delete_remark' => mb_substr(trim($remark), 0, 255), 'status' => 0]
                + ((int) $row->status === 1 ? ['discontinue_date' => $now] : []));
            foreach (DB::table('vehicle')->where('vehicle_type', 2)->where('conductor_id', $id)->lockForUpdate()->get(['vehicle_id', 'academy_id', 'zone_id']) as $vehicle) {
                $this->continue->unassign('conductor', $id, $vehicle, $by, $now);
            }
            $this->continue->cancelPending('conductor', $id, 'Record deleted');
        });
    }

    public function aadhaarTaken(string $aadhaar, ?int $except): bool
    {
        return DB::table('conductor')->where('conductor_adhaar_number', trim($aadhaar))
            ->where(fn ($w) => $w->whereNull('is_deleted')->orWhere('is_deleted', 0))
            ->when($except !== null, fn ($q) => $q->where('conductor_id', '!=', $except))->exists();
    }

    /** @return array<string, mixed> */
    private function values(array $f): array
    {
        $row = [];
        foreach (self::FIELDS as $field) {
            $row[$field] = in_array($field, ['zone_id', 'academy_id'], true) ? (int) $f[$field] : trim((string) ($f[$field] ?? ''));
        }

        return $row;
    }

    private function refuseTakenAadhaar(string $aadhaar, ?int $except): void
    {
        if ($this->aadhaarTaken($aadhaar, $except)) {
            throw new ConductorRefused('Another conductor already has this Aadhaar number.');
        }
    }

    private function locked(int $id): object
    {
        return DB::table('conductor')->where('conductor_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
    }

    /**
     * Saves take turns on the Aadhaar check (a named lock held until the transaction inside has committed): the column
     * has no unique index, so two saves of one number at once could both find it free.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function withAadhaarLock(callable $work): mixed
    {
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 5) AS got', ['conductor-aadhaar'])->got !== 1) {
            throw new ConductorRefused('Another save is in progress; try again in a moment.');
        }
        try {
            return $work();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', ['conductor-aadhaar']);
        }
    }
}
