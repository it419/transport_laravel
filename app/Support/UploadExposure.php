<?php

namespace App\Support;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use RuntimeException;

/**
 * Whether uploaded files (vendor PAN, Aadhaar and bank papers, task proofs …) could be fetched without signing in
 * (security review S5). They are stored under guessable names (<unix time>.<ext>), so they must not sit in a folder the
 * web server serves, and an S3 bucket must block public access. Production refuses the first at start-up (guard());
 * `php artisan uploads:check` reports both.
 */
final class UploadExposure
{
    /** Parent folders checked for a web root (an index.php: CI3's front controller, or any other site). */
    private const LEVELS = 6;

    /** Why the local upload folder is reachable over the web, or null when it is not (or uploads go to S3). */
    public static function localProblem(): ?string
    {
        $disk = (array) config('filesystems.disks.legacy_uploads');
        if (($disk['driver'] ?? null) !== 'local' || config('legacy.uploads_not_served')) {
            return null;
        }
        $root = (string) ($disk['root'] ?? '');
        $dir = realpath($root) ?: $root;
        for ($i = 0; $i < self::LEVELS && $dir !== '' && dirname($dir) !== $dir; $i++) {
            $dir = dirname($dir);
            if (is_file($dir.DIRECTORY_SEPARATOR.'index.php')) {
                return "Uploads are stored in {$root}, inside {$dir}, a folder served by the web server (it holds index.php): "
                    .'anyone could fetch a file by its name without signing in. Use S3 (LEGACY_UPLOADS_DRIVER=s3, as CI3) '
                    .'or a folder outside the web root; if the web server is set to refuse that folder, set LEGACY_UPLOADS_NOT_SERVED=true.';
            }
        }

        return null;
    }

    /** Production does not start with uploads in a served folder. Called from AppServiceProvider::boot(). */
    public static function guard(): void
    {
        if (app()->environment('production') && ($problem = self::localProblem()) !== null) {
            throw new RuntimeException($problem);
        }
    }

    /**
     * Whether the S3 bucket's files are public, read from S3 (two read-only requests). Problems: they are, or could be
     * made so, or it could not be read. Warnings: a public bucket policy that RestrictPublicBuckets is overriding (no
     * file is public now, but one switch would make every file public; on 2026-11-28 the live bucket was like this and
     * an anonymous HEAD got 403).
     *
     * @return array{problems: list<string>, warnings: list<string>}
     */
    public static function s3Report(S3Client $client, string $bucket): array
    {
        $problems = $warnings = [];
        $restricted = false;
        try {
            $block = (array) ($client->getPublicAccessBlock(['Bucket' => $bucket])['PublicAccessBlockConfiguration'] ?? []);
            foreach (['BlockPublicAcls', 'IgnorePublicAcls', 'BlockPublicPolicy', 'RestrictPublicBuckets'] as $setting) {
                if (($block[$setting] ?? false) !== true) {
                    $problems[] = "The bucket's {$setting} is off: files could be made public.";
                }
            }
            $restricted = ($block['RestrictPublicBuckets'] ?? false) === true;
        } catch (S3Exception $e) {
            $problems[] = $e->getAwsErrorCode() === 'NoSuchPublicAccessBlockConfiguration'
                ? 'The bucket has no public access block: a file or the bucket can be made public.'
                : 'The public access block could not be read ('.($e->getAwsErrorCode() ?: 'error').'): check it in the AWS console.';
        }
        try {
            if (($client->getBucketPolicyStatus(['Bucket' => $bucket])['PolicyStatus']['IsPublic'] ?? false) === true) {
                if ($restricted) {
                    $warnings[] = 'The bucket policy allows anyone to read every file; only RestrictPublicBuckets stops it. '
                        .'Remove that policy statement, so turning one setting off cannot make every upload public.';
                } else {
                    $problems[] = 'The bucket policy makes it public: anyone can read its files.';
                }
            }
        } catch (S3Exception $e) {
            if ($e->getAwsErrorCode() !== 'NoSuchBucketPolicy') { // no policy at all: nothing public through a policy
                $problems[] = 'The bucket policy status could not be read ('.($e->getAwsErrorCode() ?: 'error').'): check it in the AWS console.';
            }
        }

        return ['problems' => $problems, 'warnings' => $warnings];
    }
}
