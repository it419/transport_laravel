<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/**
 * Special Tour/Trip under load in a real browser: every page at five screen sizes (no sideways scrolling, actions on
 * screen, no JS errors) in light and dark, load times with 500 tours, and no growth of the page (DOM nodes, Alpine
 * components, JS heap) over repeated filtering and form use.
 */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->baru = Legacy::academyNamed('Akal Academy Baru Sahib, Sirmaur (Himachal Pradesh)');
    $this->cheema = Legacy::academyNamed('Cheema');
    Legacy::tourType(3, 'SAMAGAM');
    Legacy::bank('Punjab National Bank');
    $rows = [];
    foreach (range(1, 500) as $i) {
        $rows[] = ['academy_id' => $i % 2 ? $this->baru : $this->cheema, 'from_date' => '09/10/2026', 'to_date' => '09/11/2026', 'type_id' => 3,
            'from_tour' => 'Baru Sahib Gurdwara main gate', 'to_tour' => 'Sri Harmandir Sahib, Amritsar '.$i, 'distance' => '320', 'vehicle_no' => 'PB65AA'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
            'seat_capacity' => '32', 'vendor' => 'Gill Tour and Travels Private Limited', 'vendor_contact' => '9876543210', 'vendor_bank_id' => '1', 'vendor_account' => '123456789012345',
            'vendor_ifsc' => 'PUNB0123400', 'vendor_branch' => 'Rajgarh', 'remarks' => 'Samagam', 'amount' => '15000', 'tour_document' => '1.jpg', 'created_by' => 1,
            'added_date' => now()->subDays($i % 60)->toDateString(), 'status' => 1, 'approved' => $i % 2];
    }
    DB::table('tour')->insert($rows);
    $this->tour = (int) DB::table('tour')->where('approved', 0)->max('tour_id');
});

dataset('screens', [
    'small phone 320' => [320, 640],
    'phone 390' => [390, 844],
    'tablet 768' => [768, 1024],
    'laptop 1280' => [1280, 800],
    'wide 1920' => [1920, 1080],
]);

it('fits every page on the screen without sideways scrolling, actions visible', function (int $width, int $height) {
    foreach (['/special-tours', '/special-tours/create', '/special-tours/'.$this->tour, '/special-tours/'.$this->tour.'/edit', '/special-tours/report'] as $path) {
        $page = visit($path)->resize($width, $height);
        $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
            ->assertScript("[...document.querySelectorAll('main a[href], main button')].filter(e => e.offsetParent && e.closest('.overflow-x-auto') === null).every(e => e.getBoundingClientRect().right <= window.innerWidth + 1)", true)
            ->assertNoJavaScriptErrors();
    }
})->with('screens');

it('works in dark mode on a phone and a laptop', function () {
    foreach ([[390, 844], [1280, 800]] as [$width, $height]) {
        foreach (['/special-tours', '/special-tours/'.$this->tour.'/edit', '/special-tours/'.$this->tour] as $path) {
            visit($path)->inDarkMode()->resize($width, $height)
                ->assertScript("document.documentElement.classList.contains('dark') || matchMedia('(prefers-color-scheme: dark)').matches", true)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
});

it('loads the list, a tour and the 500-row report quickly', function () {
    $loaded = "performance.getEntriesByType('navigation')[0].domContentLoadedEventEnd";
    foreach (['/special-tours' => 2500, '/special-tours/'.$this->tour => 2500, '/special-tours/'.$this->tour.'/edit' => 2500, '/special-tours/report' => 4000] as $path => $limit) {
        $ms = visit($path)->script($loaded);
        expect($ms)->toBeLessThan($limit, "{$path} took {$ms} ms");
    }
});

it('does not grow while filtering the list again and again', function () {
    $page = visit('/special-tours');
    $measure = "({nodes: document.getElementsByTagName('*').length, alpine: document.querySelectorAll('[x-data]').length, heap: performance.memory ? performance.memory.usedJSHeapSize : 0})";
    $cycle = function () use ($page) {
        $page->select('select[aria-label="Approval"]', 'approved')->waitForText('of 250')
            ->select('select[aria-label="Approval"]', '')->waitForText('of 500');
    };
    $cycle();
    $cycle();
    $before = $page->script($measure);
    foreach (range(1, 15) as $i) {
        $cycle();
    }
    $after = $page->script($measure);

    expect($after['nodes'])->toBeLessThanOrEqual((int) ($before['nodes'] * 1.02) + 10)
        ->and($after['alpine'])->toBe($before['alpine'])
        ->and($after['heap'] - $before['heap'])->toBeLessThan(8 * 1024 * 1024);
    $page->assertNoJavaScriptErrors();
});

it('does not grow while the form\'s side panel updates again and again', function () {
    $page = visit('/special-tours/create');
    $measure = "({nodes: document.getElementsByTagName('*').length, alpine: document.querySelectorAll('[x-data]').length})";
    $cycle = fn () => $page->select('#academyId', (string) $this->baru)->waitForText('Akal Academy Baru Sahib, Sirmaur (Himachal Pradesh), since')
        ->select('#academyId', (string) $this->cheema)->waitForText('Cheema, since');
    $cycle();
    $before = $page->script($measure);
    foreach (range(1, 10) as $i) {
        $cycle();
    }
    $after = $page->script($measure);

    expect($after['nodes'])->toBeLessThanOrEqual($before['nodes'] + 10)->and($after['alpine'])->toBe($before['alpine']);
    $page->assertNoJavaScriptErrors();
});
