<?php

use App\Rules\AllowedDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\Support\Uploads;

/**
 * Real bytes, checked the way a real upload is: these do not go through UploadedFile::fake()'s declared type,
 * which hid two bugs in review (big .xls refused, macro files accepted).
 */
function allowed(UploadedFile $file): bool
{
    return Validator::make(['document' => $file], ['document' => [new AllowedDocument]])->passes();
}

it('accepts real PDFs, images and Word/Excel files of any size', function (string $name, Closure $bytes) {
    expect(allowed(Uploads::file($name, $bytes())))->toBeTrue();
})->with([
    'pdf' => ['form.pdf', fn () => "%PDF-1.4\n".str_repeat('x', 1000)."\n%%EOF"],
    'png' => ['scan.png', function () {
        $image = UploadedFile::fake()->image('a.png', 20, 20);

        return file_get_contents($image->getRealPath());
    }],
    'jpg' => ['scan.JPG', function () {
        $image = UploadedFile::fake()->image('a.jpg', 20, 20);

        return file_get_contents($image->getRealPath());
    }],
    'big old Excel' => ['mileage.xls', fn () => Uploads::OLE.str_repeat("\0", 300_000)],
    'big old Word' => ['letter.doc', fn () => Uploads::OLE.str_repeat("\0", 900_000)],
    'xlsx' => ['sheet.xlsx', fn () => Uploads::ooxmlBytes(Uploads::XLSX_MAIN, ['xl/workbook.xml' => '<workbook/>'])],
    'docx' => ['letter.docx', fn () => Uploads::ooxmlBytes(Uploads::DOCX_MAIN, ['word/document.xml' => '<document/>'])],
]);

it('refuses macro-enabled Office files, even renamed', function (string $name, Closure $bytes) {
    expect(allowed(Uploads::file($name, $bytes())))->toBeFalse();
})->with([
    'xlsm' => ['sheet.xlsm', fn () => Uploads::ooxmlBytes(str_replace('sheet.main', 'sheet.macroEnabled.main', Uploads::XLSX_MAIN), ['xl/vbaProject.bin' => 'vba'])],
    'xlsm renamed xlsx' => ['sheet.xlsx', fn () => Uploads::ooxmlBytes(str_replace('sheet.main', 'sheet.macroEnabled.main', Uploads::XLSX_MAIN), ['xl/vbaProject.bin' => 'vba'])],
    'docm renamed docx' => ['letter.docx', fn () => Uploads::ooxmlBytes(Uploads::DOCX_MAIN, ['word/vbaProject.bin' => 'vba'])],
]);

it('refuses files whose content does not match their name', function (string $name, Closure $bytes) {
    expect(allowed(Uploads::file($name, $bytes())))->toBeFalse();
})->with([
    'html as pdf' => ['form.pdf', fn () => '<html><script>alert(1)</script></html>'],
    'php as png' => ['x.png', fn () => '<?php echo 1;'],
    'zip as xlsx' => ['sheet.xlsx', fn () => Uploads::ooxmlBytes('', ['a.txt' => 'not office'])],
    'docx named xlsx' => ['sheet.xlsx', fn () => Uploads::ooxmlBytes(Uploads::DOCX_MAIN, ['word/document.xml' => '<document/>'])],
    'pdf named doc' => ['letter.doc', fn () => "%PDF-1.4\n%%EOF"],
    'other extension' => ['run.phtml', fn () => "%PDF-1.4\n%%EOF"],
    'no extension' => ['form', fn () => "%PDF-1.4\n%%EOF"],
]);

it('refuses old Word and Excel files that carry a VBA project (hardening H6)', function (string $name, string $stream) {
    $utf16 = implode('', array_map(fn ($c) => $c."\0", str_split($stream)));

    expect(allowed(Uploads::file($name, Uploads::OLE.str_repeat("\0", 2000).$utf16.str_repeat("\0", 2000))))->toBeFalse()
        ->and(allowed(Uploads::file($name, Uploads::OLE.str_repeat("\0", 2000).'_VBA_PROJECT'.str_repeat("\0", 2000))))->toBeTrue(); // the text alone, not a stream name
})->with([
    'xls (_VBA_PROJECT_CUR)' => ['macro.xls', '_VBA_PROJECT_CUR'],
    'doc (Macros/VBA/_VBA_PROJECT)' => ['macro.doc', '_VBA_PROJECT'],
]);

it('refuses new Office files that load remote content, but keeps ordinary external hyperlinks (hardening H6)', function () {
    $rels = fn (string $type) => '<?xml version="1.0"?><Relationships><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/'
        .$type.'" Target="https://evil.test/x" TargetMode="External"/></Relationships>';
    $docx = fn (string $type) => Uploads::file('letter.docx', Uploads::ooxmlBytes(Uploads::DOCX_MAIN, ['word/document.xml' => '<document/>', 'word/_rels/settings.xml.rels' => $rels($type)]));

    expect(allowed($docx('attachedTemplate')))->toBeFalse()
        ->and(allowed($docx('oleObject')))->toBeFalse()
        ->and(allowed($docx('frame')))->toBeFalse()
        ->and(allowed($docx('subDocument')))->toBeFalse()
        ->and(allowed($docx('hyperlink')))->toBeTrue();
});
