<?php

use App\Queries\Formats\FormatDocumentQuery;
use App\Services\Formats\FormatDocuments;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-11 10:30:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->service = app(FormatDocuments::class);
    $this->query = app(FormatDocumentQuery::class);
});
afterEach(fn () => Carbon::setTestNow());

function formatRow(int $id): object
{
    return DB::table('format_document')->where('format_id', $id)->first();
}

it('lists active formats newest first and searches names literally', function () {
    $old = Legacy::formatDocument(['format_name' => 'Old form', 'added_date' => '2026-01-01']);
    $new = Legacy::formatDocument(['format_name' => "Driver's duty slip", 'added_date' => '2026-11-01']);
    Legacy::formatDocument(['format_name' => 'Deactivated', 'status' => '0']);

    expect($this->query->listing()->pluck('format_id')->map(fn ($id) => (int) $id)->all())->toBe([$new, $old])
        ->and($this->query->listing("Driver's")->pluck('format_name')->all())->toBe(["Driver's duty slip"])
        ->and($this->query->listing('%')->count())->toBe(0)
        ->and($this->query->find($new)->format_name)->toBe("Driver's duty slip")
        ->and($this->query->find(Legacy::formatDocument(['status' => '0'])))->toBeNull();
});

it('creates a format like CI3 save_formats, storing the file in the shared CI3 folder', function () {
    $id = $this->service->create('  Leave form  ', UploadedFile::fake()->create('leave.pdf', 120, 'application/pdf'), staffId: 221);
    $row = formatRow($id);

    expect($row)->toMatchArray([
        'format_name' => 'Leave form', 'format_doc_document' => '1794373200.pdf', 'created_by' => '221',
        'added_date' => '2026-11-11', 'updated_date' => '0000-00-00', 'status' => '1',
    ]);
    $this->disk->assertExists('formats/format_doc_document/1794373200.pdf');
});

it('never overwrites a file uploaded in the same second', function () {
    $a = $this->service->create('A', UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), 1);
    $b = $this->service->create('B', UploadedFile::fake()->create('b.pdf', 10, 'application/pdf'), 1);

    expect(formatRow($a)->format_doc_document)->toBe('1794373200.pdf')
        ->and(formatRow($b)->format_doc_document)->toBe('1794373200_2.pdf');
    $this->disk->assertExists(['formats/format_doc_document/1794373200.pdf', 'formats/format_doc_document/1794373200_2.pdf']);
});

it('updates the name and keeps the file, creator and date when no new file is given (F5)', function () {
    $id = Legacy::formatDocument(['created_by' => '7', 'added_date' => '2026-01-01', 'format_doc_document' => 'old.pdf']);

    $this->service->update($id, 'Renamed', null);

    expect(formatRow($id))->toMatchArray([
        'format_name' => 'Renamed', 'format_doc_document' => 'old.pdf', 'created_by' => '7', 'added_date' => '2026-01-01', 'updated_date' => '2026-11-11',
    ]);
});

it('replaces the file on edit and keeps the old one on disk', function () {
    $this->disk->put('formats/format_doc_document/old.pdf', 'old');
    $id = Legacy::formatDocument(['format_doc_document' => 'old.pdf']);

    $this->service->update($id, 'Same', UploadedFile::fake()->image('scan.png'));

    expect(formatRow($id)->format_doc_document)->toBe('1794373200.png');
    $this->disk->assertExists(['formats/format_doc_document/old.pdf', 'formats/format_doc_document/1794373200.png']);
});

it('deactivates only the given row (F4)', function () {
    $a = Legacy::formatDocument();
    $b = Legacy::formatDocument();

    $this->service->deactivate($a);

    expect(formatRow($a)->status)->toBe('0')->and(formatRow($b)->status)->toBe('1');
});

it('finds the stored document only when the file is really on this server', function () {
    $this->disk->put('formats/format_doc_document/here.pdf', '%PDF');
    $here = $this->query->find(Legacy::formatDocument(['format_doc_document' => 'here.pdf']));
    $missing = $this->query->find(Legacy::formatDocument(['format_doc_document' => 'gone.pdf']));
    $none = $this->query->find(Legacy::formatDocument(['format_doc_document' => '']));
    $sneaky = $this->query->find(Legacy::formatDocument(['format_doc_document' => '../../.env']));

    expect($this->service->documentPath($here))->toBe('formats/format_doc_document/here.pdf')
        ->and($this->service->documentPath($missing))->toBeNull()
        ->and($this->service->documentPath($none))->toBeNull()
        ->and($this->service->documentPath($sneaky))->toBeNull();
});

it('fails loudly for a format that does not exist or was deactivated', function () {
    $this->service->update(Legacy::formatDocument(['status' => '0']), 'x', null);
})->throws(\Illuminate\Database\RecordNotFoundException::class);

it('names the stored file by the checked extension of the upload', function () {
    $path = tempnam(sys_get_temp_dir(), 'x');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<Types><Override ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>');
    $zip->close();

    $id = $this->service->create('Mileage', new UploadedFile($path, 'Mileage.XLSX', null, null, true), 1);

    expect(formatRow($id)->format_doc_document)->toBe('1794373200.xlsx');
});

it('does not leave a file behind when the row cannot be saved', function () {
    DB::connection()->beforeExecuting(function (string $query) {
        if (str_starts_with($query, 'insert into `format_document`')) {
            throw new RuntimeException('database down');
        }
    });

    expect(fn () => $this->service->create('X', UploadedFile::fake()->create('x.pdf', 5, 'application/pdf'), 1))->toThrow(RuntimeException::class);
    expect($this->disk->allFiles('formats/format_doc_document'))->toBe([]);
});

it('serves only file names shaped like the ones the apps write', function (string $name) {
    $this->disk->put('formats/format_doc_document/'.$name, 'x');

    expect($this->service->documentPath((object) ['format_doc_document' => $name]))->toBeNull();
})->with(['my scan.pdf', '-x.pdf', 'a..b.pdf']);

it('creates shared folders the old system can read', function () {
    expect(config('filesystems.disks.legacy_uploads.directory_visibility'))->toBe('public')
        ->and(config('filesystems.disks.legacy_uploads.visibility'))->toBe('public');
});
