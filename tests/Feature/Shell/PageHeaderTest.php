<?php

use Illuminate\Support\Facades\Blade;

/** x-ui.page-header: plain by default; a navy banner with gold rings when asked (user, 2026-11-25, Add role page). */
it('stays plain unless a banner is asked for', function () {
    $plain = Blade::render('<x-ui.page-header title="Roles" />');

    expect($plain)->toContain('Roles')->not->toContain('data-banner');
});

it('draws a navy banner with gold rings, an icon tile and light text', function () {
    $html = Blade::render('<x-ui.page-header banner icon="shield-check" title="Add role" description="Staff get their pages through their role." :breadcrumbs="[\'Office\' => null, \'Add\' => null]" />');

    expect($html)->toContain('data-banner')
        ->toContain('bg-navy-950')->toContain('border-gold-400/30')   // the Home welcome block's look
        ->toContain('text-white')->toContain('Add role')
        ->toContain('Staff get their pages through their role.')
        ->toContain('aria-current="page"')                            // breadcrumbs kept
        ->toContain('bg-gold-400');                                   // the icon tile
});

it('gives every form page the banner (user, 2026-11-25: "add it to all the other form pages")', function () {
    $missing = collect(glob(resource_path('views/livewire/*/*-form.blade.php')))
        ->reject(fn (string $file) => preg_match('/<x-ui\.page-header\s+banner\b/', file_get_contents($file)) === 1)
        ->map(fn (string $file) => str_replace(resource_path('views/livewire/'), '', $file))->values()->all();

    expect($missing)->toBe([]);
});
