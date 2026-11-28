<?php

namespace App\Console\Commands;

use App\Support\UploadExposure;
use Illuminate\Console\Command;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;

/**
 * Where uploads go and whether they could be fetched without signing in (security review S5). Read-only: on S3 it asks
 * for the bucket's public access block and policy status. Exit code 1 when something needs fixing.
 */
class CheckUploads extends Command
{
    protected $signature = 'uploads:check';

    protected $description = 'Check that uploaded files cannot be fetched without signing in (local folder or S3 bucket)';

    public function handle(): int
    {
        $disk = (array) config('filesystems.disks.legacy_uploads');
        if (($disk['driver'] ?? null) === 's3') {
            $bucket = (string) ($disk['bucket'] ?? '');
            $this->line("Uploads go to S3, bucket {$bucket}.");
            $adapter = Storage::disk('legacy_uploads');
            if (! $adapter instanceof AwsS3V3Adapter) {
                $this->error('The upload disk is not an S3 disk.');

                return self::FAILURE;
            }
            ['problems' => $problems, 'warnings' => $warnings] = UploadExposure::s3Report($adapter->getClient(), $bucket);
            foreach ($problems as $problem) {
                $this->error($problem);
            }
            foreach ($warnings as $warning) {
                $this->warn($warning);
            }
            if ($problems === []) {
                $this->info('The bucket blocks public access: no upload can be read without signing in.');
            }

            return $problems === [] ? self::SUCCESS : self::FAILURE;
        }

        $problem = UploadExposure::localProblem();
        if ($problem !== null) {
            $this->error($problem);

            return self::FAILURE;
        }
        $this->info('Uploads are stored in '.($disk['root'] ?? '?').', not served by the web server.');

        return self::SUCCESS;
    }
}
