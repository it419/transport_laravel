<?php

// Plain helper functions shared by test files (sign-in per module, …).
require_once __DIR__.'/Support/helpers.php';

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\DatabaseTransactions::class)
    ->in('Feature');

// Real Chromium through pestphp/pest-plugin-browser (run: composer test, or php -d extension=sockets vendor/bin/pest).
pest()->extend(Tests\BrowserTestCase::class)
    ->use(Illuminate\Foundation\Testing\DatabaseTransactions::class)
    ->in('Browser');

// Uploads end to end against a real PHP server on the test DB (no transaction: the server is another process).
pest()->extend(Tests\BrowserTestCase::class)->in('EndToEnd');

// Fail fast (10 s) when an element never appears, instead of hanging the run.
pest()->browser()->timeout(10_000);
