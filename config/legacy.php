<?php

return [
    // Base URL of the CI3 app, with trailing slash. Menu links and SSO go here.
    'url' => rtrim((string) env('LEGACY_URL', 'https://localhost/transport/'), '/').'/',

    // The biometric attendance database (fed by the devices' own software; Academy Devices reads its `devices` table).
    // Read on the default connection as `<name>.devices`. Tests use a *_test copy made by testdb:prepare.
    'attendance_database' => (string) env('LEGACY_ATTENDANCE_DB', 'attendance_tks'),

    // The Traccar GPS database (devices, positions, events), read-only. Read on the default connection as
    // `<name>.tc_devices`. Tests use a *_test copy made by testdb:prepare from tests/gps_schema.sql.
    'gps_database' => (string) env('LEGACY_GPS_DB', 'gps_platform'),

    // Local uploads inside a web root are refused in production (security review S5, App\Support\UploadExposure). Set
    // LEGACY_UPLOADS_NOT_SERVED=true only when the web server is set to refuse that folder.
    'uploads_not_served' => (bool) env('LEGACY_UPLOADS_NOT_SERVED', false),

    'sso' => [
        // Shared with CI3's application/config/sso.php. At least 32 characters.
        'secret' => (string) env('SSO_SHARED_SECRET', ''),
        'ttl' => 60,
    ],
];
