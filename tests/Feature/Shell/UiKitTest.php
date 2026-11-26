<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

it('does not expose the UI kit outside the local environment', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));

    $this->get('/ui-kit')->assertNotFound();
});
