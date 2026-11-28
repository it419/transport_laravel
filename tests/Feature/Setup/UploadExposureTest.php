<?php

use App\Providers\AppServiceProvider;
use App\Support\UploadExposure;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/*
 * Security review S5: uploads (vendor PAN, Aadhaar and bank papers, task proofs…) are stored under guessable names
 * (<unix time>.<ext>). On the local driver in a folder the web server serves (CI3's assets/uploads), anyone could fetch
 * them without signing in. Production refuses that, and `php artisan uploads:check` reports where uploads go and, on S3,
 * whether the bucket blocks public access.
 */
function tempTree(): string
{
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'s5-'.Str::random(8);
    mkdir($root.'/site/assets/uploads', 0777, true);
    mkdir($root.'/private/uploads', 0777, true);
    file_put_contents($root.'/site/index.php', '<?php // a web root (CI3\'s front controller)');

    return $root;
}

function useLocalUploads(string $path): void
{
    config(['filesystems.disks.legacy_uploads' => ['driver' => 'local', 'root' => $path]]);
}

it('finds a local upload folder inside a web root (a parent folder with index.php)', function () {
    $root = tempTree();

    useLocalUploads($root.'/site/assets/uploads');
    expect(UploadExposure::localProblem())->toContain('served by the web server');

    useLocalUploads($root.'/private/uploads');
    expect(UploadExposure::localProblem())->toBeNull();

    useLocalUploads($root.'/site/assets/uploads');
    config(['legacy.uploads_not_served' => true]); // the administrator has blocked web access to it
    expect(UploadExposure::localProblem())->toBeNull();
});

it('has nothing to say about the local driver when uploads go to S3', function () {
    config(['filesystems.disks.legacy_uploads' => ['driver' => 's3', 'bucket' => 'b', 'region' => 'ap-south-1']]);

    expect(UploadExposure::localProblem())->toBeNull();
});

it('refuses to start in production with uploads in a served folder, and starts everywhere else', function () {
    $root = tempTree();
    useLocalUploads($root.'/site/assets/uploads');

    app()->detectEnvironment(fn () => 'production');
    expect(fn () => (new AppServiceProvider(app()))->boot())->toThrow(RuntimeException::class, 'served by the web server');

    app()->detectEnvironment(fn () => 'local');
    (new AppServiceProvider(app()))->boot(); // a warning for the check command, not a refusal
    app()->detectEnvironment(fn () => 'testing');
    expect(true)->toBeTrue();
});

/** An S3 client answering GetPublicAccessBlock and GetBucketPolicyStatus as given (Exception = refused / not set). */
function s3Answering(Result|Exception $block, Result|Exception $policy): S3Client
{
    $mock = new MockHandler;
    $mock->append($block, $policy);

    return new S3Client(['region' => 'ap-south-1', 'version' => 'latest', 'credentials' => ['key' => 'k', 'secret' => 's'], 'handler' => $mock]);
}

function s3Error(string $code): S3Exception
{
    return new S3Exception($code, Mockery::mock(CommandInterface::class), ['code' => $code]);
}

it('says whether the S3 bucket blocks public access and has no public policy', function () {
    $all = ['BlockPublicAcls' => true, 'IgnorePublicAcls' => true, 'BlockPublicPolicy' => true, 'RestrictPublicBuckets' => true];
    $block = fn (array $c) => new Result(['PublicAccessBlockConfiguration' => $c]);
    $policy = fn (bool $public) => new Result(['PolicyStatus' => ['IsPublic' => $public]]);

    expect(UploadExposure::s3Report(s3Answering($block($all), $policy(false)), 'b'))->toBe(['problems' => [], 'warnings' => []]);

    // the live bucket on 2026-11-28: a public policy, neutralised by RestrictPublicBuckets (an anonymous HEAD got 403)
    $report = UploadExposure::s3Report(s3Answering($block($all), $policy(true)), 'b');
    expect($report['problems'])->toBe([])
        ->and(implode("\n", $report['warnings']))->toContain('policy allows anyone to read')->toContain('RestrictPublicBuckets');

    $report = UploadExposure::s3Report(s3Answering($block(['RestrictPublicBuckets' => false] + $all), $policy(true)), 'b');
    expect(implode("\n", $report['problems']))->toContain('RestrictPublicBuckets is off')->toContain('bucket policy makes it public');

    $report = UploadExposure::s3Report(s3Answering(s3Error('NoSuchPublicAccessBlockConfiguration'), s3Error('NoSuchBucketPolicy')), 'b');
    expect(implode("\n", $report['problems']))->toContain('no public access block');

    $report = UploadExposure::s3Report(s3Answering(s3Error('AccessDenied'), s3Error('AccessDenied')), 'b');
    expect(implode("\n", $report['problems']))->toContain('could not be read');
});

it('reports a served local folder from the check command, and a private one as fine', function () {
    $root = tempTree();

    useLocalUploads($root.'/site/assets/uploads');
    expect(Artisan::call('uploads:check'))->toBe(1)->and(Artisan::output())->toContain('served by the web server');

    useLocalUploads($root.'/private/uploads');
    expect(Artisan::call('uploads:check'))->toBe(0)->and(Artisan::output())->toContain('not served by the web server');
});
