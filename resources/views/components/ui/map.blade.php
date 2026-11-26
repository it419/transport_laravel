{{--
    A map (Leaflet, loaded on first use; resources/js/map.js). Pass real points only.
      points  list of ['lat' => float, 'lng' => float, 'label' => string, 'kind' => place|vehicle|report|pick|near]
      circle  ['lat', 'lng', 'metres'] or null
      pick    ['lat' => 'latitudeProperty', 'lng' => 'longitudeProperty']: clicking or dragging sets those Livewire
              properties (the "pick" point is draggable)
      label   accessible name of the map
    The data is a JSON attribute on the root, which Livewire morphs in place, so a re-render redraws the map without
    reloading it.
--}}
@props(['points' => [], 'circle' => null, 'pick' => null, 'label' => 'Map', 'height' => 'h-80', 'fit' => false])
@php
    $options = array_filter([
        'tiles' => config('services.maps.tiles') ?: null,
        'pick' => $pick !== null,
        'latModel' => $pick['lat'] ?? null,
        'lngModel' => $pick['lng'] ?? null,
    ], fn ($v) => $v !== null);
    $data = ['points' => array_values($points), 'circle' => $circle, 'fit' => $fit];
@endphp
<div {{ $attributes->merge(['class' => 'relative overflow-hidden rounded-lg border border-line bg-surface-muted']) }} x-data="mapView({{ \Illuminate\Support\Js::from($options) }})"
     data-map="{{ json_encode($data) }}">
    <div x-ref="canvas" wire:ignore class="{{ $height }} w-full" role="region" aria-label="{{ $label }}"></div>
    <p x-show="failed" x-cloak class="absolute inset-0 grid place-items-center p-4 text-center text-sm text-ink-muted">The map could not be loaded. The coordinates are still shown on the page.</p>
    @if (! config('services.maps.tiles'))
        <p class="pointer-events-none absolute bottom-1 left-2 text-[11px] text-ink-subtle">Map background off</p>
    @endif
</div>
