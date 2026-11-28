{{--
    A Google Maps map (resources/js/google-map.js; Map Management keeps Google Maps, user decision 2026-11-18).
      data   ['points' => [['id', 'lat', 'lng', 'title', 'lines' => [..], 'state', 'course', 'color', 'label', 'url', 'urlLabel']], 'path' => [[lat, lng]],
              'lines' => [['encoded' => polyline | 'path' => [[lat, lng]], 'color', 'straight' => bool]], 'fit' => bool, 'focus' => id|null]
      label  accessible name of the map
    The data is a JSON attribute on the root, which Livewire morphs in place, so a re-render redraws the map without
    reloading it. Without GOOGLE_MAPS_KEY (tests) nothing is loaded and the area says so.
--}}
@props(['data' => [], 'label' => 'Map', 'height' => 'h-[32rem]', 'zoom' => 9])
@php
    $key = (string) config('services.google_maps.key');
    $options = $key === '' ? [] : ['src' => 'https://maps.googleapis.com/maps/api/js?key='.rawurlencode($key).'&loading=async&v=weekly&libraries=geometry', 'zoom' => $zoom];
    if ($key !== '') {
        \App\Http\Middleware\SecurityHeaders::allowEvalForGoogleMaps(); // Google's script still needs 'unsafe-eval' (S8)
    }
@endphp
<div {{ $attributes->merge(['class' => 'relative overflow-hidden rounded-lg border border-line bg-surface-muted']) }}
     x-data="googleMap" data-options="{{ json_encode($options) }}" data-gmap="{{ json_encode($data) }}">
    <div x-ref="canvas" wire:ignore class="{{ $height }} w-full" role="region" aria-label="{{ $label }}"></div>
    @if ($key === '')
        <p class="absolute inset-0 grid place-items-center p-4 text-center text-sm text-ink-muted">Google Maps is not set up (GOOGLE_MAPS_KEY). The list still shows every vehicle.</p>
    @endif
    <p x-show="failed" x-cloak class="absolute inset-0 grid place-items-center p-4 text-center text-sm text-ink-muted">Google Maps could not be loaded. The list still shows every vehicle.</p>
</div>
