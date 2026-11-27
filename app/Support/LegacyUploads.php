<?php

namespace App\Support;

use App\Rules\AllowedDocument;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files shared with CI3 (the legacy_uploads disk): CI3's S3 bucket under uploads/<folder>/ when CI3 stores uploads
 * in S3 (LEGACY_UPLOADS_DRIVER=s3, set by php artisan legacy:s3-config --from-legacy), else its assets/uploads folder.
 *  - store(): CI3's name style (<unix time>.<ext>, or <unix time>_<original name>), the name claimed by creating the
 *    file exclusively (fopen 'x') so two requests, or CI3 and Laravel, never write the same file;
 *  - path(): a stored name only when it cannot point elsewhere (no separators, no leading dot, no "..");
 *  - response(): the file with a content type fixed by its extension; PDFs and images inline, Office files as a
 *    download; anything else (an old CI3 upload of another type) is not served.
 * Uploads must already have passed AllowedDocument.
 */
final class LegacyUploads
{
    /** Extension => content type. */
    public const TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /**
     * More types a caller may allow for its own folder (store()'s $extra): only Notification Management's WhatsApp
     * attachments (images, videos) and bulk documents (CI3's list) use them, and Tasks' GIF / MP4 files, which response()
     * serves when the caller names them.
     */
    public const EXTRA_TYPES = [
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'bmp' => 'image/bmp',
        'mp4' => 'video/mp4',
        '3gp' => 'video/3gpp',
        'mov' => 'video/quicktime',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'zip' => 'application/zip',
        'txt' => 'text/plain',
    ];

    public const INLINE = ['pdf', 'jpg', 'jpeg', 'png'];

    public const MAX_KB = 10240;

    /** Names tried before giving up (<time>.<ext>, <time>_2.<ext>, …). */
    public const MAX_ATTEMPTS = 50;

    public function disk(): Filesystem
    {
        return Storage::disk('legacy_uploads');
    }

