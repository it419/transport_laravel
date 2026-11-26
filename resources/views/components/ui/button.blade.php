@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'icon' => null, 'type' => 'button'])
{{-- One primary action per area. Secondary for the rest, ghost inside toolbars, danger only for destructive actions. --}}
@php
    $variants = [
        'primary' => 'bg-navy-900 text-white hover:bg-navy-800 dark:bg-gold-400 dark:text-navy-950 dark:hover:bg-gold-300',
        'secondary' => 'border border-line-strong bg-surface text-ink shadow-soft hover:bg-surface-muted',
        'ghost' => 'text-ink-muted hover:bg-surface-muted hover:text-ink',
        'danger' => 'bg-red-600 text-white hover:bg-red-700 dark:bg-red-500 dark:hover:bg-red-400',
        'danger-outline' => 'border border-red-200 bg-surface text-red-700 hover:bg-red-50 dark:border-red-500/40 dark:text-red-300 dark:hover:bg-red-500/10',
    ];
    $sizes = [
        'sm' => 'h-8 gap-1.5 px-2.5 text-[13px]',
        'md' => 'h-9 gap-2 px-3.5 text-sm',
        'lg' => 'h-10 gap-2 px-4 text-sm',
    ];
    $classes = 'inline-flex shrink-0 items-center justify-center rounded-md font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:pointer-events-none disabled:opacity-50 '
        .($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="h-4 w-4" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="h-4 w-4" />@endif
        {{ $slot }}
    </button>
@endif
