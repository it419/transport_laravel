<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Must equal SSO_SHARED_SECRET in the Laravel app's .env (at least 32 characters).
// Keep this file out of git, like config.php and database.php.
$config['sso_secret'] = 'CHANGE_ME';

// Base URL of the Laravel app, with trailing slash.
$config['sso_laravel_url'] = 'https://localhost/transport2/';
