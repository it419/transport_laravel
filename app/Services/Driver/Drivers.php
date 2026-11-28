<?php

namespace App\Services\Driver;

use App\Services\Continue\ContinueRequests;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Driver writes in CI3's row shapes (CI3 Driver: savedriver, updatedriver, updateDriverDetail, save_driver_discontinue,
 * delete_driver_status): the licence details come from the lookup (DR1), one licence number once among drivers not
 * deleted, compared without spaces, dashes or case (CI3 checked on add only; review C6), an edit changes what CI3's edit
 * changed, documents kept unless replaced; each changed field is recorded, and an edit (not a Fetch) sends an approved
 * driver back for approval (review C1); discontinue with a reason, delete only marks. CI3's stored seat counts are not
 * written.
 */
class Drivers
{
    /** The licence lookup's columns (LicenceClient). */
    public const LOOKUP = ['driver_client_id', 'license_number', 'state', 'name', 'permanent_address', 'permanent_zip', 'temporary_address', 'temporary_zip',
        'citizenship', 'ola_name', 'ola_code', 'gender', 'father_or_husband_name', 'dob', 'doe', 'transport_doe', 'doi', 'transport_doi', 'profile_image',
        'has_image', 'blood_group', 'vehicle_classes', 'initial_doi'];

    /** The lookup's date columns (yyyy-mm-dd text). */
    public const DATES = ['dob', 'doe', 'transport_doe', 'doi', 'transport_doi', 'initial_doi'];

    /** What CI3's edit form changed. */
    public const EDITABLE = ['zone_id', 'academy_id', 'transport_doe', 'contact_number', 'adhaar_number'];

    public function __construct(private readonly ContinueRequests $continue) {}

    /**
     * @param  array{zone_id: int, academy_id: int, contact_number: string, adhaar_number: string}  $f
     * @param  array<string, string>  $lookup  the licence lookup's columns
     * @param  array<string, string>  $files  document column => stored file name
     */
    public function add(array $f, array $lookup, array $files, int $by): int
    {
        return $this->withLicenceLock(fn () => DB::transaction(function () use ($f, $lookup, $files, $by) {
            $this->refuseTakenLicence((string) ($lookup['license_number'] ?? ''), null);
            $row = $this->lookupValues($lookup) + [
                'zone_id' => (int) $f['zone_id'], 'academy_id' => (int) $f['academy_id'],
                'contact_number' => trim((string) $f['contact_number']), 'adhaar_number' => trim((string) $f['adhaar_number']),
            ] + $files + ['dl_document' => '', 'adhaar_document' => '', 'police_verification_document' => '', 'driver_performa' => '', 'gate_entry' => '',
                'any_other_driver_document' => '', 'assign_driver' => 0, 'driver_approval_status' => 0, 'continue_count' => 0, 'created_by' => $by,
                'added_date' => now()->format('Y-m-d H:i:s'), 'status' => 1];

            return (int) DB::table('driver')->insertGetId($row, 'driver_id');
        }));
    }

    /** CI3 updatedriver: zone, academy, transport validity, mobile, Aadhaar and the documents replaced. */
    public function update(int $id, array $f, array $files, int $by): void
    {
        DB::transaction(function () use ($id, $f, $files, $by) {
            $row = $this->locked($id);
            if ((int) $row->is_deleted === 1) {
                throw new DriverRefused('This driver is deleted.');
            }
            $values = [];
            foreach (self::EDITABLE as $field) {
                $values[$field] = in_array($field, ['zone_id', 'academy_id'], true) ? (int) $f[$field] : trim((string) ($f[$field] ?? ''));
            }
            $values += $files;
            if (RecordChanges::diff('driver', $id, (array) $row, $values, RecordChanges::EDIT, $by) === []) {
                return;
            }
            if ((int) $row->driver_approval_status === 1) {
                // C1: what was approved has changed; it is approved again by CI3's roles
                $values['driver_approval_status'] = 0;
                RecordChanges::record('driver', $id, 'driver_approval_status', '1', '0', RecordChanges::EDIT, $by);
            }
            DB::table('driver')->where('driver_id', $id)->update($values);
        });
    }

    /**
     * CI3 updateDriverDetail ("Fetch API"): the licence details as the lookup gives them now, each change recorded. The
     * approval stays: the details come from the licence record, not from the person editing.
     */
    public function refresh(int $id, array $lookup, int $by): void
    {
        $this->withLicenceLock(fn () => DB::transaction(function () use ($id, $lookup, $by) {
            $row = $this->locked($id);
            // D3: the reply must be about this licence; what it leaves out (or gives in a wrong shape) stays as stored
            if (self::licenceKey((string) ($lookup['license_number'] ?? '')) !== self::licenceKey((string) $row->license_number)) {
                throw new DriverRefused('The licence service answered for another licence number; nothing was changed.');
            }
            $values = array_filter(array_intersect_key($this->lookupValues($lookup), $lookup), fn ($v) => $v !== '');
            unset($values['license_number']); // the same number, kept as saved
            // the photo is recorded as changed, not copied (about 10 KB of base64)
            $changed = RecordChanges::diff('driver', $id, array_diff_key((array) $row, ['profile_image' => 1]), array_diff_key($values, ['profile_image' => 1]),
                RecordChanges::FETCH, $by);
            if (isset($values['profile_image']) && (string) $row->profile_image !== $values['profile_image']) {
                RecordChanges::record('driver', $id, 'profile_image', '(photo)', '(new photo)', RecordChanges::FETCH, $by);
                $changed[] = 'profile_image';
            }
            if ($changed !== []) {
                DB::table('driver')->where('driver_id', $id)->update($values);
            }
        }));
    }

