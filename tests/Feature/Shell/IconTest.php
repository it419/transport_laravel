<?php

use Illuminate\Support\Facades\Blade;

it('uses the size it is given instead of adding the default size next to it', function () {
    $small = Blade::render('<x-ui.icon name="bus" class="h-4 w-4 text-ink" />');
    $default = Blade::render('<x-ui.icon name="bus" />');

    expect($small)->toContain('class="shrink-0 h-4 w-4 text-ink"')->not->toContain('h-5')
        ->and($default)->toContain('class="h-5 w-5 shrink-0"');
});
