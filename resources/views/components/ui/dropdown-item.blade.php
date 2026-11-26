@props(['href' => null, 'icon' => null, 'danger' => false])
@php($classes = 'flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-sm '.($danger ? 'text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-500/10' : 'text-ink-muted hover:bg-surface-muted hover:text-ink'))
@if ($href)
    <a href="{{ $href }}" role="menuitem" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="h-4 w-4" />@endif{{ $slot }}
    </a>
@else
    <button type="button" role="menuitem" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="h-4 w-4" />@endif{{ $slot }}
    </button>
@endif
