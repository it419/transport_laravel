<?php

return [

    // Map tiles for x-ui.map, loaded by the user's browser (OpenStreetMap: no key, attribution shown). Empty turns the
    // tile layer off: the tests do, so no request leaves the machine (decision VP14).
    'maps' => [
        'tiles' => env('MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    ],

    // Google Maps JavaScript API for Map Management (user decision 2026-11-18: keep Google Maps). A browser key: it is
    // in the page by design; restrict it to this site's referrers in Google Cloud. Empty (tests) loads no map.
    'google_maps' => [
        'key' => (string) env('GOOGLE_MAPS_KEY', ''),
        // For Directions / Distance Matrix calls from PHP (road legs, distances). Empty = the browser key, as CI3 used.
        'server_key' => (string) env('GOOGLE_MAPS_SERVER_KEY', ''),
        // At most this many Google calls from PHP per day for the whole app (cost cap; hardening H11).
        'daily_calls' => (int) env('GOOGLE_MAPS_DAILY_CALLS', 2000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Ultramsg WhatsApp gateway (same account as CI3 application/config/whatsapp.php).
    'whatsapp' => [
        'instance_id' => env('WHATSAPP_INSTANCE_ID'),
        'token' => env('WHATSAPP_TOKEN'),
    ],

    // Telecalling: the supervisor who gets a copy of every new call (CI3 had the number in the code). Empty = no copy.
    // SurePass KYC: Vendor Management's PAN check (CI3 had the key in ApiModel.php; php artisan legacy:surepass-key --from-legacy).
    'surepass' => [
        'token' => env('SUREPASS_TOKEN'),
    ],

    // AadhaarKYC (SurePass): Driver Management's licence lookup (CI3 had the key in Driver.php; php artisan legacy:aadhaarkyc-key --from-legacy).
    'aadhaarkyc' => [
        'token' => env('AADHAARKYC_TOKEN'),
    ],

    // SendGrid: the advance-payment emails (CI3 had the key in function_helper.php; php artisan legacy:sendgrid-key --from-legacy).
    'sendgrid' => [
        'key' => env('SENDGRID_KEY'),
    ],

    'telecalling' => [
        'supervisor_mobile' => env('TELECALLING_SUPERVISOR_MOBILE', ''),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
