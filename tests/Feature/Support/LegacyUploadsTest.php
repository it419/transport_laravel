<?php

use App\Support\LegacyUploads;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Uploads;

beforeEach(function () {
    Carbon::setTestNow('2026-11-11 10:30:00'); // 1794373200
    $this->disk = Storage::fake('legacy_uploads');
    $this->uploads = app(LegacyUploads::class);
});
afterEach(fn () => Carbon::setTestNow());

it('stores CI3-style names, the plain one or <time>_<safe original name>, never overwriting', function () {
    expect($this->uploads->store(Uploads::pdf('a.pdf'), 'formats/format_doc_document'))->toBe('1794373200.pdf')
        ->and($this->uploads->store(Uploads::pdf('b.pdf'), 'formats/format_doc_document'))->toBe('1794373200_2.pdf')
        ->and($this->uploads->store(Uploads::pdf('Strike Notice (Ropar) #2.PDF'), 'strikesettlement/document', keepName: true))->toBe('1794373200_StrikeNoticeRopar2.pdf')
        ->and($this->uploads->store(Uploads::pdf('ਨੋਟਿਸ.pdf'), 'strikesettlement/document', keepName: true))->toBe('1794373200_file.pdf')
        ->and($this->uploads->store(Uploads::pdf('Strike Notice (Ropar) #2.pdf'), 'strikesettlement/document', keepName: true))->toBe('1794373200_StrikeNoticeRopar2_2.pdf');

    $this->disk->assertExists(['formats/format_doc_document/1794373200.pdf', 'strikesettlement/document/1794373200_StrikeNoticeRopar2.pdf']);
});

it('finds stored files by name, refusing names that could point elsewhere', function (string $name, bool $found) {
    $this->disk->put('strikesettlement/document/'.$name, 'x');

    expect($this->uploads->path('strikesettlement/document', $name) !== null)->toBe($found);
})->with([
    ['1700000000_notice.pdf', true],
    ['1700000000_Notice(1).pdf', true],
    ['.htaccess', false],
    ['a..pdf', false],
]);

it('remembers for display that a file is there, without asking the disk (S3) on every page (performance P9)', function () {
    $this->disk->put('notices/1700000000.pdf', 'x');

    expect($this->uploads->isStored('notices', '1700000000.pdf'))->toBeTrue();
    $this->disk->delete('notices/1700000000.pdf'); // gone behind the app's back: still remembered for a while
    expect($this->uploads->isStored('notices', '1700000000.pdf'))->toBeTrue()
        ->and($this->uploads->path('notices', '1700000000.pdf'))->toBeNull(); // serving always asks the disk

    $this->travel(61)->minutes();
    expect($this->uploads->isStored('notices', '1700000000.pdf'))->toBeFalse();
});

it('remembers a missing file only briefly, and forgets what it knew when this app stores or deletes the file', function () {
    expect($this->uploads->isStored('notices', '1794373200.pdf'))->toBeFalse();
    $this->disk->put('notices/1794373200.pdf', 'x'); // put there by CI3
    $this->travel(3)->minutes();
    expect($this->uploads->isStored('notices', '1794373200.pdf'))->toBeTrue();

    $this->uploads->delete('notices', '1794373200.pdf');
    expect($this->uploads->isStored('notices', '1794373200.pdf'))->toBeFalse();

    $stored = $this->uploads->store(Uploads::pdf('a.pdf'), 'notices');
    expect($this->uploads->isStored('notices', $stored))->toBeTrue()
        ->and($this->uploads->isStored('notices', '../../.env'))->toBeFalse();
});

it('never resolves separators or empty names', function (string $name) {
    expect($this->uploads->path('strikesettlement/document', $name))->toBeNull();
})->with(['../../.env', 'x\\..\\..\\staff\\scan.pdf', 'a/b.pdf', '', '0']);

