<?php

namespace App\Services\Tour;

use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes to tour, ported from CI3 Specialtour::save_tour / update_tour / change_status. Dates are stored as CI3's
 * datepicker wrote them (mm/dd/yyyy, ST4); documents go to CI3's tour_document folder with CI3's name (<unix time>.<ext>,
 * ST6). Approved tours are read-only (ST2): every write checks the row again at the moment of writing.
 *
 * $fields: academy_id, from_date and to_date (Y-m-d), type_id, from_tour, to_tour, distance, vehicle_no, seat_capacity,
 * vendor, vendor_contact, vendor_bank_id, vendor_account, vendor_ifsc, vendor_branch, amount, remarks (already validated).
 */
final class Tours
{
    public const DOCUMENTS = 'tour_document';

    public function __construct(private readonly LegacyUploads $uploads) {}

    public function create(array $fields, UploadedFile $document, int $staffId): int
    {
        $stored = $this->uploads->store($document, self::DOCUMENTS);

        return $this->keepFileOnlyIfSaved($stored, fn () => (int) DB::table('tour')->insertGetId(self::columns($fields) + [
            'tour_document' => $stored,
            'created_by' => $staffId,
            'added_date' => now()->toDateString(),
            'status' => 1,
            'approved' => 0,
        ], 'tour_id'));
    }

    /** Unlike CI3, the dates are saved, and the creator and (when no new file comes) the document are kept. */
    public function update(int $id, array $fields, ?UploadedFile $document): void
    {
        $this->waitingOrFail($id);
        $stored = $document ? $this->uploads->store($document, self::DOCUMENTS) : null;

        // The old document stays on disk: CI3 and old links may still use it.
        $this->keepFileOnlyIfSaved($stored, function () use ($id, $fields, $stored) {
            $changed = DB::table('tour')->where('tour_id', $id)->where('status', 1)->where('approved', 0) // still waiting at the moment of writing
                ->update(self::columns($fields) + ($stored !== null ? ['tour_document' => $stored] : []) + ['updated_date' => now()->toDateString()]);
            // MariaDB counts only changed rows: a save without changes is still a save if the tour is still waiting.
            if ($changed === 0) {
                $this->waitingOrFail($id);
            }
        });
    }

    /** Removes a tour waiting for approval (CI3's change_status link: status 0). */
    public function remove(int $id): void
    {
        $removed = DB::table('tour')->where('tour_id', $id)->where('status', 1)->where('approved', 0)
            ->update(['status' => 0, 'updated_date' => now()->toDateString()]);
        if ($removed !== 1) {
            throw new RecordNotFoundException("Tour {$id} is approved or already removed.");
        }
    }

    private static function columns(array $f): array
    {
        $date = fn (string $ymd) => Carbon::createFromFormat('!Y-m-d', $ymd)->format('m/d/Y');

        return [
            'academy_id' => (int) $f['academy_id'],
            'from_date' => $date($f['from_date']),
            'to_date' => $date($f['to_date']),
            'type_id' => (int) $f['type_id'],
            'from_tour' => trim($f['from_tour']),
            'to_tour' => trim($f['to_tour']),
            'distance' => trim($f['distance']),
            'vehicle_no' => trim($f['vehicle_no']),
            'seat_capacity' => trim($f['seat_capacity']),
            'vendor' => trim($f['vendor']),
            'vendor_contact' => trim($f['vendor_contact']),
            'vendor_bank_id' => (string) (int) $f['vendor_bank_id'],
            'vendor_account' => trim($f['vendor_account']),
            'vendor_ifsc' => strtoupper(trim($f['vendor_ifsc'])),
            'vendor_branch' => trim($f['vendor_branch']),
            'amount' => trim($f['amount']),
            'remarks' => trim($f['remarks']),
        ];
    }

    private function waitingOrFail(int $id): void
    {
        if (! DB::table('tour')->where('tour_id', $id)->where('status', 1)->where('approved', 0)->exists()) {
            throw new RecordNotFoundException("Tour {$id} is approved or removed.");
        }
    }

    /** Runs the write; if it fails, the file just stored is removed, so there is never a file without a row. */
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
