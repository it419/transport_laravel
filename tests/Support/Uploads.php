<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Uploads with real bytes. UploadedFile::fake()->create() holds zeros and only declares a type, which hid real-file
 * bugs in review (big .xls refused, macro files accepted); use these wherever content is checked.
 */
final class Uploads
{
    public const OLE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    public const XLSX_MAIN = '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';

    public const DOCX_MAIN = '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>';

    /** A testing File (Livewire accepts only these) holding exactly these bytes. */
    public static function file(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public static function pdf(string $name = 'form.pdf', int $kb = 2): UploadedFile
    {
        return self::file($name, "%PDF-1.4\n".str_repeat('x', $kb * 1024)."\n%%EOF");
    }

    public static function oldOffice(string $name, int $kb): UploadedFile
    {
        return self::file($name, self::OLE.str_repeat("\0", $kb * 1024));
    }

    /** @param  array<string, string>  $entries */
    public static function ooxmlBytes(string $contentTypes, array $entries = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types>'.$contentTypes.'</Types>');
        foreach ($entries as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();

        return (string) file_get_contents($path);
    }

    public static function xlsx(string $name = 'sheet.xlsx'): UploadedFile
    {
        return self::file($name, self::ooxmlBytes(self::XLSX_MAIN, ['xl/workbook.xml' => '<workbook/>']));
    }

    public static function xlsm(string $name = 'sheet.xlsm'): UploadedFile
    {
        return self::file($name, self::ooxmlBytes(str_replace('sheet.main', 'sheet.macroEnabled.main', self::XLSX_MAIN), ['xl/vbaProject.bin' => 'vba']));
    }

    /** A real 1x1 JPEG. */
    public static function jpegBytes(): string
    {
        return base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
    }
}
