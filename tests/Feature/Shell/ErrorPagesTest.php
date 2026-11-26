<?php

it('shows the branded 404 page for an unknown address', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('Go to Home');
});

it('renders every branded error page without a signed-in user or the menu', function (string $code, string $title) {
    $html = view('errors.'.$code)->render();

    expect($html)->toContain($title)->toContain('Error '.$code)->toContain('favicon.svg');
})->with([
    ['403', 'You do not have access to this page'],
    ['419', 'Your session has expired'],
    ['500', 'Something went wrong on our side'],
    ['503', 'Down for maintenance'],
]);