    public function discontinue(int $id, string $reason, int $by): void
    {
        DB::transaction(function () use ($id, $reason) {
            $row = $this->locked($id);
            if ((int) $row->status !== 1 || (int) $row->is_deleted === 1) {
                throw new DriverRefused('Only an active driver can be discontinued.');
            }
            DB::table('driver')->where('driver_id', $id)->update(['status' => 0, 'discontinue_reason' => mb_substr(trim($reason), 0, 100),
                'discontinue_date' => now()->format('Y-m-d H:i:s')]);
            $this->continue->cancelPending('driver', $id);
        });
    }

    /** Only an unapproved driver: marked deleted with the remark (and discontinued), freed from his contract vehicles (logged). */
    public function delete(int $id, string $remark, int $by, bool $mayDiscontinue = false): void
    {
        DB::transaction(function () use ($id, $remark, $by, $mayDiscontinue) {
            $row = $this->locked($id);
            if ((int) $row->is_deleted === 1) {
                throw new DriverRefused('This driver is already deleted.');
            }
            // D2: once approved (an edit sent him back) or while a vehicle has him, only who may discontinue deletes
            if (! $mayDiscontinue && ($this->wasApproved($id) || DB::table('vehicle')->where('vehicle_type', 2)->where('driver_id', $id)->where('assign_driver', 1)->exists())) {
                throw new DriverRefused('This driver was approved or is on a vehicle: only someone who may discontinue him can delete him.');
            }
            if ((int) $row->driver_approval_status === 1) {
                throw new DriverRefused('An approved driver cannot be deleted; discontinue him instead.');
            }
            $now = now()->format('Y-m-d H:i:s');
            DB::table('driver')->where('driver_id', $id)->update(['is_deleted' => 1, 'delete_remark' => mb_substr(trim($remark), 0, 255), 'status' => 0]
                + ((int) $row->status === 1 ? ['discontinue_date' => $now] : []));
            foreach (DB::table('vehicle')->where('vehicle_type', 2)->where('driver_id', $id)->lockForUpdate()->get(['vehicle_id', 'academy_id', 'zone_id']) as $vehicle) {
                $this->continue->unassign('driver', $id, $vehicle, $by, $now);
            }
            $this->continue->cancelPending('driver', $id, 'Record deleted');
        });
    }

    /** C6: compared without spaces, dashes or case, so "PB01 2020 0001" and "pb01-2020-0001" are one number. */
    public function licenceTaken(string $licence, ?int $except): bool
    {
        return self::licenceKey($licence) !== '' && DB::table('driver')
            ->whereRaw("UPPER(REPLACE(REPLACE(license_number, ' ', ''), '-', '')) = ?", [self::licenceKey($licence)])
            ->where(fn ($w) => $w->whereNull('is_deleted')->orWhere('is_deleted', 0))
            ->when($except !== null, fn ($q) => $q->where('driver_id', '!=', $except))->exists();
    }

    public static function licenceKey(string $licence): string
    {
        return strtoupper(str_replace([' ', '-'], '', trim($licence)));
    }

    /**
     * The lookup's columns, cleaned (D3): text trimmed and cut to the column's 255 characters, a date kept only when it
     * is a real yyyy-mm-dd date, the photo only when it is base64; anything else ''.
     *
     * @return array<string, string>
     */
    private function lookupValues(array $lookup): array
    {
        $values = [];
        foreach (self::LOOKUP as $column) {
            $value = trim((string) ($lookup[$column] ?? ''));
            $values[$column] = match (true) {
                $column === 'profile_image' => base64_decode($value, true) !== false ? $value : '',
                in_array($column, self::DATES, true) => self::isDate($value) ? $value : '',
                default => mb_substr($value, 0, 255),
            };
        }

        return $values;
    }

    private static function isDate(string $value): bool
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $day !== false && $day->format('Y-m-d') === $value;
    }

    private function refuseTakenLicence(string $licence, ?int $except): void
    {
        if (trim($licence) === '') {
            throw new DriverRefused('Look the licence up first.');
        }
        if ($this->licenceTaken($licence, $except)) {
            throw new DriverRefused('Another driver already has this licence number.');
        }
    }

    private function wasApproved(int $id): bool
    {
        return DB::table(RecordChanges::TABLE)->where('record_table', 'driver')->where('record_id', $id)->where('field', 'driver_approval_status')
            ->where('old_value', '1')->exists();
    }

    private function locked(int $id): object
    {
        return DB::table('driver')->where('driver_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function withLicenceLock(callable $work): mixed
    {
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 5) AS got', ['driver-licence'])->got !== 1) {
            throw new DriverRefused('Another save is in progress; try again in a moment.');
        }
        try {
            return $work();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', ['driver-licence']);
        }
    }
}
