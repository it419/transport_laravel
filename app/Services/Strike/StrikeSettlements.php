<?php

namespace App\Services\Strike;

use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes to strike_settlement, ported from CI3 Strikesettlement::save_strike_settlement /
 * update_strike_settlement / resolve_strike_settlement. Files go to CI3's folders with CI3's name style
 * (<unix time>_<original name>), reduced to safe characters (decision S2). Resolved strikes are read-only (S6).
 */
final class StrikeSettlements
{
    public const DOCUMENTS = 'strikesettlement/document';

    public const SETTLEMENTS = 'strikesettlement/settlement_document';

    public function __construct(private readonly LegacyUploads $uploads)
    {
    }

    public function create(int $zoneId, int $academyId, string $incidentDate, string $description, ?UploadedFile $document, int $staffId): int
    {
        $stored = $document ? $this->uploads->store($document, self::DOCUMENTS, keepName: true) : null;

        return $this->keepFileOnlyIfSaved(self::DOCUMENTS, $stored, fn () => (int) DB::table('strike_settlement')->insertGetId([
            'zone_id' => $zoneId,
            'academy_id' => $academyId,
            'incident_date' => $incidentDate,
            'description' => trim($description),
            'document' => $stored,
            'status' => 1,
            'added_date' => now()->format('Y-m-d H:i:s'),
            'created_by' => $staffId,
        ], 'settlement_id'));
    }

    public function update(int $id, int $zoneId, int $academyId, string $incidentDate, string $description, ?UploadedFile $document): void
    {
        $this->pendingOrFail($id);
        $stored = $document ? $this->uploads->store($document, self::DOCUMENTS, keepName: true) : null;

        // The old document stays on disk: CI3 and old links may still use it. The row is locked and checked again
        // in the same transaction as the write, so a strike resolved meanwhile is never changed (S6).
        $this->keepFileOnlyIfSaved(self::DOCUMENTS, $stored, fn () => DB::transaction(function () use ($id, $zoneId, $academyId, $incidentDate, $description, $stored) {
            DB::table('strike_settlement')->where('settlement_id', $id)->lockForUpdate()->first(['settlement_id']);
            $this->pendingOrFail($id);

            return DB::table('strike_settlement')->where('settlement_id', $id)->where('resolved_status', 0)->update(array_filter([
                'zone_id' => $zoneId,
                'academy_id' => $academyId,
                'incident_date' => $incidentDate,
                'description' => trim($description),
                'document' => $stored,
                'updated_date' => now()->format('Y-m-d H:i:s'),
            ], fn ($value) => $value !== null));
        }));
    }

    public function resolve(int $id, string $remarks, UploadedFile $settlementDocument, int $staffId): void
    {
        $this->pendingOrFail($id);
        $stored = $this->uploads->store($settlementDocument, self::SETTLEMENTS, keepName: true);

        $this->keepFileOnlyIfSaved(self::SETTLEMENTS, $stored, fn () => DB::table('strike_settlement')
            ->where('settlement_id', $id)->where('resolved_status', 0) // still pending at the moment of writing
            ->update([
                'resolved_status' => 1,
                'resolved_remarks' => trim($remarks),
                'settlement_document' => $stored,
                'resolved_date' => now()->format('Y-m-d H:i:s'),
                'resolved_by' => $staffId,
            ]) === 1 ?: throw new RecordNotFoundException("Strike {$id} was resolved meanwhile."));
    }

    private function pendingOrFail(int $id): void
    {
        $pending = DB::table('strike_settlement')->where('settlement_id', $id)->where('status', 1)->where('resolved_status', 0)->exists();
        if (! $pending) {
            throw new RecordNotFoundException("No pending strike {$id}.");
        }
    }

    /** Runs the write; if it fails, the file just stored is removed, so there is never a file without a row. */
    private function keepFileOnlyIfSaved(string $folder, ?string $stored, callable $write): mixed
    {
        try {
            return $write();
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->delete($folder, $stored);
            }

            throw $e;
        }
    }
}
