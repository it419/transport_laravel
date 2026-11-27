<?php

namespace App\Services\Formats;

use App\Support\LegacyIds;
use App\Support\LegacyUploads;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes to format_document and its files, ported from CI3 Formats::save_formats / update_formats / change_status.
 * Files live in CI3's assets/uploads/formats/format_doc_document (the legacy_uploads disk), so both apps see them.
 * Differences from CI3: decisions F1–F5 in docs/superpowers/plans/2026-11-11-formats-and-documents.md.
 */
final class FormatDocuments
{
    public const FOLDER = 'formats/format_doc_document';

    /** @see LegacyUploads::TYPES (PDF and images open in the browser; Word and Excel download: decision F7) */
    public const TYPES = LegacyUploads::TYPES;

    public const INLINE = LegacyUploads::INLINE;

    public const MAX_KB = LegacyUploads::MAX_KB;

    public function create(string $name, UploadedFile $file, int $staffId): int
    {
        $stored = $this->store($file);

        try {
            return LegacyIds::insert('format_document', 'format_id', fn (int $id) => DB::table('format_document')->insert([
                'format_id' => $id,
                'format_name' => trim($name),
                'format_doc_document' => $stored,
                'created_by' => (string) $staffId,
                'added_date' => now()->toDateString(),
                'status' => '1',
            ]));
        } catch (Throwable $e) {
            $this->disk()->delete(self::FOLDER.'/'.$stored); // no file without a row

            throw $e;
        }
    }

    public function update(int $id, string $name, ?UploadedFile $file): void
    {
        $this->activeOrFail($id);

        // F5: keep created_by and added_date; a replaced file stays on disk (CI3 and old links may still use it).
        DB::table('format_document')->where('format_id', $id)->update(array_filter([
            'format_name' => trim($name),
            'format_doc_document' => $file ? $this->store($file) : null,
            'updated_date' => now()->toDateString(),
        ], fn ($value) => $value !== null));
    }

    public function deactivate(int $id): void
    {
        $this->activeOrFail($id);
        DB::table('format_document')->where('format_id', $id)->update(['status' => '0']);
    }

    /** The file's path on the legacy_uploads disk, or null when the row has none or it is not on this server. */
    public function documentPath(object $row): ?string
    {
        $name = self::documentName($row);

        return $name === null ? null : app(LegacyUploads::class)->path(self::FOLDER, $name);
    }

    /** For display only ("Open document"): remembered, not asked of S3 on every render (LegacyUploads::isStored, P9). */
    public function hasStoredDocument(object $row): bool
    {
        $name = self::documentName($row);

        return $name !== null && app(LegacyUploads::class)->isStored(self::FOLDER, $name);
    }

    /**
     * Only names shaped like the ones CI3 and this app write (1753079564.pdf, 1794373200_2.xlsx): no separators of any
     * OS, no dots but the extension's, so a crafted value can never point elsewhere on the shared disk.
     */
    private static function documentName(object $row): ?string
    {
        $name = (string) $row->format_doc_document;

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9_]*\.[A-Za-z0-9]{1,5}$/', $name) === 1 ? $name : null;
    }

    /** False for rows without a file, including "0" and "", which CI3 stored when an upload failed. */
    public static function hasFile(object $row): bool
    {
        return str_contains((string) $row->format_doc_document, '.');
    }

    public function disk(): Filesystem
    {
        return app(LegacyUploads::class)->disk();
    }

    /** CI3 names these files <unix time>.<ext> (F2); LegacyUploads claims the name exclusively. */
    private function store(UploadedFile $file): string
    {
        return app(LegacyUploads::class)->store($file, self::FOLDER);
    }

    private function activeOrFail(int $id): void
    {
        if (! DB::table('format_document')->where('format_id', $id)->where('status', '1')->exists()) {
            throw new RecordNotFoundException("Format {$id} not found.");
        }
    }
}