    /**
     * @param  list<string>  $extra  keys of EXTRA_TYPES this caller also allows (the caller has checked the content)
     * @return string the stored file name (CI3 keeps only the name in its tables)
     */
    public function store(UploadedFile $file, string $folder, bool $keepName = false, array $extra = []): string
    {
        $extension = AllowedDocument::extension($file);
        $types = self::TYPES + array_intersect_key(self::EXTRA_TYPES, array_flip($extra));
        if (! isset($types[$extension])) {
            throw new InvalidArgumentException("Not an allowed document type: {$extension}");
        }

        $base = (string) now()->timestamp;
        if ($keepName) {
            $original = preg_replace('/[^A-Za-z0-9_-]/', '', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
            $base .= '_'.(substr((string) $original, 0, 60) ?: 'file');
        }

        $s3 = $this->s3();
        if ($s3 === null) {
            $this->disk()->makeDirectory($folder);
        }
        for ($n = 1; $n <= self::MAX_ATTEMPTS; $n++) {
            $name = $n === 1 ? "{$base}.{$extension}" : "{$base}_{$n}.{$extension}";
            if ($s3 !== null) {
                // S3 (CI3's bucket): the name is claimed by a conditional upload that fails if the object exists.
                if (self::claimOnS3($s3['client'], $s3['bucket'], self::s3Key($s3['config'], $folder, $name), $file->getRealPath(), $types[$extension])) {
                    self::forgetStored($folder, $name);

                    return $name;
                }

                continue;
            }

            $path = $this->disk()->path($folder.'/'.$name);
            $target = @fopen($path, 'x');
            if ($target === false) {
                if (file_exists($path)) {
                    continue; // name taken: try the next one
                }
                // Not a name clash (no permission, disk full, missing folder): retrying would never end.
                throw new RuntimeException("Could not store the file in {$folder}: ".(error_get_last()['message'] ?? 'unknown error'));
            }

            $source = fopen($file->getRealPath(), 'r');
            $copied = stream_copy_to_stream($source, $target);
            fclose($source);
            fclose($target);
            if ($copied === false || $copied !== filesize($file->getRealPath())) {
                @unlink($path); // never record a truncated file
                throw new RuntimeException("Could not store the whole file in {$folder}.");
            }
            @chmod($path, 0644);
            self::forgetStored($folder, $name);

            return $name;
        }

        throw new RuntimeException("Could not store the file in {$folder}: no free name after ".self::MAX_ATTEMPTS.' tries.');
    }

    /**
     * Uploads $sourcePath to $key only if no object has that key (If-None-Match: *). True when stored, false when the
     * key exists (412 / 409); any other error stops the upload.
     */
    public static function claimOnS3(S3Client $client, string $bucket, string $key, string $sourcePath, string $contentType): bool
    {
        $body = fopen($sourcePath, 'r');
        try {
            $client->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => $body, 'ContentType' => $contentType, 'IfNoneMatch' => '*']);

            return true;
        } catch (S3Exception $e) {
            if (in_array($e->getStatusCode(), [409, 412], true)) {
                return false;
            }

            throw new RuntimeException('Could not store the file in S3: '.$e->getAwsErrorCode(), previous: $e);
        } finally {
            if (is_resource($body)) {
                fclose($body);
            }
        }
    }

    /** CI3's S3 layout (MY_Upload: prefix "uploads" + the folder under assets/uploads): <root>/<folder>/<name>. */
    public static function s3Key(array $diskConfig, string $folder, string $name): string
    {
        return ltrim(trim((string) ($diskConfig['root'] ?? ''), '/').'/'.trim($folder, '/').'/'.$name, '/');
    }

    /** @return array{client: S3Client, bucket: string, config: array}|null when the shared disk is S3 */
    private function s3(): ?array
    {
        $disk = $this->disk();
        if (! $disk instanceof AwsS3V3Adapter) {
            return null;
        }
        $config = (array) config('filesystems.disks.legacy_uploads');

        return ['client' => $disk->getClient(), 'bucket' => (string) $config['bucket'], 'config' => $config];
    }

    /** The path of a stored file, or null when the name is unsafe or the file is not on this server. */
    public function path(string $folder, ?string $name): ?string
    {
        $name = (string) $name;
        if (! self::safeName($name)) {
            return null;
        }

        return $this->disk()->exists($folder.'/'.$name) ? $folder.'/'.$name : null;
    }

    /**
     * Whether a stored file is there, for display only ("Document: open"): on S3 each check is a request taking about
     * 0.7 s, so the answer is remembered, an hour when the file is there and two minutes when not (CI3 may add it).
     * Store and delete here forget it. Serving and sending always use path(), which asks the disk (performance P9).
     */
    public function isStored(string $folder, ?string $name): bool
    {
        $name = (string) $name;
        if (! self::safeName($name)) {
            return false;
        }
        $key = self::storedKey($folder, $name);
        $known = Cache::get($key);
        if (is_bool($known)) {
            return $known;
        }
        $there = $this->path($folder, $name) !== null;
        Cache::put($key, $there, $there ? 3600 : 120);

        return $there;
    }

    private static function storedKey(string $folder, string $name): string
    {
        return 'legacy-upload-stored:'.sha1($folder.'/'.$name);
    }

    private static function forgetStored(string $folder, string $name): void
    {
        Cache::forget(self::storedKey($folder, $name));
    }

    /**
     * A link to a stored file that works without signing in until it expires (S3: a presigned URL), for a gateway that
     * fetches the file (WhatsApp documents); null when the file is not there or the disk cannot make such links.
     */
    public function temporaryUrl(string $folder, ?string $name, int $minutes): ?string
    {
        $path = $this->path($folder, $name);
        if ($path === null) {
            return null;
        }
        try {
            return $this->disk()->temporaryUrl($path, now()->addMinutes($minutes));
        } catch (RuntimeException) {
            return null; // a local disk: nothing the gateway could reach
        }
    }

    public function delete(string $folder, string $name): void
    {
        if (self::safeName($name)) {
            $this->disk()->delete($folder.'/'.$name);
            self::forgetStored($folder, $name);
        }
    }

    /**
     * @param  list<string>  $extra  keys of EXTRA_TYPES this caller also serves (Tasks: GIF and MP4 proofs, CI3's types);
     *                               images and videos among them are shown inline, the rest downloaded
     */
    public function response(string $folder, ?string $name, string $downloadName, array $extra = []): ?StreamedResponse
    {
        $path = $this->path($folder, $name);
        $extension = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
        $types = self::TYPES + array_intersect_key(self::EXTRA_TYPES, array_flip($extra));
        if ($path === null || ! isset($types[$extension])) {
            return null;
        }
        $inline = in_array($extension, self::INLINE, true) || preg_match('#^(image|video)/#', $types[$extension]) === 1;

        // Slashes are not allowed in a download name (Content-Disposition); the rest is handled by Laravel.
        $downloadName = trim(str_replace(['/', '\\'], '-', $downloadName)) ?: 'document';

        return $this->disk()->response($path, $downloadName.'.'.$extension, [
            'Content-Type' => $types[$extension],
            'X-Content-Type-Options' => 'nosniff',
        ], $inline ? 'inline' : 'attachment');
    }

    /** A plain file name with an extension: no separators of any OS, no leading dot, no "..", no control characters. */
    public static function safeName(string $name): bool
    {
        return $name !== '' && strlen($name) <= 255
            && preg_match('/^[^\/\\\\\x00-\x1f]+\.[A-Za-z0-9]{1,5}$/', $name) === 1
            && ! str_starts_with($name, '.') && ! str_contains($name, '..');
    }
}