it('serves allowed types with a fixed content type, inline or as a download, and refuses the rest', function () {
    $this->disk->put('strikesettlement/document/1_a.pdf', '%PDF');
    $this->disk->put('strikesettlement/document/1_b.xlsx', 'zip');
    $this->disk->put('strikesettlement/document/1_c.php', '<?php');

    $pdf = $this->uploads->response('strikesettlement/document', '1_a.pdf', 'Notice');
    $xlsx = $this->uploads->response('strikesettlement/document', '1_b.xlsx', 'Sheet / March');

    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and($pdf->headers->get('content-disposition'))->toContain('inline')->toContain('Notice.pdf')
        ->and($pdf->headers->get('x-content-type-options'))->toBe('nosniff')
        ->and($xlsx->headers->get('content-disposition'))->toContain('attachment')->toContain('Sheet - March.xlsx')
        ->and($this->uploads->response('strikesettlement/document', '1_c.php', 'x'))->toBeNull()
        ->and($this->uploads->response('strikesettlement/document', 'missing.pdf', 'x'))->toBeNull();
});

it('gives up instead of retrying forever when no file can be created', function () {
    // Every name it would try is taken by a folder, so each exclusive create fails.
    foreach (range(1, LegacyUploads::MAX_ATTEMPTS) as $n) {
        $this->disk->makeDirectory('strikesettlement/document/'.($n === 1 ? '1794373200.pdf' : "1794373200_{$n}.pdf"));
    }

    set_time_limit(20); // the old loop never ended
    try {
        expect(fn () => $this->uploads->store(Uploads::pdf(), 'strikesettlement/document'))->toThrow(RuntimeException::class, 'Could not store');
    } finally {
        set_time_limit(0);
    }
});

it('claims a name on S3 with a conditional upload, moving on when the name exists', function () {
    $mock = new Aws\MockHandler();
    $mock->append(fn ($command) => new Aws\S3\Exception\S3Exception('exists', $command, ['code' => 'PreconditionFailed', 'response' => new GuzzleHttp\Psr7\Response(412)]));
    $mock->append(new Aws\Result([]));
    $client = new Aws\S3\S3Client(['region' => 'ap-south-1', 'version' => 'latest', 'handler' => $mock, 'credentials' => ['key' => 'k', 'secret' => 's']]);
    $file = Uploads::pdf('Notice.pdf');

    $taken = LegacyUploads::claimOnS3($client, 'bucket', 'uploads/strikesettlement/document/1794373200_Notice.pdf', $file->getRealPath(), 'application/pdf');
    $free = LegacyUploads::claimOnS3($client, 'bucket', 'uploads/strikesettlement/document/1794373200_Notice_2.pdf', $file->getRealPath(), 'application/pdf');

    $command = $mock->getLastCommand();
    expect($taken)->toBeFalse()->and($free)->toBeTrue()
        ->and($command['IfNoneMatch'])->toBe('*')
        ->and($command['Key'])->toBe('uploads/strikesettlement/document/1794373200_Notice_2.pdf')
        ->and($command['ContentType'])->toBe('application/pdf');
});

it('stops on any other S3 error instead of trying more names', function () {
    $mock = new Aws\MockHandler();
    $mock->append(fn ($command) => new Aws\S3\Exception\S3Exception('denied', $command, ['code' => 'AccessDenied', 'response' => new GuzzleHttp\Psr7\Response(403)]));
    $client = new Aws\S3\S3Client(['region' => 'ap-south-1', 'version' => 'latest', 'handler' => $mock, 'credentials' => ['key' => 'k', 'secret' => 's']]);

    $file = Uploads::pdf(); // keep the temporary file alive for the call

    expect(fn () => LegacyUploads::claimOnS3($client, 'bucket', 'uploads/x/1.pdf', $file->getRealPath(), 'application/pdf'))
        ->toThrow(RuntimeException::class, 'Could not store');
});

it('stores under CI3\'s S3 layout (uploads/<folder>/<name>) when the disk is S3', function () {
    config(['filesystems.disks.s3test' => ['driver' => 's3', 'root' => 'uploads', 'bucket' => 'b', 'region' => 'ap-south-1', 'key' => 'k', 'secret' => 's']]);

    expect(LegacyUploads::s3Key(config('filesystems.disks.s3test'), 'strikesettlement/document', 'a.pdf'))->toBe('uploads/strikesettlement/document/a.pdf');
});
