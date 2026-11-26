<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

it('opens the interview list in a real browser', function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    Legacy::interviewCandidate(['name' => 'Browser Candidate']);

    visit('/interview')
        ->assertSee('Interview candidates')
        ->assertSee('Browser Candidate')
        ->assertNoJavaScriptErrors();
});
