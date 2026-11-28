<?php

use App\Support\LegacyUploads;

/*
| Only what differs from Livewire's defaults (vendor/livewire/livewire/config/livewire.php); Livewire merges this file
| over them key by key, so a key given here must be complete.
*/
return [
    /*
    | Livewire stores a chosen file at once, before the form's own rules run: it takes no larger file than any form here
    | accepts (LegacyUploads::MAX_KB) and at most 20 a minute, so a signed-in person cannot fill the disk (security
    | review S21). The rest is Livewire's default.
    */
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => ['required', 'file', 'max:'.LegacyUploads::MAX_KB],
        'directory' => null,
        'middleware' => 'throttle:20,1',
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

    /*
    | Alpine in its CSP-safe build: no eval, so the CSP needs no 'unsafe-eval' (security review S8). Its parser takes one
    | expression per attribute; logic lives in Alpine.data components (resources/js/csp-components.js).
    | tests/Feature/Security/CspSafeAlpineTest.php keeps the views within what it accepts.
    */
    'csp_safe' => true,
];
