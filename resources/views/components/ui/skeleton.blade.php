@props(['lines' => 3])
{{-- Loading placeholder. Show it with wire:loading (and hide the real content with wire:loading.remove). --}}
<div {{ $attributes->merge(['class' => 'animate-pulse space-y-2.5']) }} aria-hidden="true">
    @for ($i = 0; $i < $lines; $i++)
        <div class="h-3 rounded bg-surface-muted ring-1 ring-line ring-inset" style="width: {{ [92, 76, 84, 60, 70][$i % 5] }}%"></div>
    @endfor
</div>
<span class="sr-only" role="status">Loading…</span>
