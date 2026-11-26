<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        // CI3's assets/uploads, shared while both apps run, so a file saved by either is seen by both.
        // Set LEGACY_UPLOADS_PATH to the CI3 app's assets/uploads folder; unset, files stay inside this app.
        // CI3 stores uploads in S3 when its s3.php has enable/storage s3 (MY_Upload: key "uploads/<folder>/<name>"):
        // then LEGACY_UPLOADS_DRIVER=s3 (php artisan legacy:s3-config --from-legacy) points this disk at the same bucket.
        'legacy_uploads' => env('LEGACY_UPLOADS_DRIVER', 'local') === 's3' ? [
            'driver' => 's3',
            'key' => env('LEGACY_S3_KEY'),
            'secret' => env('LEGACY_S3_SECRET'),
            'region' => env('LEGACY_S3_REGION'),
            'bucket' => env('LEGACY_S3_BUCKET'),
            'root' => 'uploads',
            'throw' => true,
            'report' => false,
        ] : [
            'driver' => 'local',
            'root' => env('LEGACY_UPLOADS_PATH', storage_path('app/legacy-uploads')),
            // CI3 (maybe another OS user under Apache) must read and write what this app creates: 0755 / 0644.
            'visibility' => 'public',
            'directory_visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
