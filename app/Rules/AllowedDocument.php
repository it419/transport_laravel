<?php

namespace App\Rules;

use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * A format/document upload: the file's name must end in an allowed extension AND its content must be that kind of
 * file. The whole file is inspected (not the first 64 KB Livewire looks at, which refused real .xls/.doc files), and
 * Office files are opened to refuse macro-enabled ones (.xlsm/.docm, also when renamed), which Excel and Word would
 * refuse to open under an .xlsx/.docx name.
 */
class AllowedDocument implements ValidationRule
{
    /** extension => content types finfo may report for it */
    private const CONTENT = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
    ];

    /** More kinds a caller may allow (new AllowedDocument(extra: [...])): only the bulk WhatsApp document does. */
    private const EXTRA_CONTENT = [
        'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/CDFV2'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'gif' => ['image/gif'],
        'zip' => ['application/zip'],
        'txt' => ['text/plain'],
    ];

    /** What an Office Open XML package of each kind declares in [Content_Types].xml. */
    private const OOXML_KIND = ['docx' => 'wordprocessingml', 'xlsx' => 'spreadsheetml', 'pptx' => 'presentationml'];

    /** @param  list<string>  $extra  keys of EXTRA_CONTENT this field also allows */
    public function __construct(private readonly array $extra = []) {}

    public static function extension(UploadedFile $file): string
    {
        return strtolower($file->getClientOriginalExtension());
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $message = $this->extra === []
            ? 'The :attribute must be a PDF, JPG, PNG, Word or Excel file (not macro-enabled).'
            : 'The :attribute must be a file of an allowed type whose content matches its name (not macro-enabled).';

        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail($message);

            return;
        }

        $extension = self::extension($value);
        $type = (new finfo(FILEINFO_MIME_TYPE))->file($value->getRealPath());

        $content = self::CONTENT + array_intersect_key(self::EXTRA_CONTENT, array_flip($this->extra));
        if (! in_array($type, $content[$extension] ?? [], true)) {
            $fail($message);

            return;
        }

        if (isset(self::OOXML_KIND[$extension]) && ! $this->isPlainOoxml($value->getRealPath(), self::OOXML_KIND[$extension])) {
            $fail($message);

            return;
        }

        if (in_array($extension, ['doc', 'xls', 'ppt'], true) && self::hasVbaProject($value->getRealPath())) {
            $fail($message);
        }
    }

    /**
     * An old (OLE) Word or Excel file with macros: its VBA project is a stream named "_VBA_PROJECT" (Word keeps it under
     * Macros/VBA, Excel under _VBA_PROJECT_CUR); OLE writes stream names in UTF-16LE (hardening H6).
     */
    private static function hasVbaProject(string $path): bool
    {
        $name = implode('', array_map(fn (string $c) => $c."\0", str_split('_VBA_PROJECT')));

        return str_contains((string) file_get_contents($path), $name);
    }

    /** Relationship types that make Word or Excel fetch something from the address in an external target. */
    private const REMOTE_TYPES = ['attachedtemplate', 'oleobject', 'frame', 'subdocument', 'package'];

    /**
     * An external relationship that loads remote content (a template, an OLE object, a frame, a sub-document): remote
     * template injection and credential-leaking links (hardening H6). External hyperlinks stay allowed.
     */
    private static function loadsRemoteContent(string $rels): bool
    {
        preg_match_all('/<Relationship\b[^>]*>/i', $rels, $matches);
        foreach ($matches[0] as $tag) {
            if (stripos($tag, 'TargetMode="External"') === false && stripos($tag, "TargetMode='External'") === false) {
                continue;
            }
            if (preg_match("/\bType=[\"']([^\"']*)[\"']/i", $tag, $type) === 1
                && in_array(strtolower((string) substr((string) strrchr($type[1], '/'), 1)), self::REMOTE_TYPES, true)) {
                return true;
            }
        }

        return false;
    }

    private function isPlainOoxml(string $path, string $kind): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            $types = $zip->getFromName('[Content_Types].xml');
            if (! is_string($types) || ! str_contains($types, $kind) || stripos($types, 'macroEnabled') !== false) {
                return false;
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string) $zip->getNameIndex($i);
                if (stripos($entry, 'vbaProject') !== false) {
                    return false;
                }
                if (str_ends_with(strtolower($entry), '.rels') && self::loadsRemoteContent((string) $zip->getFromIndex($i))) {
                    return false;
                }
            }

            return true;
        } finally {
            $zip->close();
        }
    }
}
